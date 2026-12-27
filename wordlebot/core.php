<?php
declare(strict_types=1);
require_once __DIR__.'/reports.php';
function readJson($path){
    return json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
}
function saveJson($path,$data){
    $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    if(file_put_contents($path.'.tmp',$json)!==strlen($json)||!rename($path.'.tmp',$path))
        throw new Exception('Cannot save private data');
}
function outcome($scores){
    [$a,$b]=$scores;
    if(!in_array($a,['1','2','3','4','5','6','X','-'],true)||!in_array($b,['1','2','3','4','5','6','X','-'],true))throw new Exception('Bad score');
    $x=is_numeric($a)?(int)$a:7;$y=is_numeric($b)?(int)$b:7;
    if(min($x,$y)===7)return 3;
    return $x===$y?2:($x<$y?0:1);
}
function recap($m,$aliases=[]){
    $body=$m['content']??'';
    foreach($m['embeds']??[] as $e){
        $body.="\n".($e['title']??'')."\n".($e['description']??'');
        foreach($e['fields']??[] as $f)$body.="\n".$f['name']." ".$f['value'];
    }
    $body=str_replace(['*',chr(96)],'',$body);
    if(!preg_match('/yesterday[’\x27]s results/i',$body))return null;
    if(!preg_match('/\b(\d+)[ -]day streak/i',$body,$day))throw new Exception('Recap format needs review');
    // Discord can mix real mentions and unlinked @display names in the same recap.
    $body=preg_replace_callback('/(?<!<)@([^@<\r\n]+)/u',function($match)use($aliases){
        $name=trim($match[1]);
        if($name==='')throw new Exception('Missing player name');
        $id=(string)($aliases[$name]??('name:'.$name));
        return ctype_digit($id)?'<@'.$id.'> ':'<@name:'.bin2hex(substr($id,5)).'> ';
    },$body);
    preg_match_all('/(?<!\d)([1-6X])\s*\/\s*6\s*:|<@!?(\d{17,20}|name:[a-f0-9]+)>/i',$body,$matches,PREG_SET_ORDER);
    $scores=[];$value=null;
    foreach($matches as $item){
        if($item[1]!=='')$value=strtoupper($item[1]);
        elseif($value!==null){
            $id=$item[2];
            if(str_starts_with($id,'name:'))$id='name:'.hex2bin(substr($id,5));
            if(isset($scores[$id]))throw new Exception('Duplicate player in recap');
            $scores[$id]=$value;
        }
    }
    if(!$scores)throw new Exception('Check player mentions and recap format');
    return [(int)$day[1],$scores];
}
function recordGame(&$state,$number,$scores,$source){
    gameWinners($scores);
    if(isset($state['games'][$number])){
        if($state['games'][$number]['scores']!==$scores)throw new Exception("Conflicting result for #$number");
        return false;
    }
    $state['games'][$number]=['scores'=>$scores,'source'=>$source];
    ksort($state['games'],SORT_NUMERIC);
    return true;
}
function ingest(&$s,$m){
    if(($m['author']['id']??'')!==$s['official']||empty($m['author']['bot']))return;
    $parsed=recap($m,$s['aliases']??[]);
    if(!$parsed)return;
    [$day,$byId]=$parsed;
    $num=$s['offset']+$day;
    if($day<$s['lastDay'])throw new Exception('Group streak reset. Re-anchor with the puzzle number printed on the image.');
    $pair=registerRecap($s,$m,$byId);
    if(recordGame($s,$num,$pair,$m['id']))$s['queue'][(string)$num]=true;
    $s['lastDay']=$day;
}
function stats($games){
    $counts=[0,0,0,0];$best=$current=[0,0];$dist=[array_fill(1,7,0),array_fill(1,7,0)];
    $prev=null;
    foreach($games as $number=>$game){
        $winner=outcome($game['scores']);$counts[$winner]++;
        if($prev!==$number-1)$current=[0,0];
        $prev=$number;
        foreach($game['scores'] as $i=>$score){
            if($score!=='-')$dist[$i][$score==='X'?7:(int)$score]++;
            $current[$i]=$winner===$i?$current[$i]+1:0;
            $best[$i]=max($best[$i],$current[$i]);
        }
    }
    return [$counts,$best,$current,$dist];
}
function board($s,$cfg,$mode='all',$number=null,$now=null,$page=0){
    $now??=time();
    $games=$s['games'];
    $zone=new DateTimeZone('America/New_York');
    $today=(new DateTimeImmutable('@'.$now))->setTimezone($zone);
    $epoch=new DateTimeImmutable('2021-06-19',$zone);
    $period=match($mode){'month'=>'Y-m','year'=>'Y',default=>null};
    if($period)$games=array_filter($games,fn($n)=>$epoch->modify("+$n days")->format($period)===$today->format($period),ARRAY_FILTER_USE_KEY);
    if($number!==null)$games=array_filter($games,fn($k)=>$k<=$number,ARRAY_FILTER_USE_KEY);
    $number??=array_key_last($games);
    $names=$cfg['names'];
    if(!$games)return ['title'=>'Wordle Scorekeeper','description'=>'No results for this period yet.'];
    if(count($s['players']??[])>2){
        $label=match($mode){'month'=>$today->format('F Y'),'year'=>$today->format('Y'),default=>'All time'};
        return leagueCard($games,roster($s,$cfg),$mode,$label,$page);
    }
    [$wins,$best,$current,$dist]=stats($games);
    $scores=$games[$number]['scores'];$winner=outcome($scores);
    $title=match($winner){2=>'Draw',3=>'No solve',default=>$names[$winner].' wins'};
    $label=match($mode){'month'=>$today->format('F Y'),'year'=>$today->format('Y'),default=>'All time'};
    $lines=[];
    foreach($scores as $i=>$v)$lines[]=$names[$i].'  **'.($v==='-'?'Did not play':$v.'/6').'**';
    $fields=[];
    foreach([$names[0],$names[1],'Draws'] as $k=>$name)$fields[]=['name'=>$name,'value'=>'**'.number_format($wins[$k]).'**','inline'=>true];
    if($mode==='stats')foreach($dist as $i=>$row){
        $total=array_sum($row)-$row[7];$sum=0;
        for($j=1;$j<=6;$j++)$sum+=$j*$row[$j];
        $avg=$total?number_format($sum/$total,2):'—';
        $fields[]=['name'=>$names[$i].' · '.array_sum($row).' played','value'=>"Average solved in **$avg** · Best win streak **".$best[$i]."**\nGuesses 1–6  ·  ".implode(' / ',array_slice($row,0,6)).'  ·  Misses '.$row[7]];
    }
    $lead=abs($wins[0]-$wins[1]);
    $summary=$lead?$names[$wins[0]>$wins[1]?0:1].' leads by '.$lead:'Level on wins';
    if(max($current)>=2)$summary.='  ·  '.max($current).' straight for '.$names[array_search(max($current),$current)];
    $missing=max(array_keys($games))-min(array_keys($games))+1-count($games);
    return ['title'=>"Wordle #$number  ·  $title",'color'=>$winner===2?0xC9B458:0x538D4E,
        'description'=>implode('   •   ',$lines)."\n\n**$label**  ·  ".count($games)." games\n".$summary,
        'fields'=>$fields,'footer'=>['text'=>'Wordle Scorekeeper'.($wins[3]?'  ·  '.$wins[3].' unsolved':'').($missing?"  ·  $missing missing":'')]];
}
function scoreButtons($kind='copy'){
    $row=[];
    foreach(['stats'=>'Statistics','month'=>'This Month','records'=>'Records'] as $key=>$label)
        $row[]=['type'=>2,'style'=>2,'label'=>$label,'custom_id'=>"score:$kind:$key"];
    $row[]=reportButton('Calendar',"score:$kind:calendar");
    $row[]=reportButton('Rivalry',"score:$kind:rivalry");
    return [['type'=>1,'components'=>$row]];
}
function recordsCard($s,$cfg){
    [$wins,$best,$current,$dist]=stats($s['games']);
    $fields=[];
    foreach($cfg['names'] as $i=>$name){
        $fast='No solves';
        for($d=1;$d<=6;$d++)if($dist[$i][$d]){$fast="$d/6  ·  ".$dist[$i][$d].' times';break;}
        $fields[]=['name'=>$name,'value'=>"Best solve  ·  $fast\nLongest win streak  ·  **".$best[$i]."**\nCurrent win streak  ·  **".$current[$i].'**'];
    }
    return ['title'=>'Wordle · Personal records','color'=>0x538D4E,'fields'=>$fields];
}
function commands(){
    return ['wordlehealth'=>'Private · Check last refresh, dashboard, backups and missing games',
        'wordlehistory'=>'Private · Browse games or find a puzzle by number',
        'wordlecalendar'=>'Private · Numbered calendar by year and quarter',
        'wordlerivalry'=>'Private · Head-to-head wins, biggest leads and comebacks',
        'wordlescore'=>'Public · Post a silent copy of the standings','wordlescorep'=>'Private · Show the standings only to you',
        'wordlestats'=>'Private guess averages, distribution and win streaks','wordlemonth'=>'Private monthly leaderboard',
        'wordleyear'=>'Private yearly leaderboard','wordlehelp'=>'Private scoring rules and commands'];
}
function respondWordle($i,$cfg,$s){
    $private=fn($text)=>['type'=>4,'data'=>['flags'=>64,'content'=>$text,'allowed_mentions'=>['parse'=>[]]]];
    if(($i['guild_id']??'')!==$cfg['server']||($i['channel_id']??'')!==$cfg['channel'])return $private('Use this command in the configured Wordle channel.');
    $cmd=$i['data']['name']??'';
    $options=array_column($i['data']['options']??[],'value','name');
    $multi=count($s['players']??[])>2;
    if($multi)$cfg['names']=roster($s,$cfg);
    $page=0;
    $now=time();$date=easternWordle($now);
    if(($i['type']??2)===3){
        $id=$i['data']['custom_id']??'';
        if(preg_match('/^history:([1-9][0-9]{0,4})$/D',$id,$nav))return puzzleHistory($s,$cfg,(int)$nav[1]);
        if(preg_match('/^calendar:([0-9]{4}):([0-3])$/D',$id,$nav))return calendarReport($s,$cfg,(int)$nav[1],(int)$nav[2],$now);
        if(preg_match('/^league:(all|month|year|stats|records):([0-9]{1,6})$/D',$id,$nav)){
            $cmd='wordle'.($nav[1]==='all'?'scorep':$nav[1]);$page=(int)$nav[2];
        }elseif(!preg_match('/^score:(?:copy|live):(stats|month|records|calendar|rivalry)$/D',$i['data']['custom_id']??'',$match))return $private('Unknown button.');
        else $cmd='wordle'.$match[1];
        if($cmd==='wordlerecords'&&$multi){
            return privateReport(board($s,$cfg,'records',null,$now,$page),leagueNav(count($s['players']),$page,'league:records:'));
        }
        if($cmd==='wordlerecords')return ['type'=>4,'data'=>['flags'=>64,'embeds'=>[recordsCard($s,$cfg)],'allowed_mentions'=>['parse'=>[]]]];
    }
    if(!isset(commands()[$cmd]))return $private('Use /wordlescore for a public copy or /wordlescorep for a private one.');
    if($cmd==='wordlehealth')return scoreHealth($s,$now);
    if($cmd==='wordlehistory')return puzzleHistory($s,$cfg,$options['number']??null);
    if($cmd==='wordlerivalry'&&!$multi&&$options){
        if(max($options)>2||(($options['first']??null)===($options['second']??null)))return $private('Choose P1 and P2 for this two-player game.');
    }
    if($cmd==='wordlerivalry'&&$multi){
        $leaders=array_keys(leagueStats($s['games'],$cfg['names'])['rank']);
        $a=isset($options['first'])?$options['first']-1:$leaders[0];
        $b=isset($options['second'])?$options['second']-1:($a===$leaders[0]?$leaders[1]:$leaders[0]);
        return pairReport($s,$cfg['names'],$a,$b);
    }
    if($cmd==='wordlerivalry')return privateReport(rivalryCard($s,$cfg));
    if($cmd==='wordlecalendar'){
        $year=$options['year']??(int)$date->format('Y');
        return calendarReport($s,$cfg,$year,$year===(int)$date->format('Y')?intdiv((int)$date->format('n')-1,3):0,$now);
    }
    if($cmd==='wordlehelp'){
        $lines=['**Wordle Scorekeeper**','Lowest successful score wins. Solo solves count. Equal solves draw. No solves earn no wins.',
            'The bot posts and pins a fresh board after each official recap. All five buttons reply privately.',
            $multi?'P numbers identify players. Use /wordlerivalry first:1 second:3 to compare P1 and P3. The button compares the top two.':'Last 5 games · Player initials show wins, = means draw, X means no solve.'];
        foreach(commands() as $name=>$desc)$lines[]='/'.$name.'  ·  '.$desc;
        return $private(implode("\n",$lines));
    }
    $mode=match($cmd){'wordlemonth'=>'month','wordleyear'=>'year','wordlestats'=>'stats',default=>'all'};
    $out=['flags'=>$cmd==='wordlescore'?4096:64,'allowed_mentions'=>['parse'=>[]],'embeds'=>[board($s,$cfg,$mode,null,$now,$page)]];
    if($mode==='all')$out['components']=scoreButtons();
    $reply=['type'=>4,'data'=>$out];
    if($multi&&($navButtons=leagueNav(count($s['players']),$page,"league:$mode:"))){
        $reply['data']['components'][]=['type'=>1,'components'=>$navButtons];
    }
    if(!$multi&&$cmd==='wordlestats')$reply['visual']=['kind'=>'chart'];
    return $reply;
}
