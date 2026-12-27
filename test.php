<?php
require __DIR__.'/wordlebot/cron.php';
function checkScore($ok){if(!$ok)throw new Exception('Assertion failed at '.debug_backtrace()[0]['line']);}
$a='111111111111111111';$b='222222222222222222';
$cfg=['app'=>'me','names'=>['One','Two'],'channel'=>'c','server'=>'s'];
function sampleMessage($day,$scores,$id){
    return ['id'=>(string)$id,'author'=>['bot'=>true,'id'=>'official'],'content'=>"Your group is on a $day day streak! 🔥 Here are yesterday's results:\n👑 ".$scores];
}
$seed=['offset'=>1000,'anchors'=>[1001],'games'=>[1001=>['scores'=>['3','4'],'source'=>'1']]];
$first=sampleMessage(1,"**3/6:** <@$a>\n4/6: <@!$b>",1);
$seed['aliases']=[['One'],['Two']];
$s=initializeBoard($seed,fn()=>$first,'test');
checkScore($s['players']===[$a,$b]&&!$s['queue']);
$messages=[sampleMessage(2,"4/6: @One <@$b>",2),sampleMessage(3,"2/6: @Two",3),sampleMessage(4,"5/6: <@$a> X/6: <@$b>",4)];
$spoof=$messages[2];$spoof['author']['id']='other';$spoof['id']='5';$messages[]=$spoof;
$sent=[];
$api=function($method,$route,$payload=null)use(&$sent,&$messages){
    if($method==='GET')return array_reverse($messages);
    $sent[]=$payload;
};
syncGames($s,$api,'test',fn()=>null,$cfg);
syncGames($s,$api,'test',fn()=>null,$cfg);
checkScore(count($sent)===3&&stats($s['games'])[0]===[2,1,1,0]);
checkScore($sent[0]['flags']===4096&&$sent[0]['allowed_mentions']['parse']===[]&&$sent[0]['enforce_nonce']);
checkScore(str_contains($sent[0]['embeds'][0]['description'],'2 games'));
checkScore(outcome(['X','X'])===3&&outcome(['-','X'])===3);
foreach(commands() as $cmd=>$label){
    $reply=respondWordle(['channel_id'=>'c','guild_id'=>'s','data'=>['name'=>$cmd]],$cfg,$s);
    checkScore($reply['data']['flags']===($cmd==='wordleboard'?4096:64));
}
$blocked=false;
try{ingest($s,$first);}catch(Exception $e){$blocked=true;}
checkScore($blocked);
$messages[]=sampleMessage(5,"3/6: <@$b>",6);
try{syncGames($s,function($verb,...$args)use($api){if($verb==='POST')throw new Exception('network');return $api($verb,...$args);},'test',fn()=>null,$cfg);}catch(Exception $e){}
checkScore(isset($s['queue'][1005]));
$messages[]=['id'=>'7','author'=>['id'=>'me'],'embeds'=>[board($s,$cfg)]];
syncGames($s,$api,'test',fn()=>null,$cfg);
checkScore(!$s['queue']&&count($sent)===3);
echo "Scoring, commands, silent posts, duplicate protection and retry tests passed.\n";
$registered=[];$writes=[];
foreach(commands() as $name=>$description){
    if($name!=='wordlehelp')$registered[]=compact('name','description')+['type'=>1];
}
$register=function($method,$route,$body=null)use(&$registered,&$writes){
    if($method==='GET')return $registered;
    $writes[]=$body['name'];$registered[]=$body;
};
checkScore(registerCommands($register,$cfg)&&$writes===['wordlehelp']);
checkScore(registerCommands($register,$cfg)&&count($writes)===1);
$registered=[];$writes=[];
checkScore(!registerCommands($register,$cfg)&&count($writes)===1);
checkScore(retrySeconds('{"retry_after":75.2}',null)===77&&retrySeconds('',100)===101);
echo "Partial registration, unchanged commands, staging and cooldown tests passed.\n";
