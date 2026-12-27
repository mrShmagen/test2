<?php
if(!function_exists('send_json_response')){http_response_code(404);exit;}
require_once __DIR__.'/push.php';
try {
    $uid=(int)($_SESSION['user']['id']??0);
    if(!$uid)send_json_response(['success'=>false],401);
    $p=pv_push_db();
    if(!pv_cabinet_allowed(get_db_connection(),$_SESSION['user'])||!pv_push_q($p,'SELECT id FROM users WHERE id=?',[$uid])->fetchColumn())
        send_json_response(['success'=>false],401);
    if(!pv_push_enabled($p))send_json_response(['success'=>true,'enabled'=>false]);
    if(!pv_rate_limit('webpush',(string)$uid,100,60))send_json_response(['success'=>false],429);
    $method=$_SERVER['REQUEST_METHOD'];
    if($method==='POST') {
        if(!pv_https()||!pv_csrf_valid())send_json_response(['success'=>false],403);
        $in=json_decode(file_get_contents('php://input',false,null,0,16385),true);
        if(!is_array($in))throw new InvalidArgumentException('Некорректный запрос.');
        switch($in['action']??'') {
            case 'subscribe':
                if(!pv_push_keys())throw new RuntimeException('VAPID unavailable');
                pv_push_subscribe($p,$uid,$in);break;
            case 'unsubscribe':
                $t=pv_push_device_token();
                if($t)pv_push_q($p,'UPDATE pv_push_devices SET active=0 WHERE user_id=? AND device_hash=?',[$uid,hash('sha256',$t)]);break;
            case 'read':
                $id=filter_var($in['id']??null,FILTER_VALIDATE_INT);
                if(!$id||$id<1)throw new InvalidArgumentException('Некорректное сообщение.');
                pv_push_q($p,"UPDATE pv_push_inbox SET read_at=COALESCE(read_at,UTC_TIMESTAMP()),clicked_at=IF(?,COALESCE(clicked_at,UTC_TIMESTAMP()),clicked_at) WHERE user_id=? AND campaign_id=?",[(int)!empty($in['clicked']),$uid,$id]);break;
            case 'read_all':
                pv_push_q($p,'UPDATE pv_push_inbox SET read_at=UTC_TIMESTAMP() WHERE user_id=? AND read_at IS NULL',[$uid]);break;
            default:throw new InvalidArgumentException('Некорректное действие.');
        }
    }elseif($method!=='GET')send_json_response(['success'=>false],405);
    $t=pv_push_device_token();
    $device=$t?pv_push_q($p,'SELECT d.active FROM pv_push_devices d JOIN users u ON u.id=d.user_id WHERE d.user_id=? AND d.device_hash=? AND d.credential_hash=SHA2(u.password_hash,256)',[$uid,hash('sha256',$t)])->fetchColumn():false;
    $page=max(1,min(1000,(int)($_GET['page']??1)));$offset=($page-1)*30;
    $rows=pv_push_q($p,"SELECT c.id,c.title,c.body,c.link,c.scheduled_at,i.read_at FROM pv_push_inbox i JOIN pv_push_campaigns c ON c.id=i.campaign_id WHERE i.user_id=? AND c.state='ready' ORDER BY c.id DESC LIMIT 31 OFFSET $offset",[$uid])->fetchAll(PDO::FETCH_ASSOC);
    $unread=pv_push_q($p,"SELECT COUNT(*) FROM pv_push_inbox i JOIN pv_push_campaigns c ON c.id=i.campaign_id WHERE i.user_id=? AND i.read_at IS NULL AND c.state='ready'",[$uid])->fetchColumn();
    try{$keys=pv_push_keys();}catch(Throwable $e){$keys=null;error_log('Web Push public key unavailable');}
    send_json_response(['success'=>true,'enabled'=>true,'csrf'=>pv_csrf(),'publicKey'=>$keys['publicKey']??null,'subscribed'=>(bool)$device,'unread'=>(int)$unread,'more'=>count($rows)>30,'items'=>array_slice($rows,0,30)]);
}catch(InvalidArgumentException $e){send_json_response(['success'=>false,'message'=>$e->getMessage()],400);}
catch(Throwable $e){error_log('Web Push API: '.get_class($e));send_json_response(['success'=>false,'message'=>'Уведомления временно недоступны.'],503);}
