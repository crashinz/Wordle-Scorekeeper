<?php
// Player indexes never change. Older games can omit later arrivals.
function gameWinners($scores){
    $low=7;$winners=[];
    foreach($scores as $i=>$score){
        if($score==='-'||$score==='X')continue;
        if(!in_array($score,['1','2','3','4','5','6'],true))throw new Exception('Bad score');
        if((int)$score<$low){$low=(int)$score;$winners=[];}
        if((int)$score===$low)$winners[]=$i;
    }
    return $winners;
}
function playerLabel($name){
    $name=trim(preg_replace('/[\p{C}*_\x60~|<>@\[\]\\\\]+/u',' ',$name));
    preg_match('/^.{0,32}/u',$name,$match);
    return $match[0]?:'Player';
}
function roster($s,$cfg){
    $names=[];
    foreach($s['players'] as $i=>$id){
        $names[]=$cfg['names'][$i]??$s['labels'][$i]??('Player '.($i+1));
    }
    return $names;
}
function registerRecap(&$s,$m,$byId){
    $users=[];
    foreach($m['mentions']??[] as $u)$users[$u['id']]=$u;
    // Learn unique text aliases from Discord mentions. Never merge two Discord IDs.
    $candidates=[];
    foreach($users as $key=>$u){
        if(!isset($byId[$key]))continue;
        foreach([$u['member']['nick']??null,$u['global_name']??null,$u['username']??null] as $name){
            if($name!==null&&$name!=='')$candidates[$name][$key]=true;
        }
    }
    foreach($candidates as $name=>$ids){
        if(count($ids)!==1)continue;
        $id=(string)array_key_first($ids);
        $temp='name:'.$name;
        if(isset($byId[$temp]))continue;
        $slot=array_search($temp,$s['players'],true);
        if($slot!==false&&!in_array($id,$s['players'],true)){
            $s['players'][$slot]=$id;
            $s['aliases'][$name]=$id;
        }
        $s['aliases'][$name]??=$id;
    }
    foreach($byId as $key=>$score){
        $id=(string)$key;
        if(in_array($id,$s['players'],true))continue;
        $idx=count($s['players']);
        $s['players'][]=$id;
        $user=$users[$key]??[];
        $name=str_starts_with($id,'name:')?substr($id,5):($user['member']['nick']??$user['global_name']??$user['username']??('Player '.($idx+1)));
        $s['labels'][$idx]=playerLabel($name);
        if(str_starts_with($id,'name:'))$s['aliases'][$name]=$id;
    }
    return array_map(fn($id)=>$byId[$id]??'-',$s['players']);
}
function leagueStats($games,$names){
    $wins=$current=$best=array_fill(0,count($names),0);
    $dist=array_fill(0,count($names),array_fill(1,7,0));
    $draws=$unsolved=0;$previous=$leader=$lastSwitch=null;
    foreach($games as $n=>$game){
        $scores=$game['scores'];$w=gameWinners($scores);
        $winner=count($w)===1?$w[0]:null;
        if(!$w)$unsolved++;
        elseif($winner===null)$draws++;
        else{
            $wins[$winner]++;
            $top=array_keys($wins,max($wins),true);
            if(count($top)===1){
                if($leader!==null&&$leader!==$top[0])$lastSwitch=$n;
                $leader=$top[0];
            }
        }
        foreach($names as $i=>$name){
            $v=$scores[$i]??'-';
            if($v!=='-')$dist[$i][$v==='X'?7:(int)$v]++;
            $current[$i]=$winner===$i?($previous===$n-1?$current[$i]+1:1):0;
            $best[$i]=max($best[$i],$current[$i]);
        }
        $previous=$n;
    }
    $rank=$wins;arsort($rank,SORT_NUMERIC);
    return compact('wins','rank','draws','unsolved','current','best','dist','lastSwitch');
}
function leagueRows($stats,$names,$scores=[],$mode='all'){
    $rows=[];$last=null;$place=0;
    foreach($stats['rank'] as $i=>$wins){
        if($wins!==$last)$place=count($rows)+1;
        $last=$wins;$name=$names[$i];$row=$stats['dist'][$i];
        $played=array_sum($row);$solves=$played-$row[7];
        $streak=$stats['current'][$i];$best=$stats['best'][$i];
        $line="**#$place  $name** (P".($i+1).")  ·  $wins wins";
        if($mode==='stats'||$mode==='records'){
            $sum=0;$fast='—';
            for($j=1;$j<=6;$j++){
                $sum+=$row[$j]*$j;
                if($fast==='—'&&$row[$j])$fast="$j/6";
            }
            $avg=$solves?number_format($sum/$solves,2):'—';
            $line.="  ·  $played played\nStreak $streak  ·  Best $best  ·  Fastest $fast  ·  Avg $avg";
            if($mode==='stats')$line.="\nGuesses 1–6  ·  ".implode(' / ',array_slice($row,0,6))."  ·  Misses $row[7]";
        }elseif($scores){
            $v=$scores[$i]??'-';
            $line.='  ·  '.($v==='-'?'—':"$v/6").($streak>=2?"  🔥 $streak":'');
        }
        $rows[]=$line;
    }
    return $rows;
}
function leagueCard($games,$names,$mode,$label,$page=0){
    $n=array_key_last($games);$scores=$games[$n]['scores'];$w=gameWinners($scores);
    $result=!$w?'No solve':(count($w)>1?'Draw':$names[$w[0]].' wins');
    $stats=leagueStats($games,$names);
    $rows=leagueRows($stats,$names,$scores,$mode);
    $size=10;$pages=(int)ceil(count($rows)/$size);
    $page=min($page,$pages-1);
    $title=match($mode){'stats'=>'Player statistics','records'=>'Personal records',default=>"Wordle #$n  ·  $result"};
    $text="**$label**  ·  ".count($games)." games  ·  {$stats['draws']} draws  ·  {$stats['unsolved']} unsolved";
    $text.="\n\n".implode("\n",array_slice($rows,$page*$size,$size));
    $footer=($mode==='stats'||$mode==='records'?"Through #$n":"Latest scores from #$n")."  ·  P = player number";
    if($pages>1)$footer.="  ·  Page ".($page+1)."/$pages";
    if(missingPuzzles($games))$footer.='  ·  Gaps in history';
    return ['title'=>$title,'color'=>count($w)>1?0xC9B458:0x538D4E,'description'=>$text,'footer'=>['text'=>$footer]];
}
function leagueNav($total,$page,$prefix){
    $buttons=[];
    if($page>0)$buttons[]=reportButton('Previous page',$prefix.($page-1));
    if(($page+1)*10<$total)$buttons[]=reportButton('Next page',$prefix.($page+1));
    return $buttons;
}
function pairReport($s,$names,$a,$b){
    if(!isset($names[$a],$names[$b])||$a===$b)return privateReport(['title'=>'Choose two different player numbers from /wordlescorep.']);
    $games=[];
    foreach($s['games'] as $n=>$g){
        $x=$g['scores'][$a]??'-';$y=$g['scores'][$b]??'-';
        if($x!=='-'&&$y!=='-')$games[$n]=['scores'=>[$x,$y]];
    }
    $card=rivalryCard(['games'=>$games],['names'=>[$names[$a],$names[$b]]]);
    $card['description']=$card['description']."\nOnly games both played count. Other players’ scores are excluded.";
    return privateReport($card);
}
