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
    if($i['type']!==2){http_response_code(400);exit;}
    if(empty($cfg['live'])){echo json_encode(['type'=>4,'data'=>['flags'=>64,'content'=>'Scorekeeper setup in progress.']]);exit;}
    echo json_encode(respondWordle($i,$cfg,readJson($dir.'/state.json')),JSON_THROW_ON_ERROR);
}catch(Throwable $e){http_response_code(500);}