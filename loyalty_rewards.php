<?php
/** Called under the same user-row lock and transaction as automatic progress. */
function loyalty_rewards_sync(PDO $site, int $uid, array $settings, bool $hasCard, int $claimCategory=0): array {
    $enabled=($settings['purchase_rewards_enabled']??'0')==='1';
    $today=new DateTimeImmutable('today',new DateTimeZone('Europe/Simferopol'));
    $promo=lottery_promo_table();
    $q=$site->prepare('SELECT category_id,COALESCE(SUM(quantity),0) AS total FROM loyalty_purchases WHERE user_id=? GROUP BY category_id');
    $q->execute([$uid]); $totals=$q->fetchAll(PDO::FETCH_KEY_PAIR);
    $q=$site->prepare("SELECT * FROM loyalty_reward_claims WHERE user_id=? AND status='issued' ORDER BY id FOR UPDATE");
    $q->execute([$uid]); $claims=$q->fetchAll(PDO::FETCH_ASSOC);
    $resolve=$site->prepare("UPDATE loyalty_reward_claims SET status=?,resolved_at=NOW() WHERE id=? AND status='issued'");
    foreach ($claims as $claim) {
        $p=lottery_one($site,"SELECT status,user_id,valid_until,reservation_id FROM $promo WHERE code=? FOR UPDATE",[$claim['promo_code']]);
        // Never free a code that no longer belongs to this claim or that may be fiscalized.
        if (!$p || (int)$p['user_id']!==$uid) {
            error_log('Reward claim ownership mismatch');
            continue;
        }
        if ($p['status']==='used') { $resolve->execute(['used',$claim['id']]); continue; }
        if ($p['status']==='reserved' || $p['reservation_id']!==null) continue;
        if ($p['valid_until']!==null && $p['valid_until']<$today->format('Y-m-d')) {
            $resolve->execute(['expired',$claim['id']]); continue;
        }
        if ($hasCard && round((float)($totals[$claim['category_id']]??0),3)<(float)$claim['threshold']) {
            if ($p['status']!=='active') continue;
            $u=$site->prepare("UPDATE $promo SET user_id=NULL,valid_from=NULL,valid_until=NULL,queue_at=NOW(6) WHERE code=? AND user_id=? AND status='active' AND reservation_id IS NULL");
            $u->execute([$claim['promo_code'],$uid]);
            if ($u->rowCount()!==1) throw new RuntimeException('Reward release conflict');
            $resolve->execute(['revoked',$claim['id']]);
        }
    }
    if (!$enabled || !$hasCard || $claimCategory<=0) return [];
    $issued=[];
    $days=max(1,min(365,(int)($settings['purchase_rewards_days']??30)));
    $from=$today->modify('+1 day');
    $until=$from->modify('+'.($days-1).' days');
    $q=$site->prepare("SELECT l.id,l.category_id,l.threshold,l.gift_template_guid FROM loyalty_levels l
        WHERE l.category_id=? AND l.is_active=1 AND l.gift_template_guid IS NOT NULL AND NOT EXISTS (
          SELECT 1 FROM loyalty_reward_claims c WHERE c.user_id=? AND c.level_id=l.id AND c.status IN ('issued','used','expired'))
        ORDER BY l.gift_template_guid,l.category_id,l.threshold,l.sort_order,l.id");
    $q->execute([$claimCategory,$uid]); $levels=$q->fetchAll(PDO::FETCH_ASSOC);
    // Verify revocation privilege before issuing any new rewards.
    $site->exec("UPDATE $promo SET queue_at=queue_at WHERE 1=0");
    foreach ($levels as $level) {
        if (round((float)($totals[$level['category_id']]??0),3)<(float)$level['threshold']) continue;
        $t=lottery_template($site,$level['gift_template_guid'],true);
        if (!$t || !(int)$t['is_active'] || (int)$t['active_version']<1) continue;
        $p=lottery_one($site,"SELECT pc.code FROM $promo pc WHERE ".lottery_pool_where()."
            AND pc.promo_type IN ('gift','gift_group') ORDER BY pc.queue_at,pc.id LIMIT 1 FOR UPDATE",
            [$level['gift_template_guid'],(int)$t['active_version']]);
        if (!$p) continue; // No stock: retry on the next receipt or cabinet visit.
        $u=$site->prepare("UPDATE $promo SET user_id=?,valid_from=?,valid_until=? WHERE code=? AND status='active' AND user_id IS NULL AND reservation_id IS NULL AND valid_from IS NULL AND valid_until IS NULL");
        $u->execute([$uid,$from->format('Y-m-d'),$until->format('Y-m-d'),$p['code']]);
        if ($u->rowCount()!==1) throw new RuntimeException('Reward allocation conflict');
        $i=$site->prepare("INSERT INTO loyalty_reward_claims(user_id,level_id,category_id,threshold,promo_code) VALUES (?,?,?,?,?)");
        $i->execute([$uid,$level['id'],$level['category_id'],$level['threshold'],$p['code']]);
        $issued[]=$p['code'];
    }
    return $issued;
}

/** Real gift terms come from the assigned code, not the current level settings. */
function loyalty_rewards_promos(PDO $site,int $uid): array {
    $q=$site->prepare("SELECT c.status AS claim_status,p.code,p.status,p.valid_from,p.valid_until,p.used_at,COALESCE(p.reserved_gift_quantity,p.gift_quantity) AS gift_quantity,p.promo_type,
       t.name AS template_name,pr.id AS product_id,pr.name AS product_name,cat.name AS product_category
       FROM loyalty_reward_claims c JOIN ".lottery_promo_table()." p ON p.code=c.promo_code AND p.user_id=c.user_id
       LEFT JOIN ".lottery_template_table()." t ON t.template_guid=p.template_guid
       LEFT JOIN products pr ON pr.id=(SELECT MIN(p2.id) FROM products p2 WHERE p.promo_type='gift' AND p2.sku=p.product_sku)
       LEFT JOIN categories cat ON cat.id=pr.category_id
       WHERE c.user_id=? AND c.status IN ('issued','used','expired')
       AND NOT (c.status='issued' AND p.status='reserved' AND COALESCE((SELECT SUM(lp.quantity) FROM loyalty_purchases lp WHERE lp.user_id=c.user_id AND lp.category_id=c.category_id),0)<c.threshold)
       ORDER BY c.id DESC");
    $q->execute([$uid]); $rows=[];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $p['title']=$p['product_name']?:($p['template_name']?:'Подарок за накопления');
        $p['description']='Подарок за накопления';
        $p['reward_type']='gift';
        $p['reward_value']='Количество: '.rtrim(rtrim(number_format((float)$p['gift_quantity'],3,'.',''),'0'),'.');
        $p['starts_at']=$p['valid_from']?$p['valid_from'].' 00:00:00':null;
        $p['expires_at']=$p['valid_until']?$p['valid_until'].' 23:59:59':null;
        $p['status']=$p['claim_status']==='used'||$p['status']==='used'?'redeemed':($p['claim_status']==='expired'?'expired':$p['status']);
        if (!$p['starts_at'] || !$p['expires_at']) $p['status']='lottery_unavailable';
        $p['is_progress_reward']=true;
        $rows[]=$p;
    }
    return $rows;
}

/** Also show the actual product on older personal/welcome/lottery gift cards. */
function loyalty_gift_products(PDO $site,array $rows,int $uid): array {
    $q=$site->prepare("SELECT pr.id,pr.name,cat.name AS category_name FROM ".lottery_promo_table()." pc
       JOIN products pr ON pr.sku=pc.product_sku LEFT JOIN categories cat ON cat.id=pr.category_id
       WHERE pc.code=? AND pc.user_id=? AND pc.promo_type='gift' ORDER BY pr.id LIMIT 1");
    foreach ($rows as &$row) {
        if (!empty($row['product_id'])) continue;
        $q->execute([$row['code'],$uid]);$product=$q->fetch(PDO::FETCH_ASSOC);
        if ($product) {
            $row['product_id']=$product['id'];
            $row['product_name']=$product['name'];
            $row['product_category']=$product['category_name'];
        }
    }
    unset($row);
    return $rows;
}

function loyalty_rewards_ready(PDO $site,int $uid): array {
    $q=$site->prepare("SELECT DISTINCT l.category_id FROM loyalty_levels l JOIN categories c ON c.id=l.category_id WHERE COALESCE(c.is_visible,1)=1 AND l.is_active=1 AND l.gift_template_guid IS NOT NULL AND l.threshold<=ROUND(COALESCE((SELECT SUM(quantity) FROM loyalty_purchases WHERE user_id=? AND category_id=l.category_id),0),3) AND NOT EXISTS (SELECT 1 FROM loyalty_reward_claims r WHERE r.user_id=? AND r.level_id=l.id AND r.status IN ('issued','used','expired'))");
    $q->execute([$uid,$uid]); return array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
}
