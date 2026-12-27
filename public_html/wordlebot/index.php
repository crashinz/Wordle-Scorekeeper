<?php
ini_set('display_errors','0');
$dir=dirname(__DIR__,2).'/wordlebot';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit;}
try{
    require_once $dir.'/core.php';
    $cfg=require $dir.'/config.php';
    $ts=$_SERVER['HTTP_X_SIGNATURE_TIMESTAMP']??'';
    $sig=$_SERVER['HTTP_X_SIGNATURE_ED25519']??'';
    $raw=file_get_contents('php://input');
    if(!ctype_digit($ts)||abs(time()-(int)$ts)>300||strlen($sig)!==128||!ctype_xdigit($sig)
        ||!sodium_crypto_sign_verify_detached(hex2bin($sig),$ts.$raw,hex2bin($cfg['public_key']))){
        http_response_code(401);exit;
    }
    $i=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    if(($i['application_id']??'')!==$cfg['app']){http_response_code(401);exit;}
    header('Content-Type: application/json');
    if($i['type']===1){echo '{"type":1}';exit;}
    if(!in_array($i['type'],[2,3],true)){http_response_code(400);exit;}
    if(empty($cfg['live'])){echo json_encode(['type'=>4,'data'=>['flags'=>64,'content'=>'Scorekeeper setup in progress.']]);exit;}
    $state=readJson($dir.'/state.json');
    $cfg['names']=roster($state,$cfg);
    // A cached private command must not post publicly while Discord renames the commands.
    if(($i['data']['name']??'')==='wordlescore'&&empty($state['publicScoreId'])){
        echo json_encode(['type'=>4,'data'=>['flags'=>64,'content'=>'Updating command names. Try /wordlescorep privately in a few minutes.']]);exit;
    }
    if(($i['data']['name']??'')==='wordlescore'&&($i['data']['id']??'')!==$state['publicScoreId'])$i['data']['name']='wordlescorep';
    $reply=respondWordle($i,$cfg,$state);
    $visual=$reply['visual']??null;
    unset($reply['visual']);
    $action=$i['data']['custom_id']??'';
    if($i['type']===3&&(($i['message']['flags']??0)&64)&&preg_match('/^(calendar|history):/',$action)){
        $reply['type']=7;unset($reply['data']['flags']);$reply['data']['attachments']=[];
    }
    if(($visual||($i['type']===2&&in_array($i['data']['name']??'',['wordlescore','wordlescorep'],true)))&&is_file($dir.'/scorecard.php')){
        require_once $dir.'/scorecard.php';
        $reply=sendScoreCopy($reply,$i,$state,$cfg,$visual);
    }
    echo json_encode($reply,JSON_THROW_ON_ERROR);
}catch(Throwable $e){http_response_code(500);}