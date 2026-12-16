<?php
require_once __DIR__.'/loyalty_rewards.php';
/** Reconcile one user's automatic progress; manual entries are untouched. */
function loyalty_progress_sync(PDO $site, PDO $exchange, int $uid, int $claimCategory=0): array {
    if ($uid <= 0) return [];
    $site->beginTransaction();
    try {
        $q=$site->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
        $q->execute([$uid]);
        if (!$q->fetchColumn()) { $site->rollBack(); return []; }
        $settings=$site->query("SELECT setting_key,setting_value FROM settings WHERE setting_key IN ('purchase_progress_enabled','purchase_progress_start','purchase_rewards_enabled','purchase_rewards_days')")->fetchAll(PDO::FETCH_KEY_PAIR);
        $start=$settings['purchase_progress_start']??'';
        if (($settings['purchase_progress_enabled']??'0')!=='1' || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$start)) { $site->rollBack(); return []; }
        $card=$exchange->prepare('SELECT 1 FROM loyalty_cards_1c WHERE user_id=? AND is_active=1 LIMIT 1');
        $card->execute([$uid]); $hasCard=(bool)$card->fetchColumn();
        $q=$exchange->prepare('SELECT r.receipt_guid,r.is_return,r.lottery_items_json FROM loyalty_receipts r JOIN loyalty_cards_1c c ON c.card_guid COLLATE utf8mb4_unicode_ci=r.card_guid COLLATE utf8mb4_unicode_ci AND (c.owner_guid COLLATE utf8mb4_unicode_ci <=> r.owner_guid COLLATE utf8mb4_unicode_ci) WHERE c.user_id=? AND c.is_active=1 AND r.receipt_date>=? AND r.is_cancelled=0 AND r.lottery_items_json IS NOT NULL');
        $q->execute([$uid,$start]);
        $mapQ=$site->prepare("SELECT p.sku,p.category_id FROM products p WHERE EXISTS (SELECT 1 FROM loyalty_levels l WHERE l.category_id=p.category_id AND l.is_active=1) OR EXISTS (SELECT 1 FROM loyalty_reward_claims c WHERE c.user_id=? AND c.category_id=p.category_id AND c.status='issued')");
        $mapQ->execute([$uid]); $map=$mapQ->fetchAll(PDO::FETCH_KEY_PAIR);
        $rows=[];
        while ($r=$q->fetch(PDO::FETCH_ASSOC)) {
            $items=json_decode($r['lottery_items_json'],true,512,JSON_THROW_ON_ERROR);
            if (!is_array($items)) throw new RuntimeException('Invalid receipt items');
            $totals=[];
            foreach ($items as $item) {
                $code=(string)($item['code']??''); $qty=$item['quantity']??null;
                if (!isset($map[$code]) || !is_numeric($qty) || !is_finite((float)$qty) || $qty<=0) continue;
                $cid=(int)$map[$code]; $totals[$cid]=($totals[$cid]??0)+(float)$qty;
            }
            foreach ($totals as $cid=>$qty) $rows[]=[$uid,$cid,$r['is_return']?-$qty:$qty,$r['receipt_guid']];
        }
        $d=$site->prepare("DELETE FROM loyalty_purchases WHERE user_id=? AND source='receipt_auto'"); $d->execute([$uid]);
        $i=$site->prepare("INSERT INTO loyalty_purchases (user_id,category_id,quantity,source,reference) VALUES (?,?,?,'receipt_auto',?)");
        foreach ($rows as $row) $i->execute($row);
        $issued=loyalty_rewards_sync($site,$uid,$settings,$hasCard,$claimCategory);
        $site->commit(); return $issued;
    } catch (Throwable $e) { if ($site->inTransaction()) $site->rollBack(); throw $e; }
}
