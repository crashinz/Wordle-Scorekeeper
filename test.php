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
    if($method==='POST')return ['id'=>(string)(++$seq*10)];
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
checkScore(getimagesizefromstring($payload['_png'])[0]===860&&count($payload['components'][0]['components'])===5);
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
checkScore($sent[2][0]==='PATCH'&&$sent[2][1]===$base.'/110'&&!isset($sent[2][2]['flags']));
$failPin=true;
$due=$at('2026-12-27 22:21');
dashboardTick($s,$api,$base,$save,$cfg,$due-60);
checkScore(count($sent)===3);
$messages[]=sampleMessage(6,"4/6: <@$b>",111);
syncGames($s,$api,$base,$save,$cfg);
ob_start();
dashboardTick($s,$api,$base,$save,$cfg,$due);
dashboardTick($s,$api,$base,$save,$cfg,$due+60);
ob_end_clean();
checkScore(array_column($sent,0)===['POST','PUT','PATCH','POST','PUT']&&$s['dashboard']['old']==='110');
$failPin=false;
dashboardTick($s,$api,$base,$save,$cfg,$due+300);
dashboardTick($s,$api,$base,$save,$cfg,$due+360);
checkScore(count($sent)===7&&$sent[5][1]===$base.'/pins/120'&&$sent[6][0]==='DELETE'&&$sent[6][1]===$base.'/110');
$summer=$at('2027-07-01 14:00');
dashboardTick($s,$api,$base,$save,$cfg,$summer);
checkScore(count($sent)===7);
$messages[]=sampleMessage(7,"5/6: <@$a>",121);
syncGames($s,$api,$base,$save,$cfg);
dashboardTick($s,$api,$base,$save,$cfg,$summer+60);
checkScore(count($sent)===10&&$sent[9][1]===$base.'/120');
$lost=$s;
$messages[]=sampleMessage(8,"4/6: <@$b>",131);
syncGames($lost,$api,$base,$save,$cfg);
try{dashboardTick($lost,function(){throw new Exception('timeout');},$base,$save,$cfg,$summer+86400);}catch(Exception $e){}
checkScore(isset($lost['posting']));
$messages[]=['id'=>'140','author'=>['id'=>'me'],'components'=>scoreButtons('live')];
$messages[]=['id'=>'150','author'=>['id'=>'me'],'components'=>scoreButtons('copy')];
syncGames($lost,$api,$base,$save,$cfg);
dashboardTick($lost,$api,$base,$save,$cfg,$summer+86460);
checkScore($lost['dashboard']['id']==='140'&&count($sent)===12);
echo "Scoring, commands, buttons, image, refresh, pin failure, retry and DST tests passed.\n";
$registered=[];$writes=[];
foreach(commands() as $name=>$description){
    if($name!=='wordlehelp')$registered[]=compact('name','description')+['type'=>1,'options'=>scoreOptions($name)];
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
// Synthetic games only. Never depend on private configuration or imported results.
$history=['games'=>[]];
foreach([['3','4'],['2','-'],['4','3'],['X','5'],['3','3'],['4','3']] as $i=>$pair)
    recordGame($history,2000+$i,$pair,'source');
$v=rivalry($history['games']);
checkScore($v['head']===[1,3,1,0]&&$v['maxLead']===[2,1]&&$v['comeback']===[0,2]&&$v['lastSwitch']===2005);
trackNewResults($history,2005,$cfg);
checkScore(empty($history['notices']));
trackNewResults($history,2000,$cfg);
checkScore(str_contains($history['notices']['game-2005']['description'],'3–2'));
checkScore(str_contains($history['notices']['game-2001']['description'],'record'));
checkScore(str_contains($history['notices']['game-2003']['description'],'Level on wins'));
$delivered=[];
deliverNotices($history,function($method,$route,$data)use(&$delivered){$delivered[]=$data;},$base,$save);
checkScore(count($delivered)===2&&$delivered[0]['flags']===4096&&$delivered[0]['allowed_mentions']['parse']===[]);
checkScore(count($history['notices'])===1);
recordGame($history,2008,['1','X'],'source');
trackNewResults($history,2005,$cfg);
checkScore($history['gaps']===['#2006–#2007']&&isset($history['notices']['gap-2008']));
$missing=puzzleHistory($history,$cfg,2007);
checkScore($missing['data']['flags']===64&&$missing['data']['components'][0]['components'][0]['custom_id']==='history:2005');
checkScore(str_contains(scoreHealth($history,time())['data']['embeds'][0]['description'],'#2006'));
checkScore(puzzleDate(1893)->format('Y-m-d')==='2026-08-25');
$yearDays=0;
for($q=0;$q<4;$q++){
    $cal=calendarReport($history,$cfg,2024,$q,$time);
    checkScore($cal['data']['flags']===64&&count($cal['data']['components'][0]['components'])===4);
    foreach($cal['visual']['months'] as $m)$yearDays+=count($m['days']);
    checkScore(getimagesizefromstring(scoreImage($history,$cfg,$cal['visual']))[0]===860);
}
checkScore($yearDays===366);
checkScore(getimagesizefromstring(scoreImage($history,$cfg,['kind'=>'chart']))[1]===802);
$monthly=['games'=>[]];
$end=puzzleOn(easternWordle($at('2026-12-31 12:00')));
recordGame($monthly,$end-1,['3','4'],'test');
queueChampions($monthly,$at('2026-12-30 19:00'),$cfg);
queueChampions($monthly,$at('2027-01-01 15:00'),$cfg);
checkScore(empty($monthly['notices']));
recordGame($monthly,$end,['5','3'],'test');
queueChampions($monthly,$at('2027-01-01 13:59'),$cfg);
checkScore(empty($monthly['notices']));
queueChampions($monthly,$at('2027-01-01 14:00'),$cfg);
checkScore(str_contains($monthly['notices']['month-2026-12']['title'],'Tied on wins'));
$monthly['notices']=[];
queueChampions($monthly,$at('2027-01-01 14:01'),$cfg);
checkScore(!$monthly['notices']);
echo "Rivalry, announcements, gap detection, navigation, charts and monthly awards passed.\n";

$third='333333333333333333';
$group=initializeBoard($seed,fn()=>$first,'test');
$join=sampleMessage(2,"2/6: <@$third>\n3/6: <@$a> <@$b>",2);
$join['mentions']=[['id'=>$third,'global_name'=>'Three']];
$auto=initializeBoard(['start'=>['source'=>'2','number'=>1002]],fn()=>$join,'test');
checkScore($auto['games'][1002]['scores']===['2','3','3']&&$auto['offset']===1000);
ingest($group,$join);
ingest($group,sampleMessage(3,"5/6: <@$third>",3));
ingest($group,sampleMessage(4,"3/6: <@$third> <@$a> <@$b>",4));
ingest($group,sampleMessage(5,"X/6: <@$third> <@$a>",5));
checkScore($group['games'][1001]===$seed['games'][1001]);
$names=roster($group,$cfg);
checkScore($names===['One','Two','Three']);
$ranked=leagueStats($group['games'],$names);
checkScore($ranked['wins']===[1,0,2]&&$ranked['draws']===1&&$ranked['unsolved']===1);
checkScore($ranked['best']===[1,0,2]&&$ranked['current']===[0,0,0]&&$ranked['lastSwitch']===1003);
trackNewResults($group,1001,$cfg);
checkScore(str_contains($group['notices']['game-1003']['description'],'personal record'));
$live=dashboardBody($group,$cfg);
checkScore(!isset($live['_png'])&&str_contains($live['embeds'][0]['description'],'#1  Three'));
$channel=['channel_id'=>'c','guild_id'=>'s'];
foreach(commands() as $cmd=>$label){
    $r=respondWordle($channel+['data'=>['name'=>$cmd]],$cfg,$group);
    checkScore($r['data']['flags']===($cmd==='wordlescore'?4096:64));
}
foreach($live['components'][0]['components'] as $button){
    $r=respondWordle($channel+['type'=>3,'data'=>$button],$cfg,$group);
    checkScore($r['data']['flags']===64&&isset($r['data']['embeds']));
}
$pair=respondWordle($channel+['data'=>['name'=>'wordlerivalry','options'=>[['name'=>'first','value'=>2],['name'=>'second','value'=>3]]]],$cfg,$group);
checkScore(str_contains($pair['data']['embeds'][0]['title'],'2 shared games'));
$group['nextChampion']=puzzleDate(1001)->format('Y-m');
queueChampions($group,$at('2027-01-01 15:00'),$cfg);
$monthTest=$group;
$monthTest['games']=[$end=>['scores'=>['X','4','3']]];
$monthTest['nextChampion']='2026-12';
queueChampions($monthTest,$at('2027-01-01 15:00'),$cfg);
checkScore(str_contains($monthTest['notices']['month-2026-12']['title'],'Three wins'));
ingest($group,sampleMessage(6,"2/6: @Four",6));
ingest($group,sampleMessage(7,"3/6: @Four",7));
checkScore(count($group['players'])===4&&$group['games'][1007]['scores']===['-','-','-','3']);
$mixed=$group;
$mention=sampleMessage(8,"3/6: <@444444444444444444>\n4/6: @Three",8);
$mention['mentions']=[['id'=>'444444444444444444','global_name'=>'Four']];
ingest($mixed,$mention);
checkScore(count($mixed['players'])===4&&$mixed['games'][1008]['scores']===['-','-','4','3']);
ingest($mixed,sampleMessage(9,"2/6: @Four",9));
checkScore(count($mixed['players'])===4&&$mixed['games'][1009]['scores'][3]==='2');
for($i=8;$i<=15;$i++)ingest($group,sampleMessage($i,"2/6: @New$i",$i));
$nav=dashboardBody($group,$cfg)['components'][1]['components'][0];
$r=respondWordle($channel+['type'=>3,'data'=>$nav],$cfg,$group);
checkScore($r['data']['flags']===64&&str_contains($r['data']['embeds'][0]['footer']['text'],'2/2'));
echo "Multiplayer registration, history, scoring, streaks, comparisons, reports, pagination and awards passed.\n";

$initial=initializeBoard(['start'=>['number'=>1454,'source'=>'1']],fn()=>sampleMessage(1,"3/6: @Mira\n4/6: @Jasper",1),'test');
$autoCfg=['names'=>[]]+$cfg;
$autoCfg['names']=roster($initial,$autoCfg);
checkScore($autoCfg['names']===['Mira','Jasper']);
checkScore(isset(dashboardBody($initial,$autoCfg)['_png']));
$autoCfg['names']=roster($group,$cfg);
$quarter=calendarReport($group,$autoCfg,2025,1,$at('2025-06-12 12:00'));
checkScore(getimagesizefromstring(scoreImage($group,$autoCfg,$quarter['visual']))[0]===860);
echo "Automatic names and multiplayer calendar rendering passed.\n";

$startMessage=sampleMessage(6,"3/6: <@$a>\n4/6: <@$b>",200);
$startMessage['timestamp']='2025-06-12T00:00:00Z';
$scanSeed=['start'=>['number'=>1454,'source'=>'200']];
$historyState=initializeBoard($scanSeed,fn()=>$startMessage,'test');
$pages=[];
$pages['200']=[sampleMessage(5,"3/6: <@$third>",199),sampleMessage(4,"4/6: <@$a> <@$b>",198)];
for($id=197;$id>=100;$id--)$pages['200'][]=['id'=>(string)$id,'author'=>['id'=>'chatter']];
$pages['100']=[sampleMessage(2,"X/6: <@$a>",99),sampleMessage(1,"3/6: <@$b>",98),sampleMessage(9,"3/6: <@$b>",97)];
$readPage=function($method,$route)use($pages){
    checkScore($method==='GET');
    return $pages[explode('before=',$route)[1]];
};
$checkpoint=function($state)use(&$saved){$saved=json_encode($state);};
checkScore(!importOlderResults($historyState,$readPage,$base,$checkpoint));
$historyState=json_decode($saved,true);
checkScore(importOlderResults($historyState,$readPage,$base,$checkpoint));
checkScore(array_keys($historyState['games'])===[1449,1450,1452,1453,1454]);
checkScore($historyState['gaps']===['#1451']&&$historyState['cursor']==='200'&&$historyState['lastDay']===6);
checkScore(empty($historyState['notices'])&&!$historyState['queue']&&count($historyState['players'])===3);
checkScore(importOlderResults($historyState,fn()=>throw new Exception('Unexpected repeat scan'),$base,$save));
$reset=initializeBoard($scanSeed,fn()=>$startMessage,'test');
importOlderResults($reset,fn()=>[sampleMessage(8,"2/6: <@$a>",199)],$base,$save);
checkScore(count($reset['games'])===1&&!isset($reset['backfill']));
$scanSeed['start']['history']=false;
checkScore(!isset(initializeBoard($scanSeed,fn()=>$startMessage,'test')['backfill']));
echo "Automatic history, restart, missing puzzles, reset boundary and opt-out passed.\n";

// Recover after a folder restore with no record of previously posted boards.
$live=['author'=>['id'=>'me'],'type'=>0,'channel_id'=>'c','components'=>scoreButtons('live')];
$keeper=['id'=>'500']+$live;
$stale=['id'=>'410']+$live;
$exceptions=[
    ['id'=>'401','components'=>scoreButtons('copy')]+$live,
    ['id'=>'402','author'=>['id'=>'other']]+$live,
    ['id'=>'403','interaction_metadata'=>[]]+$live,
    ['id'=>'404','channel_id'=>'other']+$live,
    ['id'=>'405','components'=>[]]+$live,
    ['id'=>'406','webhook_id'=>'wh']+$live,
];
$pinItems=fn($rows)=>array_map(fn($m)=>['message'=>$m,'pinned_at'=>'2026-12-31T23:43:02Z'],$rows);
$pages=[$pinItems([$keeper,...$exceptions]),$pinItems([$stale])];
$deleted=[];$reads=0;
$auditApi=function($method,$path)use(&$pages,&$deleted,&$reads){
    if($method==='DELETE'){$deleted[]=$path;return [];}
    checkScore($method==='GET'&&str_contains($path,'/messages/pins?'));
    $reads++;
    $i=(int)str_contains($path,'&before=');
    return ['items'=>$pages[$i],'has_more'=>!$i&&isset($pages[1])];
};
$audit=['dashboard'=>['id'=>'500','pinned'=>true]];
$clean=function($recent=[])use(&$audit,$auditApi,$base,$save,$cfg,$time){
    cleanOldDashboards($audit,$auditApi,$base,$save,$cfg,$time,$recent);
};
$clean([['id'=>'411']+$live,$stale,...$exceptions]);
checkScore($deleted===[$base.'/411',$base.'/410']&&$reads===2);
$clean();
checkScore($reads===2);
unset($audit['dashboard']['auditAfter']);
$deleted=[];
$clean([['id'=>'501']+$live]);
checkScore(!$deleted);
$pages=[$pinItems([$stale])];
$clean();
checkScore(!$deleted);
$audit['dashboard']['pinned']=false;
$before=$reads;
$clean();
checkScore(!$deleted&&$before===$reads);
echo "Restored dashboard cleanup, pagination, pin verification and copy protection passed.\n";
