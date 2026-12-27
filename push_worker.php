<?php
// CLI only. No sending from HTTP or test commands.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/push.php';
require_once __DIR__.'/loyalty_1c.php';
require_once __DIR__.'/push_queue.php';
require_once __DIR__.'/push_worker_diagnostics.php';
// Debug always takes precedence over --run; never lock, migrate, write, or send.
if(in_array('--debug',$argv,true)) {
    echo "Web Push diagnostics (read-only; no notifications)\n";
    $site=null;$exchange=null;
    $ok=pv_push_debug_step('site.connect',static function()use(&$site){$site=pv_push_db();});
    if($site!==null&&!pv_push_debug_site($site))$ok=false;
    if(!pv_push_debug_step('exchange.connect',static function()use(&$exchange){$exchange=loyalty1c_db();}))$ok=false;
    if($exchange!==null&&!pv_push_debug_exchange($exchange))$ok=false;
    echo $ok?"All SQL probes passed; no notifications sent.\n":"Some SQL probes failed; no notifications sent.\n";
    exit($ok?0:1);
}
if(in_array('--check', $argv,true)) {
    // HTTPS HEAD to fixed provider hosts; no subscription, token or notification.
    foreach(['https://fcm.googleapis.com','https://web.push.apple.com','https://updates.push.services.mozilla.com'] as $url) {
        $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_NOBODY=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10,CURLOPT_FOLLOWLOCATION=>false]);
        $ok=curl_exec($ch);echo $url.' '.($ok===false?'unreachable: '.curl_errno($ch):'HTTP '.curl_getinfo($ch,CURLINFO_RESPONSE_CODE)).PHP_EOL;
        curl_close($ch);
    }
    exit;
}
if(!in_array('--run',$argv,true)){echo "Use --debug, --check or --run\n";exit(2);}
$phase='site-connect';
try {
    $p=pv_push_db();$phase='migration';pv_push_migrate($p);
    $phase='worker-lock';
    $lock='pv_webpush_'.substr(hash('sha256',DB_NAME),0,24);
    if((int)pv_push_q($p,'SELECT GET_LOCK(?,0)',[$lock])->fetchColumn()!==1)exit;
    try {
        $phase='heartbeat';
        $p->exec('UPDATE pv_push_config SET worker_at=UTC_TIMESTAMP() WHERE id=1');
        // If a process died after sending, do not automatically repeat an ambiguous delivery.
        $phase='recover-delivery';
        $p->exec("UPDATE pv_push_delivery SET state='unknown' WHERE state='sending'");
        $phase='settings';
        $conf=pv_push_config($p);
        if(empty($conf['enabled']))exit;
        $deadline=microtime(true)+45;
        if(!empty($conf['receipt_enabled'])||!empty($conf['bonus_enabled'])) try {pv_push_receipt_events($p,loyalty1c_db());}catch(Throwable $e){error_log('Web Push receipts: '.pv_push_worker_error($e));}
        $phase='due-campaigns';
        foreach($p->query("SELECT * FROM pv_push_campaigns WHERE state='pending' AND scheduled_at<=UTC_TIMESTAMP() ORDER BY id LIMIT 10")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            if(microtime(true)>$deadline||!pv_push_enabled($p))break;
            try {pv_push_expand($p,$c, in_array($c['target'],['shop','active','inactive'],true)?loyalty1c_db():null);}
            catch(Throwable $e){error_log('Web Push audience: '.pv_push_worker_error($e));}
        }
        $phase='transport-setup';
        $keys=pv_push_keys();
        if(!$keys||!is_file(__DIR__.'/push-deps/vendor/autoload.php'))exit;
        require_once __DIR__.'/push-deps/vendor/autoload.php';
        $webpush=new \Minishlink\WebPush\WebPush(['VAPID'=>['subject'=>'https://app.pivland.ru','publicKey'=>$keys['publicKey'],'privateKey'=>$keys['privateKey']]],['TTL'=>3600,'urgency'=>'normal'],8,['allow_redirects'=>false,'connect_timeout'=>4]);
        $phase="pending-deliveries";
        $jobs=$p->query(pv_push_worker_jobs_sql())->fetchAll(PDO::FETCH_ASSOC);
        foreach($jobs as $j) {
            if(microtime(true)>$deadline||!pv_push_enabled($p))break;
            // Recheck ownership, cancellation and credential fingerprint immediately before sending.
            $phase="device-ownership";
            $current=pv_push_q($p,pv_push_worker_current_sql(),[$j['campaign_id'],$j['device_id']])->fetch(PDO::FETCH_ASSOC);
            if(!$current||!$current['credential_ok']||!$current['active']||$current['campaign_state']!=='ready'||(int)$current['user_id']!==(int)$j['user_id']||$current['endpoint_hash']!==$j['endpoint_hash']||!pv_push_endpoint($current['endpoint'])) {
                pv_push_q($p,"UPDATE pv_push_delivery SET state='skipped' WHERE campaign_id=? AND device_id=?",[$j['campaign_id'],$j['device_id']]);continue;
            }
            pv_push_q($p,"UPDATE pv_push_delivery SET state='sending',attempted_at=UTC_TIMESTAMP() WHERE campaign_id=? AND device_id=?",[$j['campaign_id'],$j['device_id']]);
            $state='unknown';$code=null;
            try {
                $sub=\Minishlink\WebPush\Subscription::create(['endpoint'=>$current['endpoint'],'publicKey'=>$current['public_key'],'authToken'=>$current['auth_token'],'contentEncoding'=>'aes128gcm']);
                $report=$webpush->sendOneNotification($sub,pv_push_payload($j));
                $code=$report->getResponse()?$report->getResponse()->getStatusCode():null;
                $state=$report->isSuccess()?'accepted':($report->isSubscriptionExpired()?'expired':($code?'failed':'unknown'));
                if($state==='expired')pv_push_q($p,'UPDATE pv_push_devices SET active=0 WHERE id=? AND endpoint_hash=? AND user_id=?',[$j['device_id'],$j['endpoint_hash'],$j['user_id']]);
            }catch(Throwable $e){error_log('Web Push device delivery: '.pv_push_worker_error($e));}
            pv_push_q($p,'UPDATE pv_push_delivery SET state=?,http_status=? WHERE campaign_id=? AND device_id=?',[$state,$code,$j['campaign_id'],$j['device_id']]);
        }
    } finally {pv_push_q($p,"SELECT RELEASE_LOCK(?)",[$lock]);}
}catch(Throwable $e){error_log('Web Push worker ['.$phase.']: '.pv_push_worker_error($e));exit(1);}
