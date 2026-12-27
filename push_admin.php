<?php
if(!function_exists('is_admin')||!is_admin()){http_response_code(404);exit;}
require_once __DIR__.'/push_queue.php';
require_once __DIR__.'/loyalty_1c.php';
$pushReady=false;$pushConf=[];$pushCampaigns=[];$pushShops=[];$pushKeys=false;$pushDevices=0;$pushDiagnostics=[];
try {
    $pushDb=pv_push_db();pv_push_migrate($pushDb);$pushReady=true;
    $pushConf=pv_push_config($pushDb);
    if(isset($_POST['push_save'])) {
        $enabled=isset($_POST['push_enabled']);$receipt=isset($_POST['push_receipt']);$bonus=isset($_POST['push_bonus']);$gold=isset($_POST['push_gold']);
        $cursor=null;
        if($enabled) {
            if(!is_file(__DIR__.'/push-deps/vendor/autoload.php'))throw new RuntimeException('Библиотека Web Push не установлена.');
            pv_push_keys(true);
        }
        // Start from the current exchange head when enabling receipt polling; no historical blast.
        if($enabled&&($receipt||$bonus)&&(!$pushConf['enabled']||(!$pushConf['receipt_enabled']&&!$pushConf['bonus_enabled'])||($receipt&&!$pushConf['receipt_enabled'])||($bonus&&!$pushConf['bonus_enabled'])))
            $cursor=(string)loyalty1c_db()->query('SELECT COALESCE(MAX(id),0) FROM loyalty_receipts')->fetchColumn();
        pv_push_q($pushDb,'UPDATE pv_push_config SET enabled=?,receipt_enabled=?,bonus_enabled=?,gold_enabled=?,receipt_cursor=COALESCE(?,receipt_cursor) WHERE id=1',[(int)$enabled,(int)$receipt,(int)$bonus,(int)$gold,$cursor]);
        $message='Настройки уведомлений сохранены.';
    }
    if(isset($_POST['push_create'])) {
        if(!pv_push_enabled($pushDb))throw new InvalidArgumentException('Сначала включите систему.');
        $type=$_POST['push_target']??'';$title=$_POST['push_title']??'';$body=$_POST['push_body']??'';$link=$_POST['push_link']??'';
        if(!is_string($title)||!is_string($body)||!is_string($link)||!isset(pv_push_links()[$link])||trim($title)===''||trim($body)===''||mb_strlen($title)>120||mb_strlen($body)>500)
            throw new InvalidArgumentException('Проверьте заголовок, текст и ссылку.');
        $value='';
        if($type==='one') {
            $login=$_POST['push_login']??'';
            if(!is_string($login)||strlen($login)>160||trim($login)==='')throw new InvalidArgumentException('Введите точный логин клиента.');
            $id=pv_push_q($pushDb,'SELECT id FROM users WHERE login=?',[trim($login)])->fetchColumn();
            if(!$id)throw new InvalidArgumentException('Клиент не найден.');
            $value=(string)$id;
        }elseif($type==='shop') {
            $value=$_POST['push_shop']??'';
            if(!is_string($value)||$value===''||mb_strlen($value)>160||!pv_push_q(loyalty1c_db(),'SELECT 1 FROM loyalty_receipts WHERE store_name=? LIMIT 1',[$value])->fetchColumn())throw new InvalidArgumentException('Выберите магазин из списка.');
        }elseif(in_array($type,['active','inactive'],true)) {
            $days=filter_var($_POST['push_days']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>365]]);
            if(!$days)throw new InvalidArgumentException('Укажите от 1 до 365 дней.');
            $value=(string)$days;
        }elseif($type!=='all')throw new InvalidArgumentException('Выберите получателей.');
        if($type!=='one'&&($_POST['push_confirm']??'')!=='YES')throw new InvalidArgumentException('Подтвердите массовую рассылку.');
        $schedule=$_POST['push_schedule']??'';
        if(!is_string($schedule))throw new InvalidArgumentException('Проверьте время.');
        $when=new DateTimeImmutable('now',new DateTimeZone('UTC'));
        if($schedule!=='') {
            $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$schedule,new DateTimeZone('Europe/Moscow'));
            if(!$d||$d->format('Y-m-d\TH:i')!==$schedule||$d->getTimestamp()<time()-60)throw new InvalidArgumentException('Выберите будущее время по Москве.');
            $when=$d->setTimezone(new DateTimeZone('UTC'));
        }
        $token=$_POST['push_token']??'';
        if(!is_string($token)||!preg_match('/\A[a-f0-9]{64}\z/',$token))throw new InvalidArgumentException('Обновите страницу.');
        pv_push_q($pushDb,"INSERT IGNORE INTO pv_push_campaigns(title,body,target,target_value,link,preview,scheduled_at,event_key,admin_id,created_at)
         VALUES (?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())",[trim($title),trim($body),$type,$value,$link,(int)isset($_POST['push_preview']),$when->format('Y-m-d H:i:s'),hash('sha256','manual:'.$_SESSION['user']['id'].':'.$token),(int)$_SESSION['user']['id']]);
        header('Location: admin.php?tab=push&queued=1',true,303);exit;
    }
    if(isset($_POST['push_cancel'])) {
        $id=filter_var($_POST['push_cancel'],FILTER_VALIDATE_INT);
        if($id&&$id>0) {
            // Cancel future deliveries; sent notifications cannot be recalled.
            pv_push_q($pushDb,"UPDATE pv_push_campaigns SET state='cancelled' WHERE id=? AND state IN ('pending','ready')",[$id]);
            pv_push_q($pushDb,"UPDATE pv_push_delivery SET state='skipped' WHERE campaign_id=? AND state='pending'",[$id]);
            $message='Неотправленная часть рассылки отменена.';
        }
    }
    if(isset($_POST['push_check'])) {
        foreach(['fcm.googleapis.com','web.push.apple.com','updates.push.services.mozilla.com'] as $host) {
            $ch=curl_init('https://'.$host);curl_setopt_array($ch,[CURLOPT_NOBODY=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>5,CURLOPT_FOLLOWLOCATION=>false]);
            $ok=curl_exec($ch);$pushDiagnostics[$host]=$ok===false?'Ошибка соединения (cURL '.curl_errno($ch).')':'HTTPS доступен, HTTP '.curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
        }
    }
}catch(Throwable $e){$error=$e instanceof InvalidArgumentException?$e->getMessage():'Ошибка настройки уведомлений. Проверьте миграцию, PHP и приватный каталог.';error_log('Web Push admin: '.get_class($e));}
if($pushReady)try {
    $pushConf=pv_push_config($pushDb);$pushKeys=(bool)pv_push_keys();
    $pushDevices=(int)$pushDb->query("SELECT COUNT(*) FROM pv_push_devices d JOIN users u ON u.id=d.user_id WHERE d.active=1 AND d.credential_hash=SHA2(u.password_hash,256)")->fetchColumn();
    $pushCampaigns=$pushDb->query("SELECT c.*,
        (SELECT COUNT(*) FROM pv_push_inbox i WHERE i.campaign_id=c.id) recipients,
        (SELECT COUNT(*) FROM pv_push_inbox i WHERE i.campaign_id=c.id AND read_at IS NOT NULL) reads,
        (SELECT COUNT(*) FROM pv_push_inbox i WHERE i.campaign_id=c.id AND clicked_at IS NOT NULL) clicks,
        (SELECT COUNT(*) FROM pv_push_delivery d WHERE d.campaign_id=c.id AND state='accepted') accepted,
        (SELECT COUNT(*) FROM pv_push_delivery d WHERE d.campaign_id=c.id AND state IN ('pending','sending')) waiting,
        (SELECT COUNT(*) FROM pv_push_delivery d WHERE d.campaign_id=c.id AND state IN ('failed','expired','skipped','unknown')) failures
        FROM pv_push_campaigns c ORDER BY c.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
    try{$pushShops=loyalty1c_db()->query("SELECT DISTINCT store_name FROM loyalty_receipts WHERE store_name<>'' ORDER BY store_name")->fetchAll(PDO::FETCH_COLUMN);}catch(Throwable $e){error_log('Web Push shop list unavailable');}
}catch(Throwable $e){error_log('Web Push admin status: '.get_class($e));}
