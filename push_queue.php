<?php
require_once __DIR__.'/push.php';
function pv_push_audience(PDO $exchange,string $type,string $value): array {
    $join=" FROM loyalty_receipts r JOIN loyalty_cards_1c c ON c.card_guid COLLATE utf8mb4_bin=r.card_guid COLLATE utf8mb4_bin
       AND c.owner_guid COLLATE utf8mb4_bin=r.owner_guid COLLATE utf8mb4_bin
       WHERE c.user_id IS NOT NULL AND c.is_active=1 AND c.linked_at IS NOT NULL
       AND r.receipt_date>=DATE_ADD(c.linked_at,INTERVAL 3 HOUR) AND r.is_cancelled=0 AND r.is_return=0";
    if($type==='shop')return pv_push_q($exchange,"SELECT DISTINCT c.user_id".$join." AND r.store_name=? AND r.receipt_date>=DATE_SUB(DATE_ADD(UTC_TIMESTAMP(),INTERVAL 3 HOUR),INTERVAL 30 DAY)",[$value])->fetchAll(PDO::FETCH_COLUMN);
    if(!in_array($type,['active','inactive'],true)||!ctype_digit($value)||(int)$value<1||(int)$value>365)throw new InvalidArgumentException('Invalid audience');
    $days=(int)$value;
    return $exchange->query("SELECT c.user_id".$join." GROUP BY c.user_id HAVING MAX(r.receipt_date) ".($type==='active'?'>=':'<')." DATE_SUB(DATE_ADD(UTC_TIMESTAMP(),INTERVAL 3 HOUR),INTERVAL $days DAY)")->fetchAll(PDO::FETCH_COLUMN);
}
function pv_push_expand(PDO $p,array $c,?PDO $exchange=null): void {
    $type=$c['target'];$value=$c['target_value'];$cid=(int)$c['id'];
    $ids=null;
    if($type==='one')$ids=[(int)$value];
    elseif($type!=='all') {
        if(!$exchange)throw new RuntimeException('Exchange unavailable');
        $ids=pv_push_audience($exchange,$type,$value);
    }
    $p->beginTransaction();
    try {
        $state=pv_push_q($p,'SELECT state FROM pv_push_campaigns WHERE id=? FOR UPDATE',[$cid])->fetchColumn();
        if($state!=='pending'||!pv_push_enabled($p)){$p->rollBack();return;}
        if($ids===null)pv_push_q($p,"INSERT IGNORE INTO pv_push_inbox(campaign_id,user_id) SELECT ?,id FROM users WHERE role='user'",[$cid]);
        else foreach(array_chunk(array_unique(array_map('intval',$ids)),500) as $batch) {
            pv_push_q($p,"INSERT IGNORE INTO pv_push_inbox(campaign_id,user_id) SELECT ?,id FROM users WHERE id IN (".implode(',',array_fill(0,count($batch),'?')).")",array_merge([$cid],$batch));
        }
        pv_push_q($p,"INSERT IGNORE INTO pv_push_delivery(campaign_id,device_id,user_id,endpoint_hash)
            SELECT i.campaign_id,s.id,s.user_id,s.endpoint_hash FROM pv_push_inbox i JOIN pv_push_devices s ON s.user_id=i.user_id
            JOIN users u ON u.id=s.user_id WHERE i.campaign_id=? AND s.active=1 AND s.credential_hash=SHA2(u.password_hash,256)",[$cid]);
        pv_push_q($p,"UPDATE pv_push_campaigns SET state='ready' WHERE id=?",[$cid]);
        $p->commit();
    }catch(Throwable $e){$p->rollBack();throw $e;}
}
function pv_push_receipt_events(PDO $p,PDO $exchange): void {
    $conf=pv_push_config($p);
    if(empty($conf['enabled'])||(empty($conf['receipt_enabled'])&&empty($conf['bonus_enabled'])))return;
    $rows=pv_push_q($exchange,"SELECT r.id,r.is_cancelled,r.is_return,r.bonus_accrued,c.user_id
       FROM loyalty_receipts r LEFT JOIN loyalty_cards_1c c ON c.card_guid COLLATE utf8mb4_bin=r.card_guid COLLATE utf8mb4_bin
       AND c.owner_guid COLLATE utf8mb4_bin=r.owner_guid COLLATE utf8mb4_bin AND c.is_active=1
       AND c.linked_at IS NOT NULL AND r.receipt_date>=DATE_ADD(c.linked_at,INTERVAL 3 HOUR)
       WHERE r.id>? ORDER BY r.id LIMIT 500",[(string)$conf['receipt_cursor']])->fetchAll(PDO::FETCH_ASSOC);
    $p->beginTransaction();
    try {
        $locked=$p->query('SELECT * FROM pv_push_config WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
        if($locked['receipt_cursor']!==$conf['receipt_cursor']||!$locked['enabled']){$p->rollBack();return;}
        foreach($rows as $r) {
            if($r['user_id']&&!$r['is_cancelled']&&!$r['is_return']) {
                $uid=(int)$r['user_id'];
                pv_push_event($p,$uid,'receipt',(string)$r['id'],'Новая покупка','В истории покупок появился новый чек.','cabinet.php?tab=receipts');
                if((float)$r['bonus_accrued']>0)pv_push_event($p,$uid,'bonus',(string)$r['id'],'Начислены бонусы','За покупку начислены бонусы. Проверьте баланс карты.','cabinet.php?tab=loyalty');
            }
            pv_push_q($p,'UPDATE pv_push_config SET receipt_cursor=? WHERE id=1',[(string)$r['id']]);
        }
        $p->commit();
    }catch(Throwable $e){$p->rollBack();throw $e;}
}
