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
$sent=[];$failPin=false;$seq=10;
$api=function($method,$route,$payload=null)use(&$sent,&$messages,&$failPin,&$seq){
    if($method==='GET')return array_reverse($messages);
    $sent[]=[$method,$route,$payload];
    if($method==='PUT'&&$failPin)throw new Exception('Pin denied',403);
    if($method==='POST')return ['id'=>(string)++$seq];
    return [];
};
$save=fn()=>null;
$base='/channels/c/messages';
$at=fn($date)=>strtotime($date.' America/New_York');
$time=$at('2026-12-27 11:00');
syncGames($s,$api,$base,$save,$cfg);
dashboardTick($s,$api,$base,$save,$cfg,$time);
syncGames($s,$api,$base,$save,$cfg);
dashboardTick($s,$api,$base,$save,$cfg,$time+60);
checkScore(array_column($sent,0)===['POST','PUT']&&stats($s['games'])[0]===[2,1,1,0]);
$payload=$sent[0][2];
checkScore($payload['flags']===4096&&$payload['allowed_mentions']['parse']===[]&&$payload['enforce_nonce']);
checkScore(getimagesizefromstring($payload['_png'])[0]===860&&count($payload['components'][0]['components'])===3);
checkScore(outcome(['X','X'])===3&&outcome(['-','X'])===3);
foreach(commands() as $cmd=>$label){
    $reply=respondWordle(['channel_id'=>'c','guild_id'=>'s','data'=>['name'=>$cmd]],$cfg,$s);
    checkScore($reply['data']['flags']===($cmd==='wordlescore'?4096:64));
}
foreach(['copy','live'] as $kind)foreach(scoreButtons($kind)[0]['components'] as $button){
    $reply=respondWordle(['type'=>3,'channel_id'=>'c','guild_id'=>'s','data'=>$button],$cfg,$s);
    checkScore($reply['data']['flags']===64&&isset($reply['data']['embeds']));
}
$blocked=false;
try{ingest($s,$first);}catch(Exception $e){$blocked=true;}
checkScore($blocked);
$messages[]=sampleMessage(5,"3/6: <@$b>",6);
syncGames($s,$api,$base,$save,$cfg);
dashboardTick($s,$api,$base,$save,$cfg,$time+120);
checkScore($sent[2][0]==='PATCH'&&$sent[2][1]===$base.'/11'&&!isset($sent[2][2]['flags']));
$failPin=true;
$due=$at('2026-12-27 14:00');
dashboardTick($s,$api,$base,$save,$cfg,$due-60);
checkScore(count($sent)===3);
ob_start();
dashboardTick($s,$api,$base,$save,$cfg,$due);
dashboardTick($s,$api,$base,$save,$cfg,$due+60);
ob_end_clean();
checkScore(array_column($sent,0)===['POST','PUT','PATCH','POST','PUT']&&$s['dashboard']['old']==='11');
$failPin=false;
dashboardTick($s,$api,$base,$save,$cfg,$due+300);
dashboardTick($s,$api,$base,$save,$cfg,$due+360);
checkScore(count($sent)===7&&$sent[5][1]===$base.'/pins/12'&&$sent[6][0]==='DELETE'&&$sent[6][1]===$base.'/11');
$summer=$at('2027-07-01 14:00');
dashboardTick($s,$api,$base,$save,$cfg,$summer);
checkScore(count($sent)===10&&$sent[9][1]===$base.'/12');
$lost=$s;
try{dashboardTick($lost,function(){throw new Exception('timeout');},$base,$save,$cfg,$summer+86400);}catch(Exception $e){}
checkScore(isset($lost['posting']));
$messages[]=['id'=>'14','author'=>['id'=>'me'],'components'=>scoreButtons('live')];
$messages[]=['id'=>'15','author'=>['id'=>'me'],'components'=>scoreButtons('copy')];
syncGames($lost,$api,$base,$save,$cfg);
dashboardTick($lost,$api,$base,$save,$cfg,$summer+86460);
checkScore($lost['dashboard']['id']==='14'&&count($sent)===12);
echo "Scoring, commands, buttons, image, refresh, pin failure, retry and DST tests passed.\n";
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

$old=[['name'=>'wordlescore','type'=>1,'id'=>'123','description'=>'Old private'],['name'=>'wordleboard','type'=>1,'id'=>'456','description'=>'Old public']];
$migrate=function($method,$route,$body=null)use(&$old){
    if($method==='GET')return $old;
    checkScore($method==='PATCH');
    foreach($old as &$cmd)if(str_ends_with($route,'/'.$cmd['id']))$cmd=array_replace($cmd,$body);
};
registerCommands($migrate,$cfg);
registerCommands($migrate,$cfg);
checkScore(array_column($old,'name')===['wordlescorep','wordlescore']);
echo "Existing command migration passed.\n";
