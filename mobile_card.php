<?php
if(session_status()===PHP_SESSION_NONE) session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
function mobile_card_reply(int $status,array $data): void {http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE);exit;}
$uid=(int)($_SESSION['user']['id']??0);
if(!$uid) mobile_card_reply(401,['status'=>'auth']);
session_write_close();
try {
 require_once __DIR__.'/pass.php';
 require_once __DIR__.'/loyalty_1c.php';
 $card=loyalty1c_card($uid);
 if(!$card) mobile_card_reply(200,['status'=>'unlinked']);
 if((int)$card['is_active']!==1||empty($card['barcode'])) mobile_card_reply(200,['status'=>'inactive']);
 mobile_card_reply(200,['status'=>'ok','barcode'=>(string)$card['barcode'],'cashback'=>$card['cashback_percent']]);
} catch(Throwable $e){error_log('Mobile card unavailable: '.get_class($e));mobile_card_reply(503,['status'=>'error']);}
