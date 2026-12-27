<?php
// Offline documentation examples. All players and scores are synthetic.
require __DIR__.'/../wordlebot/core.php';
require __DIR__.'/../wordlebot/scorecard.php';
$cfg=['names'=>['Mira','Jasper']];
$state=['games'=>[],'players'=>['A','B']];
$start=new DateTimeImmutable('2025-04-01',new DateTimeZone('America/New_York'));
mt_srand(782);
for($day=0;$day<73;$day++){
    $draw=fn()=>['2','3','3','4','4','4','5','5','6','X'][mt_rand(0,9)];
    $scores=match($day){70=>['3','5'],71=>['4','6'],72=>['3','4'],default=>[$draw(),$draw()]};
    recordGame($state,puzzleOn($start)+$day,$scores,'sample');
}
$calendar=calendarReport($state,$cfg,2025,1,$start->modify('+72 days')->getTimestamp());
foreach(['dashboard'=>null,'guesses'=>['kind'=>'chart'],'calendar'=>$calendar['visual']] as $file=>$view){
    file_put_contents(__DIR__."/$file.png",scoreImage($state,$cfg,$view));
}
