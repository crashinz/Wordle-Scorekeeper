<?php
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/core.php';
require_once __DIR__.'/scorecard.php';
function registerCommands($api,$cfg){
    $route='/applications/'.$cfg['app'].'/guilds/'.$cfg['server'].'/commands';
    $existing=[];
    foreach($api('GET',$route) as $command){
        if($command['type']===1)$existing[$command['name']]=$command;
    }
    // Preserve the old private command's identity and rename the old public one.
    if(isset($existing['wordleboard'])){
        if(!isset($existing['wordlescorep'])&&isset($existing['wordlescore'])){
            $api('PATCH',$route.'/'.$existing['wordlescore']['id'],['name'=>'wordlescorep','description'=>commands()['wordlescorep']]);
        }elseif(!isset($existing['wordlescore'])){
            $api('PATCH',$route.'/'.$existing['wordleboard']['id'],['name'=>'wordlescore','description'=>commands()['wordlescore']]);
        }else{
            $api('DELETE',$route.'/'.$existing['wordleboard']['id']);
        }
        return false;
    }
    $pending=commands();
    foreach($existing as $name=>$command){
        $options=$command['options']??[];
        foreach($options as &$option){
            $option=array_intersect_key($option,array_flip(['name','type','description','required','min_value','max_value']));
            if(empty($option['required']))unset($option['required']);
        }
        unset($option);
        if(($pending[$name]??null)===$command['description']&&$options==scoreOptions($name))unset($pending[$name]);
    }
    if(!$pending)return true;
    // Limit new writes to one per minute. Re-check Discord after any partial failure.
    $name=array_key_first($pending);
    $api('POST',$route,['type'=>1,'name'=>$name,'description'=>$pending[$name],'options'=>scoreOptions($name)]);
    return count($pending)===1;
}
function retrySeconds($raw,$header){
    $json=json_decode($raw,true);
    return 1+(int)ceil(max(0,(float)($json['retry_after']??$header??60)));
}
function discordApi($cfg,$method,$route,$body=null){
    $png=$body['_png']??null;
    if($png!==null)unset($body['_png']);
    $headers=['Authorization: Bot '.$cfg['token']];
    if(!$png)$headers[]='Content-Type: application/json';
    $retry=null;
    $ch=curl_init('https://discord.com/api/v10'.$route);
    curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$retry){
        if(preg_match('/^retry-after:\s*([0-9.]+)/i',$line,$match))$retry=$match[1];
        return strlen($line);
    },CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>12,
        CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_HTTPHEADER=>$headers]);
    if($body!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,$png?cardFiles($body,$png):json_encode($body,JSON_THROW_ON_ERROR));
    $raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    if($status===204)return [];
    if($status===404&&(json_decode($raw,true)['code']??0)===10008)throw new Exception('Dashboard message not found',10008);
    if($status===403&&str_contains($route,'/messages/pins/'))throw new Exception('Allow Pin Messages for Scorekeeper in the Wordle channel.',403);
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
    $s=['games'=>[],'queue'=>[],'offset'=>$seed['offset']??0,'players'=>[],'official'=>'','lastDay'=>0];
    if(isset($seed['start'])){
        $n=(int)$seed['start']['number'];$source=(string)$seed['start']['source'];
        if($n<1||!ctype_digit($source))throw new Exception('Invalid starting recap');
        $m=$api('GET',$base.'/'.$source);
        if(empty($m['author']['bot'])||!($r=recap($m))||count($r[1])<2)throw new Exception('Choose an official recap with at least two players');
        $s['official']=$m['author']['id'];$s['aliases']=[];
        $s['offset']=$n-$r[0];$s['cursor']=$source;$s['lastDay']=$r[0];
        $scores=registerRecap($s,$m,$r[1]);
        recordGame($s,$n,$scores,$source);
        if(($seed['start']['history']??true)&&$r[0]>1){
            $s['backfill']=['before'=>$source,'time'=>$m['timestamp']??null];
        }
        return $s;
    }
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
// Walk backwards one page per scheduled run. Keep the forward cursor at the chosen recap.
function importOlderResults(&$s,$api,$base,$save){
    if(!isset($s['backfill']))return true;
    $scan=$s['backfill'];
    $page=$api('GET',$base.'?limit=100&before='.$scan['before']);
    $stop=null;
    foreach($page as $m){
        $scan['before']=$m['id'];
        if(($m['author']['id']??null)!==$s['official']||empty($m['author']['bot']))continue;
        try{$parsed=recap($m,$s['aliases']);}
        catch(Exception $error){$stop='Unrecognized older recap';break;}
        if(!$parsed)continue;
        [$day,$scores]=$parsed;
        $n=$s['offset']+$day;
        if($day<1||$n<1||$n>=array_key_first($s['games'])){
            $stop='Earlier streak or repeated recap';break;
        }
        // A reset can look like a smaller day number when intermediate posts were deleted.
        if(isset($scan['time'],$m['timestamp'])){
            $elapsed=(strtotime($scan['time'])-strtotime($m['timestamp']))/86400;
            if(abs($elapsed-($s['lastDay']-$day))>1.25){
                $stop='Earlier recap dates no longer match the current streak';break;
            }
        }
        $row=registerRecap($s,$m,$scores);
        recordGame($s,$n,$row,$m['id']);
        if($day===1){$stop='Reached day one';break;}
    }
    if(!$stop&&count($page)===100){
        $s['backfill']=$scan;
        $save($s);
        echo 'Importing history. '.count($s['games'])." games saved. Continuing next minute. No posts yet.\n";
        return false;
    }
    unset($s['backfill']);
    $s['importSummary']=$stop??'Reached the beginning of visible messages';
    $s['gaps']=missingPuzzles($s['games']);
    $save($s);
    return true;
}
// Only scheduled dashboards have the live buttons. Slash-command copies use score:copy.
function liveDashboard($m,$cfg){
    return ($m['author']['id']??null)===$cfg['app']
        &&($m['channel_id']??null)===$cfg['channel']&&($m['type']??null)===0
        &&!isset($m['interaction_metadata'])&&!isset($m['interaction'])&&!isset($m['webhook_id'])
        &&($m['components'][0]['components'][0]['custom_id']??'')==='score:live:stats'
        &&ctype_digit((string)($m['id']??''));
}
function syncGames(&$s,$api,$base,$save,$cfg){
    // Read from the latest message backwards. Stop at the last committed cursor.
    $cursor=$s['cursor'];$messages=[];$before='';
    do{
        $page=$api('GET',$base.'?limit=100'.($before?'&before='.$before:''));
        if($before==='')$recent=array_filter($page,fn($m)=>empty($m['pinned'])&&liveDashboard($m,$cfg));
        $done=count($page)<100;
        foreach($page as $m){
            $before=$m['id'];
            if((int)$before<=(int)$cursor){$done=true;break;}
            $messages[]=$m;
        }
        if(count($messages)>5000)throw new Exception('More than 5000 new messages. Catch up in smaller batches.');
    }while(!$done);
    $old=array_key_last($s['games']);
    $recovered=null;
    foreach(array_reverse($messages) as $m){
        if(($m['author']['id']??null)===$cfg['app']&&($m['components'][0]['components'][0]['custom_id']??'')==='score:live:stats'
            &&!isset($m['interaction_metadata'])&&!isset($m['interaction']))$recovered=$m['id'];
        if($m['author']['id']===$s['official']&&empty($m['content'])&&empty($m['embeds'])&&empty($m['attachments']))throw new Exception('Wordle content unavailable. Check Message Content Intent.');
        ingest($s,$m);
        $s['cursor']=$m['id'];
    }
    // A POST may have succeeded just before the minute job lost its connection.
    if(isset($s['posting'])&&$recovered&&$recovered!==($s['dashboard']['id']??null)){
        adoptBoard($s,$recovered,$s['posting']['version'],$s['posting']['date']);
    }
    if($old!==array_key_last($s['games'])||!isset($s['gaps']))trackNewResults($s,$old,$cfg);
    if($messages||!empty($s['notices']))$save($s);
    return $recent;
}

