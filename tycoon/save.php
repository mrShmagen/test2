<?php
require_once __DIR__.'/empire_db.php';
header('Cache-Control: no-store, private');header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');
function respond($status,$data){http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST')respond(405,['ok'=>false]);
$token=empire_demo_token();if(!$token||!hash_equals(hash('sha256','save:'.$token),(string)($_SERVER['HTTP_X_EMPIRE_CSRF']??'')))respond(403,['ok'=>false]);
if((int)($_SERVER['CONTENT_LENGTH']??0)>3500000)respond(413,['ok'=>false]);
try{
 $raw=file_get_contents('php://input',false,null,0,3500001);if(strlen($raw)>3500000)respond(413,['ok'=>false]);
 $body=json_decode($raw,true,128,JSON_THROW_ON_ERROR);$rev=$body['revision']??null;$state=$body['state']??null;
 if(!is_int($rev)||$rev<0||$rev>2147483640||!is_array($state)||($state['v']??null)!==2||!is_array($state['tiles']??null)||count($state['tiles'])>40000||!isset($state['tiles'][20100])||!is_array($state['r']??null)||!is_int($state['seed']??null))respond(422,['ok'=>false]);
 // The browser snapshot is intentionally UNTRUSTED and can never authorize a real reward.
 $json=json_encode($state,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$hash=hash('sha256',$token);$db=empire_db();
 if($rev===0){$q=$db->prepare("INSERT IGNORE INTO empire_demo_saves(token_hash,state,revision) VALUES(?,?,1)");$q->bind_param('ss',$hash,$json);}
 else{$q=$db->prepare("UPDATE empire_demo_saves SET state=?,revision=revision+1 WHERE token_hash=? AND revision=?");$q->bind_param('ssi',$json,$hash,$rev);}
 $q->execute();if($q->affected_rows!==1)respond(409,['ok'=>false,'conflict'=>true]);respond(200,['ok'=>true,'revision'=>$rev+1]);
}catch(JsonException $e){respond(422,['ok'=>false]);}catch(Throwable $e){error_log('Empire snapshot: '.$e->getMessage());respond(503,['ok'=>false]);}
