<?php
if(session_status()===PHP_SESSION_NONE)session_start();
require_once __DIR__.'/app_push_common.php';
if($_SERVER['REQUEST_METHOD']!=='POST'||($_SERVER['HTTP_X_PIVLAND_APP']??'')!=='1')app_push_json(['ok'=>false],405);
$origin=$_SERVER['HTTP_ORIGIN']??'';
if($origin!==''&&$origin!=='https://app.pivland.ru')app_push_json(['ok'=>false],403);
if(isset($_SERVER['HTTP_SEC_FETCH_SITE'])&&$_SERVER['HTTP_SEC_FETCH_SITE']!=='same-origin')app_push_json(['ok'=>false],403);
$raw=file_get_contents('php://input',false,null,0,8193);
if(strlen($raw)>8192)app_push_json(['ok'=>false],413);
$d=json_decode($raw,true);
if(!is_array($d)||!is_string($d['token']??null)||!is_string($d['install_key']??null)||!is_bool($d['enabled']??null))app_push_json(['ok'=>false],400);
$token=$d['token'];$key=$d['install_key'];
if(!preg_match('/\A[A-Za-z0-9_:\-\.]{16,2048}\z/',$token)||!preg_match('/\A[a-f0-9\-]{72}\z/',$key))app_push_json(['ok'=>false],400);
$uid=(int)($_SESSION['user']['id']??0);
$sh=hash('sha256',session_id());$ih=hash('sha256',$key);$th=hash('sha256',$token);
$enabled=$d['enabled']&&$uid>0;
try {
    $db=app_push_db();$db->beginTransaction();
    $q=$db->prepare('SELECT id FROM app_push_devices WHERE install_hash=? FOR UPDATE');$q->execute([$ih]);$device=$q->fetchColumn();
    if(!$enabled){
        if($device)$db->prepare('UPDATE app_push_devices SET enabled=0,user_id=NULL,session_hash=NULL WHERE id=?')->execute([$device]);
    }elseif($device){
        $db->prepare('UPDATE app_push_devices SET token_hash=?,fcm_token=?,user_id=?,session_hash=?,enabled=1,updated_at=NOW() WHERE id=?')->execute([$th,$token,$uid,$sh,$device]);
    }else{
        $db->prepare('INSERT INTO app_push_devices(install_hash,token_hash,fcm_token,user_id,session_hash,enabled) VALUES(?,?,?,?,?,1)')->execute([$ih,$th,$token,$uid,$sh]);
    }
    $db->commit();app_push_json(['ok'=>true,'linked'=>$enabled]);
}catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();error_log('App push register: '.get_class($e));app_push_json(['ok'=>false],503);}
