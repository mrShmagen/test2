<?php
// Shared worker SQL; the same queries are exercised on MySQL 5.7 in CI.
function pv_push_worker_jobs_sql(): string {
    return "SELECT d.*,c.title,c.body,c.preview
        FROM pv_push_delivery d JOIN pv_push_campaigns c ON c.id=d.campaign_id
        WHERE d.state='pending' ORDER BY d.campaign_id,d.device_id LIMIT 100";
}
function pv_push_worker_current_sql(): string {
    return "SELECT s.*,c.state campaign_state,(s.credential_hash=SHA2(u.password_hash,256)) credential_ok
        FROM pv_push_devices s JOIN users u ON u.id=s.user_id JOIN pv_push_campaigns c ON c.id=? WHERE s.id=?";
}
function pv_push_worker_error(Throwable $e,bool $debug=false): string {
    $out=get_class($e).' at '.basename($e->getFile()).':'.$e->getLine();
    if($e instanceof PDOException) {
        $info=$e->errorInfo??[];
        $out.=' SQLSTATE='.($info[0]??$e->getCode()).' MySQL='.($info[1]??'unknown');
        if($debug) {
            // Fixed SQL probes only; never output bound values, DSNs, stack arguments or keys.
            $message=(string)($info[2]??$e->getMessage());
            foreach(['DB_PASS','LOYALTY_DB_PASS','DB_USER','LOYALTY_DB_USER','DB_HOST','LOYALTY_DB_HOST','DB_NAME','LOYALTY_DB_NAME'] as $name) {
                if(defined($name)&&(string)constant($name)!=='') $message=str_replace((string)constant($name),'[redacted]',$message);
            }
            $message=preg_replace('/[[:cntrl:]]/',' ',$message);
            $out.=' '.substr($message,0,500);
        }
    }
    return $out;
}
// Diagnostics: EXPLAIN checks SQL syntax, columns and query privileges without
// executing the statement. In particular no UPDATE/INSERT or delivery happens.
function pv_push_debug_step(string $label,callable $probe): bool {
    try {$probe();echo "[OK] $label\n";return true;}
    catch(Throwable $e){echo "[FAIL] $label: ".pv_push_worker_error($e,true)."\n";return false;}
}
function pv_push_debug_sql(PDO $p,array $checks): bool {
    $ok=true;
    foreach($checks as $label=>$query) {
        $args=$query[1]??[];
        if(!pv_push_debug_step($label,static function()use($p,$query,$args){
            $q=pv_push_q($p,'EXPLAIN '.$query[0],$args);
            $q->closeCursor();
        }))$ok=false;
    }
    return $ok;
}
function pv_push_debug_site(PDO $p): bool {
    return pv_push_debug_sql($p,[
        'site.config'=>['SELECT id,enabled,receipt_enabled,bonus_enabled,receipt_cursor,gold_enabled,worker_at FROM pv_push_config WHERE id=1'],
        'site.config.install-row'=>['INSERT IGNORE INTO pv_push_config(id) VALUES (1)'],
        'site.heartbeat'=>['UPDATE pv_push_config SET worker_at=UTC_TIMESTAMP() WHERE id=1'],
        'site.receipt-cursor'=>['UPDATE pv_push_config SET receipt_cursor=? WHERE id=1',[0]],
        'site.recover-delivery'=>["UPDATE pv_push_delivery SET state='unknown' WHERE state='sending'"],
        'site.due-campaigns'=>["SELECT * FROM pv_push_campaigns WHERE state='pending' AND scheduled_at<=UTC_TIMESTAMP() ORDER BY id LIMIT 10"],
        'site.pending-deliveries'=>[pv_push_worker_jobs_sql()],
        'site.device-ownership'=>[pv_push_worker_current_sql(),[0,0]],
        'site.expand-inbox'=>["INSERT IGNORE INTO pv_push_inbox(campaign_id,user_id) SELECT ?,id FROM users WHERE role='user'",[0]],
        'site.expand-delivery'=>["INSERT IGNORE INTO pv_push_delivery(campaign_id,device_id,user_id,endpoint_hash)
            SELECT i.campaign_id,s.id,s.user_id,s.endpoint_hash FROM pv_push_inbox i JOIN pv_push_devices s ON s.user_id=i.user_id
            JOIN users u ON u.id=s.user_id WHERE i.campaign_id=? AND s.active=1 AND s.credential_hash=SHA2(u.password_hash,256)",[0]],
        'site.campaign-ready'=>["UPDATE pv_push_campaigns SET state='ready' WHERE id=?",[0]],
        'site.record-delivery'=>['UPDATE pv_push_delivery SET state=?,http_status=? WHERE campaign_id=? AND device_id=?',['unknown',null,0,0]],
        'site.mark-attempt'=>["UPDATE pv_push_delivery SET state='sending',attempted_at=UTC_TIMESTAMP() WHERE campaign_id=? AND device_id=?",[0,0]],
        'site.skip-delivery'=>["UPDATE pv_push_delivery SET state='skipped' WHERE campaign_id=? AND device_id=?",[0,0]],
        'site.expire-device'=>['UPDATE pv_push_devices SET active=0 WHERE id=? AND endpoint_hash=? AND user_id=?',[0,str_repeat('0',64),0]],
        'site.event-insert'=>["INSERT IGNORE INTO pv_push_campaigns(title,body,target,target_value,link,scheduled_at,event_key,created_at)
            VALUES (?,?,'one',?,?,UTC_TIMESTAMP(),?,UTC_TIMESTAMP())",['probe','probe','0','',str_repeat('0',64)]],
    ]);
}
function pv_push_debug_exchange(PDO $p): bool {
    $join=" FROM loyalty_receipts r JOIN loyalty_cards_1c c ON c.card_guid COLLATE utf8mb4_bin=r.card_guid COLLATE utf8mb4_bin
       AND c.owner_guid COLLATE utf8mb4_bin=r.owner_guid COLLATE utf8mb4_bin
       WHERE c.user_id IS NOT NULL AND c.is_active=1 AND c.linked_at IS NOT NULL
       AND r.receipt_date>=DATE_ADD(c.linked_at,INTERVAL 3 HOUR) AND r.is_cancelled=0 AND r.is_return=0";
    return pv_push_debug_sql($p,[
        'exchange.receipt-events'=>["SELECT r.id,r.is_cancelled,r.is_return,r.bonus_accrued,c.user_id
           FROM loyalty_receipts r LEFT JOIN loyalty_cards_1c c ON c.card_guid COLLATE utf8mb4_bin=r.card_guid COLLATE utf8mb4_bin
           AND c.owner_guid COLLATE utf8mb4_bin=r.owner_guid COLLATE utf8mb4_bin AND c.is_active=1
           AND c.linked_at IS NOT NULL AND r.receipt_date>=DATE_ADD(c.linked_at,INTERVAL 3 HOUR)
           WHERE r.id>? ORDER BY r.id LIMIT 500",[0]],
        'exchange.shop-audience'=>["SELECT DISTINCT c.user_id".$join." AND r.store_name=? AND r.receipt_date>=DATE_SUB(DATE_ADD(UTC_TIMESTAMP(),INTERVAL 3 HOUR),INTERVAL 30 DAY)",['']],
        'exchange.activity-audience'=>["SELECT c.user_id".$join." GROUP BY c.user_id HAVING MAX(r.receipt_date)>=DATE_SUB(DATE_ADD(UTC_TIMESTAMP(),INTERVAL 3 HOUR),INTERVAL 30 DAY)"],
    ]);
}
