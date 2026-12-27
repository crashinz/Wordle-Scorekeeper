<?php
require_once __DIR__.'/multiplayer.php';
function easternWordle($time){
    return (new DateTimeImmutable('@'.$time))->setTimezone(new DateTimeZone('America/New_York'));
}
function puzzleDate($n){
    static $epoch;
    $epoch??=new DateTimeImmutable('2021-06-19',new DateTimeZone('America/New_York'));
    return $epoch->modify("+$n days");
}
function puzzleOn($date){
    return (int)puzzleDate(0)->diff($date->setTime(0,0))->format('%r%a');
}
function missingPuzzles($games){
    $prev=null;$missing=[];
    foreach($games as $n=>$game){
        if($prev!==null&&$n>$prev+1)$missing[]=($n===$prev+2?'#'.($prev+1):'#'.($prev+1).'–#'.($n-1));
        $prev=$n;
    }
    return $missing;
}
function rivalry($games){
    $wins=[0,0];$head=[0,0,0,0];$maxLead=$deficit=$comeback=[0,0];
    $lead=null;$lastSwitch=null;$lastLeader=null;
    foreach($games as $n=>$game){
        $w=outcome($game['scores']);
        if(!in_array('-',$game['scores'],true))$head[$w]++;
        if($w<2)$wins[$w]++;
        $margin=$wins[0]-$wins[1];
        $lead=$margin===0?null:($margin>0?0:1);
        if($lead===null)continue;
        $maxLead[$lead]=max($maxLead[$lead],abs($margin));
        $deficit[1-$lead]=max($deficit[1-$lead],abs($margin));
        $comeback[$lead]=max($comeback[$lead],$deficit[$lead]);
        $deficit[$lead]=0;
        if($lastLeader!==null&&$lastLeader!==$lead)$lastSwitch=$n;
        $lastLeader=$lead;
    }
    return compact('head','maxLead','comeback','lead','lastSwitch');
}
function rivalryCard($s,$cfg){
    $v=rivalry($s['games']);$head=$v['head'];$fields=[];
    foreach($cfg['names'] as $i=>$name){
        $fields[]=['name'=>$name,'value'=>"Head-to-head wins  ·  **$head[$i]**\nLargest overall lead  ·  **".$v['maxLead'][$i]."**\nBiggest comeback  ·  **".$v['comeback'][$i]."** behind to leading"];
    }
    return ['title'=>'Head to head · '.array_sum($head).' shared games','color'=>0x72C898,
        'description'=>"$head[2] draws  ·  $head[3] unsolved by both\nSolo games count only toward overall standings and records.",
        'fields'=>$fields,'footer'=>['text'=>'A comeback counts only after taking the lead.']];
}
function scoreOptions($name){
    return match($name){
        'wordlerivalry'=>[
            ['type'=>4,'name'=>'first','description'=>'First player number from /wordlescorep','min_value'=>1],
            ['type'=>4,'name'=>'second','description'=>'Second player number from /wordlescorep','min_value'=>1]],
        'wordlehistory'=>[['type'=>4,'name'=>'number','description'=>'Puzzle number, or omit for the latest game','min_value'=>1,'max_value'=>99999]],
        'wordlecalendar'=>[['type'=>4,'name'=>'year','description'=>'Calendar year in Eastern time','min_value'=>2021,'max_value'=>9999]],
        default=>[]
    };
}
function privateReport($embed,$buttons=[]){
    $data=['flags'=>64,'embeds'=>[$embed],'allowed_mentions'=>['parse'=>[]]];
    if($buttons)$data['components']=[['type'=>1,'components'=>$buttons]];
    return ['type'=>4,'data'=>$data];
}
function reportButton($label,$id,$off=false){
    return ['type'=>2,'style'=>2,'label'=>$label,'custom_id'=>$id,'disabled'=>$off];
}
function puzzleHistory($s,$cfg,$number){
    $games=$s['games'];$n=$number??array_key_last($games);
    $prev=$next=null;
    foreach($games as $key=>$g){
        if($key<$n)$prev=$key;
        if($key>$n){$next=$key;break;}
    }
    $lines=[];
    if(isset($games[$n])){
        $scores=$games[$n]['scores'];$w=gameWinners($scores);
        if(count($cfg['names'])>2){
            $lines[]=!$w?'**No solve**':(count($w)>1?'**Draw**':'**'.$cfg['names'][$w[0]].' won**');
            foreach($scores as $k=>$v)if($v!=='-')$lines[]=$cfg['names'][$k]."  ·  $v/6";
            if(count($lines)>26)$lines=[...array_slice($lines,0,26),'See original game for remaining players.'];
        }else{
        $w=outcome($scores);
        $lines[]=match($w){2=>'**Draw**',3=>'**No solve**',default=>'**'.$cfg['names'][$w].' won**'};
        foreach($scores as $k=>$v)$lines[]=$cfg['names'][$k].'  ·  '.($v==='-'?'Did not play':"$v/6");
        }
        $source=$games[$n]['source'];
        if(ctype_digit((string)$source))$lines[]='[View original game](https://discord.com/channels/'.$cfg['server'].'/'.$cfg['channel'].'/'.$source.')';
    }else $lines[]='No result saved for this puzzle.';
    return privateReport(['title'=>"Wordle #$n  ·  ".puzzleDate($n)->format('M j, Y'),'description'=>implode("\n",$lines),'color'=>0x538D4E],[
        reportButton('Previous','history:'.($prev??0),!$prev),reportButton('Next','history:'.($next??0),!$next),
        reportButton('Latest','history:'.array_key_last($games),$n===array_key_last($games))]);
}
function calendarReport($s,$cfg,$year,$q,$now){
    $today=easternWordle($now);
    if($year<2021||$year>(int)$today->format('Y')||$q<0||$q>3)return privateReport(['title'=>'Choose a year from 2021 through this year.']);
    $buttons=[];
    foreach(['Jan–Mar','Apr–Jun','Jul–Sep','Oct–Dec'] as $i=>$range)
        $buttons[]=reportButton($range,"calendar:$year:$i",$q===$i);
    $months=[];$lines=[];$games=$s['games'];
    $first=array_key_first($games);$last=array_key_last($games);
    for($m=1+$q*3;$m<=3+$q*3;$m++){
        $start=$today->setDate($year,$m,1)->setTime(0,0);
        $offset=(int)$start->format('w');$days=[];$text='';
        for($d=1;$d<=(int)$start->format('t');$d++){
            $n=puzzleOn($start)+$d-1;
            if(isset($games[$n])){
                $w=gameWinners($games[$n]['scores']);
                $days[$d]=!$w?3:(count($w)>1?2:(count($cfg['names'])>2?1:$w[0]));
            }else $days[$d]=$n>=$first&&$n<=$last?4:5;
            $text.=['🟨','🟩','⬜','🟥','🟪','⬛'][$days[$d]].sprintf('%02d',$d).($d%7===0?"\n":'');
        }
        $months[$start->format('F')]=compact('offset','days');
        $lines[]='**'.$start->format('F')."**\n".$text;
    }
    $legend='🟨 '.$cfg['names'][0].'   🟩 '.$cfg['names'][1]."   ⬜ Draw\n🟥 No solve   🟪 Missing   ⬛ Outside history   ·   Blue rim = today";
    if(count($cfg['names'])>2)$legend="🟩 Outright win   ⬜ Draw   🟥 No solve\n🟪 Missing   ⬛ Outside history   ·   Blue rim = today";
    $out=privateReport(['title'=>"$year · Wordle calendar",'description'=>$legend."\n".implode("\n",$lines)],$buttons);
    $out['visual']=['kind'=>'calendar','months'=>$months,'year'=>$year,'legend'=>$legend,'today'=>$today->format('Y-F-j')];
    return $out;
}
function scoreHealth($s,$now){
    $last=$s['lastCheck']??0;$board=$s['dashboard']??[];
    $files=glob(__DIR__.'/backups/????-??-??.json')?:[];
    $backup=$files?filemtime(end($files)):0;
    $lines=[($last&&$now-$last<180?'✅ On schedule':'⚠️ Check the minute job'),
        'Last successful check · '.($last?"<t:$last:R>":'Waiting for first run'),
        'Latest puzzle · #'.array_key_last($s['games']).'  ·  '.count($s['games']).' games',
        'Dashboard · '.(!empty($board['pinned'])?'Pinned':'Pin pending'),
        'Latest backup · '.($backup?"<t:$backup:R>":'None').'  ·  '.count($files).' saved',
        'Missing puzzles · '.(implode(', ',array_slice(missingPuzzles($s['games']),0,45))?:'None'),
        'Queued announcements · '.count($s['notices']??[])];
    return privateReport(['title'=>'Wordle Scorekeeper · Health','description'=>implode("\n",$lines)]);
}
function eventSummary($games,$cfg){
    $n=array_key_last($games);$last=array_pop($games);
    if(!$games)return [];
    if(count($cfg['names'])>2){
        $w=gameWinners($last['scores']);
        if(count($w)!==1)return [];
        $i=$w[0];$name=$cfg['names'][$i];$info=[];
        $before=leagueStats($games,$cfg['names']);
        $games[$n]=$last;
        $after=leagueStats($games,$cfg['names']);
        $wins=$after['wins'][$i];$run=$after['current'][$i];
        if($wins===max($after['wins'])&&count(array_keys($after['wins'],$wins))>1)$info[]="⚖️ $name tied for first · $wins wins";
        if($after['lastSwitch']===$n)$info[]="👑 $name takes the lead · $wins wins";
        if($run>1&&$run>$before['best'][$i])$info[]="🔥 New personal record · $name won $run in a row";
        return $info;
    }
    $w=outcome($last['scores']);if($w>1)return [];
    [$wins,$best,$current]=stats($games);
    $streak=isset($games[$n-1])?$current[$w]+1:1;
    $now=$wins[$w]+1;$other=$wins[1-$w];$name=$cfg['names'][$w];
    $info=[];
    if($now===$other)$info[]="⚖️ **Level on wins** · $now each";
    if($now===$other+1){
        $games[$n]=$last;
        $change=rivalry($games)['lastSwitch']===$n;
        if($change)$info[]='👑 **Lead change**'." · $name leads {$now}–{$other}";
    }
    if($streak>1&&$streak>$best[$w])$info[]="🔥 **New personal record** · $name won $streak in a row";
    return $info;
}
function trackNewResults(&$s,$old,$cfg){
    if(count($s['players']??[])>2)$cfg['names']=roster($s,$cfg);
    $games=$s['games'];$prefix=[];
    foreach($games as $n=>$game){
        $prefix[$n]=$game;
        if($n<=$old)continue;
        $info=eventSummary($prefix,$cfg);
        if($info)$s['notices']['game-'.$n]=['title'=>"Wordle #$n · Rivalry update",'description'=>implode("\n",$info)];
    }
    $gaps=missingPuzzles($games);
    if($gaps&&($s['gaps']??[])!==$gaps)$s['notices']['gap-'.array_key_last($games)]=[
        'title'=>'Missing Wordle results','description'=>implode(', ',array_slice($gaps,0,45))."\nCheck the game images and /wordlehistory. No winner was assumed."];
    $s['gaps']=$gaps;
}
function queueChampions(&$s,$now,$cfg){
    $today=easternWordle($now);
    $month=$today->modify('first day of this month')->setTime(0,0);
    $s['nextChampion']??=$month->format('Y-m');
    $start=new DateTimeImmutable($s['nextChampion'].'-01',$today->getTimezone());
    $last=puzzleDate(array_key_last($s['games']));
    while($start<$month){
        $end=$start->modify('+1 month');
        if($today<$end->setTime(14,0)||$last<$end->modify('-1 day'))break;
        $subset=array_filter($s['games'],fn($n)=>$n>=puzzleOn($start)&&$n<puzzleOn($end),ARRAY_FILTER_USE_KEY);
        if($subset&&count($s['players']??[])>2){
            $names=roster($s,$cfg);$stats=leagueStats($subset,$names);
            $max=max($stats['wins']);$leaders=array_keys($stats['wins'],$max,true);
            $title=!$max?'No outright wins':(count($leaders)>1?'Tied on wins':$names[$leaders[0]].' wins the month');
            $rows=leagueRows($stats,$names);$missing=(int)$start->format('t')-count($subset);
            $summary="Draws · {$stats['draws']}   Unsolved · {$stats['unsolved']}".($missing?"\n$missing dates unavailable.":'');
            if(count($rows)>20)$summary.="\nTop 20 of ".count($rows)." players";
            $s['notices']['month-'.$start->format('Y-m')]=['title'=>'🏆 '.$start->format('F Y').' · '.$title,
                'description'=>implode("\n",array_slice($rows,0,20))."\n".$summary];
        }elseif($subset){
            [$w]=stats($subset);$names=$cfg['names'];
            $title=$w[0]===$w[1]?'Tied on wins':$names[$w[0]>$w[1]?0:1].' wins the month';
            $missing=(int)$start->format('t')-count($subset);
            $s['notices']['month-'.$start->format('Y-m')]=['title'=>'🏆 '.$start->format('F Y').' · '.$title,
                'description'=>"$names[0] · **$w[0]** wins\n$names[1] · **$w[1]** wins\nDraws · $w[2]   Unsolved · $w[3]".($missing?"\nBased on recorded games. $missing dates unavailable.":'')];
        }
        $start=$end;$s['nextChampion']=$start->format('Y-m');
    }
}
function deliverNotices(&$s,$api,$base,$save){
    foreach(array_slice($s['notices']??[],0,2,true) as $id=>$embed){
        $api('POST',$base,['flags'=>4096,'allowed_mentions'=>['parse'=>[]],'nonce'=>'ws-'.$id,'enforce_nonce'=>true,'embeds'=>[$embed+['color'=>0xDAB55A]]]);
        unset($s['notices'][$id]);$save($s);
    }
}