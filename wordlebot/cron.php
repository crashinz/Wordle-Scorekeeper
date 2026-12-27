<?php
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/core.php';
function registerCommands($api,$cfg){
    $route='/applications/'.$cfg['app'].'/guilds/'.$cfg['server'].'/commands';
    $existing=[];
    foreach($api('GET',$route) as $command){
        if($command['type']===1)$existing[$command['name']]=$command;
    }
    $pending=commands();
    foreach($existing as $name=>$command){
        if(($pending[$name]??null)===$command['description']&&empty($command['options']))unset($pending[$name]);
    }
    if(!$pending)return true;
    // Limit new writes to one per minute. Re-check Discord after any partial failure.
    $name=array_key_first($pending);
    $api('POST',$route,['type'=>1,'name'=>$name,'description'=>$pending[$name]]);
    return count($pending)===1;
}
function retrySeconds($raw,$header){
    $json=json_decode($raw,true);
    return 1+(int)ceil(max(0,(float)($json['retry_after']??$header??60)));
}
function discordApi($cfg,$method,$route,$body=null){
    $retry=null;
    $ch=curl_init('https://discord.com/api/v10'.$route);
    curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$retry){
        if(preg_match('/^retry-after:\s*([0-9.]+)/i',$line,$match))$retry=$match[1];
        return strlen($line);
    },CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>12,
        CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_HTTPHEADER=>['Authorization: Bot '.$cfg['token'],'Content-Type: application/json']]);
    if($body!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($body,JSON_THROW_ON_ERROR));
    $raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    if($status===429){
        $delay=retrySeconds($raw,$retry);
        saveJson(__DIR__.'/cooldown.json',['until'=>time()+$delay]);
        $step=str_ends_with($route,'/commands')?'command registration':($method==='POST'?'scoreboard delivery':'reading Discord');
        throw new Exception("Discord rate limit during $step. Will retry automatically after $delay seconds.");
    }
    if($status<200||$status>=300)throw new Exception("Discord HTTP $status. Check bot token, membership and channel permissions. Retry next minute.");
    return json_decode($raw,true,512,JSON_THROW_ON_ERROR);
}
function initializeBoard($seed,$api,$base){
    $s=['games'=>[],'queue'=>[],'offset'=>$seed['offset'],'players'=>[],'official'=>'','lastDay'=>0];
    foreach($seed['games'] as $num=>$game)recordGame($s,(int)$num,$game['scores'],$game['source']);
    $last=array_key_last($s['games']);
    $s['cursor']=$s['games'][$last]['source'];
    $s['lastDay']=$last-$s['offset'];
    foreach($seed['anchors'] as $num){
        if(!isset($s['games'][$num]))throw new Exception('Use puzzle numbers for seed anchors.');
        $g=$s['games'][$num];
        $m=$api('GET',$base.'/'.$g['source']);
        if(empty($m['author']['bot'])||($s['official']&&$s['official']!==$m['author']['id']))throw new Exception('Wrong recap author');
        $s['official']=$m['author']['id'];
        $r=recap($m);
        if(!$r||$r[0]+$s['offset']!==$num)throw new Exception('Cannot verify seed recap. Check Message Content Intent and source message.');
        foreach($g['scores'] as $i=>$score){
            if($score==='-'||$score===$g['scores'][1-$i])continue;
            $id=(string)array_search($score,$r[1],true);
            if(!$id||($s['players'][$i]??$id)!==$id)throw new Exception('Cannot verify player identities');
            $s['players'][$i]=$id;
        }
    }
    ksort($s['players']);
    if(count(array_unique($s['players']))!==2)throw new Exception('Need an anchor with two distinct scores');
    $s['aliases']=[];
    foreach($seed['aliases']??[] as $idx=>$names){
        foreach($names as $name){
            if(!isset($s['players'][$idx])||isset($s['aliases'][$name]))throw new Exception('Invalid display name alias.');
            $s['aliases'][$name]=$s['players'][$idx];
        }
    }
    return $s;
}
function syncGames(&$s,$api,$base,$save,$cfg){
    // Read from the latest message backwards. Stop at the last committed cursor.
    $cursor=$s['cursor'];$messages=[];$before='';
    do{
        $page=$api('GET',$base.'?limit=100'.($before?'&before='.$before:''));
        $done=count($page)<100;
        foreach($page as $m){
            $before=$m['id'];
            if((int)$before<=(int)$cursor){$done=true;break;}
            $messages[]=$m;
        }
        if(count($messages)>5000)throw new Exception('More than 5000 new messages. Catch up in smaller batches.');
    }while(!$done);
    $mine=$cfg['app'];
    $recent=[];
    foreach(array_reverse($messages) as $m){
        if($m['author']['id']===$mine&&preg_match('/^Wordle #(\d+)  ·/u',$m['embeds'][0]['title']??'',$match)&&empty($m['interaction_metadata'])&&empty($m['interaction']))$recent[$match[1]]=true;
        if($m['author']['id']===$s['official']&&empty($m['content'])&&empty($m['embeds'])&&empty($m['attachments']))throw new Exception('Wordle content unavailable. Check Message Content Intent.');
        ingest($s,$m);
        $s['cursor']=$m['id'];
    }
    // Persist pending posts before making the request. A retry checks Discord for a prior delivery.
    if($messages)$save($s);
    foreach(array_keys($s['queue']) as $num){
        if(!isset($recent[$num]))$api('POST',$base,announcement($s,$cfg,$num));
        unset($s['queue'][$num]);$save($s);
    }
}
function runScorekeeper(){
    $path=__DIR__.'/state.json';$lock=fopen(__DIR__.'/job.lock','c');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))return;
    $cooldown=__DIR__.'/cooldown.json';
    if(is_file($cooldown)&&readJson($cooldown)['until']>time()){
        echo "Discord rate limit. Waiting for the next allowed run.\n";
        return;
    }
    $cfg=require __DIR__.'/config.php';
    $api=fn($method,$route,$body=null)=>discordApi($cfg,$method,$route,$body);
    $base='/channels/'.$cfg['channel'].'/messages';
    $me=$api('GET','/users/@me');
    if($me['id']!==$cfg['app'])throw new Exception('Wrong bot token for this application');
    $s=is_file($path)?readJson($path):initializeBoard(readJson(__DIR__.'/seed.json'),$api,$base);
    if($s['official']===$cfg['app'])throw new Exception('Choose your separate scorekeeper bot');
    $save=fn($state)=>saveJson($path,$state);
    if(!is_file($path))$save($s);
    if(!empty($cfg['live'])){
        $hash=hash('sha256',json_encode([$cfg['app'],$cfg['server'],commands()]));
        if(($s['commands']??'')!==$hash){
            if(registerCommands($api,$cfg)){
                $s['commands']=$hash;$save($s);
            }else echo "Registering commands in stages. ";
        }
        syncGames($s,$api,$base,$save,$cfg);
        $backup=__DIR__.'/backups';
        if(!is_dir($backup))mkdir($backup,0700);
        $daily=$backup.'/'.gmdate('Y-m-d').'.json';
        if(!is_file($daily))saveJson($daily,$s);
        foreach(array_slice(array_reverse(glob($backup.'/????-??-??.json')),30) as $old)unlink($old);
    }
    [$w]=stats($s['games']);
    echo (empty($cfg['live'])?'Setup only. No Discord changes. ':'Live. ').count($s['games'])." games. Wins $w[0] / $w[1]. Draws $w[2]. Last puzzle #".array_key_last($s['games'])."\n";
}
if(realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__){
    ini_set('display_errors','0');
    try{runScorekeeper();}catch(Throwable $e){echo get_class($e)===Exception::class?$e->getMessage():'Check configuration, uploaded files and PHP extensions.';exit(1);}
}