// Lost state can leave older dashboards outside the saved cursor or on another pin page.
function cleanOldDashboards(&$s,$api,$base,$save,$cfg,$time,$recent){
    $board=$s['dashboard']??[];
    $keep=$board['id']??'';
    if(!$keep||empty($board['pinned'])||isset($s['posting'])||($board['auditAfter']??0)>$time)return;
    $verified=false;$before='';$candidates=$recent;
    do{
        $page=$api('GET',$base.'/pins?limit=50'.($before?'&before='.rawurlencode($before):''));
        if(!isset($page['items'],$page['has_more']))return;
        $previous=$before;
        foreach($page['items'] as $pin){
            $before=$pin['pinned_at']??'';
            $m=$pin['message']??[];
            if(!liveDashboard($m,$cfg))continue;
            if($m['id']===$keep)$verified=true;
            $candidates[]=$m;
        }
        if($page['has_more']&&(!$before||$before===$previous))return;
    }while($page['has_more']);
    // Fail closed if Discord hasn't confirmed the current pin. Never delete a newer board.
    if(!$verified)return;
    $older=[];
    foreach($candidates as $m){
        if(!liveDashboard($m,$cfg))continue;
        if((int)$m['id']>(int)$keep)return;
        if((int)$m['id']<(int)$keep)$older[$m['id']]=true;
    }
    // Bound each pass. Re-scan next minute if more remain or a request fails.
    foreach(array_slice(array_keys($older),0,3) as $id){
        try{$api('DELETE',$base.'/'.$id);}
        catch(Exception $e){if($e->getCode()!==10008)throw $e;}
    }
    $s['dashboard']['auditAfter']=$time+(count($older)>3?60:21600);
    $save($s);
}
function adoptBoard(&$s,$id,$version,$date){
    $old=$s['dashboard']['id']??($s['dashboard']['old']??null);
    $s['dashboard']=['id'=>$id,'version'=>$version,'date'=>$date,'old'=>$old,'pinned'=>false];
    unset($s['posting']);
}
function dashboardBody($s,$cfg){
    $out=['allowed_mentions'=>['parse'=>[]],'components'=>scoreButtons('live'),'embeds'=>[board($s,$cfg)]];
    if(count($s['players'])>2){
        if($buttons=leagueNav(count($s['players']),0,'league:all:'))$out['components'][]=['type'=>1,'components'=>$buttons];
        return $out+['attachments'=>[]];
    }
    try{
        $png=scoreImage($s,$cfg);
        return withImage($out,$s,$cfg)+['_png'=>$png];
    }catch(Throwable $e){return $out+['attachments'=>[]];}
}
function dashboardTick(&$s,$api,$base,$save,$cfg,$time){
    $local=(new DateTimeImmutable('@'.$time))->setTimezone(new DateTimeZone('America/New_York'));
    $today=$local->format('Y-m-d');
    $version=hash('sha256',json_encode([$s['games'],$cfg['names'],2],JSON_THROW_ON_ERROR));
    $board=$s['dashboard']??[];
    // Discord message IDs sort by creation time, including boards edited before this upgrade.
    $source=(string)($s['games'][array_key_last($s['games'])]['source']??'');
    $due=!empty($board['id']) && !empty($board['pinned']) && empty($board['old'])
        && ctype_digit($source) && (int)$source>(int)$board['id'];
    if(empty($board['id'])||$due||isset($s['posting'])){
        $nonce=$s['posting']['nonce']??('ws-'.bin2hex(random_bytes(10)));
        $s['posting']=['nonce'=>$nonce,'version'=>$version,'date'=>$today];
        $save($s);
        $new=$api('POST',$base,dashboardBody($s,$cfg)+['flags'=>4096,'nonce'=>$nonce,'enforce_nonce'=>true]);
        if(empty($new['id']))throw new Exception('Missing dashboard receipt');
        adoptBoard($s,$new['id'],$version,$today);
        $save($s);
    }
    $b=&$s['dashboard'];
    try{
        if($b['version']!==$version){
            $api('PATCH',$base.'/'.$b['id'],dashboardBody($s,$cfg));
            $b['version']=$version;
            $save($s);
        }
        if(!$b['pinned']&&($b['pinAfter']??0)<=$time){
            $api('PUT',$base.'/pins/'.$b['id']);
            $b['pinned']=true;
            unset($b['pinAfter']);
            $save($s);
        }
    }catch(Exception $e){
        if($e->getCode()===403){
            $b['pinAfter']=$time+300;
        }elseif($e->getCode()===10008){
            unset($b['id']);
        }else throw $e;
        $save($s);
        echo $e->getMessage().' ';
        return;
    }
    if($b['pinned']&&!empty($b['old'])&&$b['old']!==$b['id']){
        try{$api('DELETE',$base.'/'.$b['old']);}
        catch(Exception $e){if($e->getCode()!==10008)throw $e;}
        unset($b['old']);
        $save($s);
    }
    if(!empty($s['queue'])){$s['queue']=[];$save($s);}
    echo $b['pinned']?'Dashboard pinned. ':'Pin pending. ';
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
    if(!importOlderResults($s,$api,$base,$save))return;
    if(empty($cfg['live'])&&isset($s['importSummary'])){
        echo $s['importSummary'].'. Saved #'.array_key_first($s['games']).' through #'.array_key_last($s['games']).'. ';
        if($s['gaps'])echo 'Missing: '.implode(', ',array_slice($s['gaps'],0,12)).'. ';
    }
    $cfg['names']=roster($s,$cfg);
    foreach($cfg['names'] as $i=>$name){
        if(isset($s['players'][$i])&&$name!=='')$s['aliases'][$name]??=$s['players'][$i];
    }
    if(!empty($cfg['live'])){
        $hash=hash('sha256',json_encode([$cfg['app'],$cfg['server'],commands(),array_map('scoreOptions',array_keys(commands()))]));
        if(($s['commands']??'')!==$hash||empty($s['publicScoreId'])){
            if(registerCommands($api,$cfg)){
                $guildCommands=$api('GET','/applications/'.$cfg['app'].'/guilds/'.$cfg['server'].'/commands');
                foreach($guildCommands as $cmd)if($cmd['name']==='wordlescore'&&$cmd['type']===1)$s['publicScoreId']=$cmd['id'];
                $s['commands']=$hash;$save($s);
            }else echo "Registering commands in stages. ";
        }
        $recent=syncGames($s,$api,$base,$save,$cfg);
        queueChampions($s,time(),$cfg);
        $save($s);
        deliverNotices($s,$api,$base,$save);
        dashboardTick($s,$api,$base,$save,$cfg,time());
        cleanOldDashboards($s,$api,$base,$save,$cfg,time(),$recent);
        $backup=__DIR__.'/backups';
        if(!is_dir($backup))mkdir($backup,0700);
        $daily=$backup.'/'.gmdate('Y-m-d').'.json';
        if(!is_file($daily))saveJson($daily,$s);
        foreach(array_slice(array_reverse(glob($backup.'/????-??-??.json')),30) as $old)unlink($old);
        $s['lastCheck']=time();$save($s);
    }
    if(count($s['players'])>2){
        $summary=leagueStats($s['games'],roster($s,$cfg));
        echo (empty($cfg['live'])?'Setup only. No Discord changes. ':'Live. ').count($s['games']).' games. Wins '.implode(' / ',$summary['wins']).". Draws {$summary['draws']}. Last puzzle #".array_key_last($s['games'])."\n";
        return;
    }
    [$w]=stats($s['games']);
    echo (empty($cfg['live'])?'Setup only. No Discord changes. ':'Live. ').count($s['games'])." games. Wins $w[0] / $w[1]. Draws $w[2]. Last puzzle #".array_key_last($s['games'])."\n";
}
if(realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__){
    ini_set('display_errors','0');
    try{runScorekeeper();}catch(Throwable $e){echo get_class($e)===Exception::class?$e->getMessage():'Check configuration, uploaded files and PHP extensions.';exit(1);}
}