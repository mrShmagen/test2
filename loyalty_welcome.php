<?php
// The site settings live in the site database; the allocation ledger and
// template stock live in the 1C database. Existing issued codes are immutable.
function loyalty_welcome_guid_valid(string $guid): bool {
    return (bool)preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/', $guid);
}
function loyalty_welcome_config(?string $legacyName=null,?int $legacyDays=null): array {
    $raw=get_setting('welcome_promo_config_v2',null);
    if ($raw===null) return [
        'e'=>true,'g'=>'','d'=>$legacyDays??(int)get_setting('welcome_promo_valid_days',7),
        't'=>'2 л пива по специальной цене',
        'legacy_name'=>$legacyName??(string)get_setting('welcome_promo_template_name','2л по спец. цене при регистрации')
    ];
    $c=json_decode((string)$raw,true,512,JSON_THROW_ON_ERROR);
    if (!is_array($c)||!isset($c['e'],$c['g'],$c['d'],$c['t'])||!is_bool($c['e'])||!is_string($c['g'])
        ||($c['g']!==''&&!loyalty_welcome_guid_valid($c['g']))||($c['e']&&$c['g']==='')
        ||!is_int($c['d'])||$c['d']<1||$c['d']>365||!is_string($c['t'])
        ||!preg_match('/\A[^\p{C}]{1,150}\z/u',$c['t'])) throw new RuntimeException('Invalid welcome settings');
    return $c;
}
// Shared predicate: the admin stock counter must match the allocator exactly.
function loyalty_welcome_stock_predicate(): string {
    return "p.status='active' AND p.site_managed=1 AND p.user_id IS NULL AND p.reservation_id IS NULL
           AND p.valid_from IS NULL AND p.valid_until IS NULL AND p.promo_type IN ('gift','gift_group','discount','welcome_discount')
           AND CHAR_LENGTH(p.code)=10 AND OCTET_LENGTH(p.code)=10 AND p.code REGEXP '^[A-Z0-9]{10}$'
           AND NOT EXISTS (SELECT 1 FROM loyalty_welcome_promos w WHERE w.code=BINARY p.code)";
}
function loyalty_welcome_allocate(int $uid,string $templateName,int $days): string {
    $config=loyalty_welcome_config($templateName,$days);
    if (!$config['e']) return 'ineligible';
    $days=$config['d'];
    if ($uid<=0 || $days<1 || $days>365) return 'unavailable';
    $p=loyalty1c_db();
    $p->beginTransaction();
    try {
        $q=$p->prepare('SELECT id,is_active FROM loyalty_cards_1c WHERE user_id=? FOR UPDATE');
        $q->execute([$uid]);$card=$q->fetch(PDO::FETCH_ASSOC);
        if (!$card||(int)$card['is_active']!==1) {$p->commit();return 'ineligible';}
        $id=(int)$card['id'];
        $q=$p->prepare("SELECT r.card_id FROM loyalty_card_reserve r WHERE r.card_id=? AND r.state='issued' AND EXISTS (SELECT 1 FROM loyalty_link_log l WHERE l.card_id=r.card_id AND l.user_id=? AND l.event_type='new_card_linked') FOR UPDATE");
        $q->execute([$id,$uid]);
        if ($q->fetchColumn()===false) {$p->commit();return 'ineligible';}
        $q=$p->prepare('SELECT user_id,card_id FROM loyalty_welcome_promos WHERE user_id=? OR card_id=? FOR UPDATE');
        $q->execute([$uid,$id]);
        $previous=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($previous) {
            $p->commit();
            foreach ($previous as $entry) {
                if ((int)$entry['user_id']===$uid) return 'already';
            }
            // Do not issue another gift for a previously used reserve card.
            return 'card_conflict';
        }
        // Legacy name lookup is retained only until the first admin save.
        // A missing or inactive configured GUID never falls back to another template.
        if (isset($config['legacy_name'])) {
            $q=$p->prepare('SELECT template_guid,active_version,is_active FROM promo_templates WHERE BINARY name=BINARY ? LIMIT 2 LOCK IN SHARE MODE');
            $q->execute([$config['legacy_name']]);
        } else {
            $q=$p->prepare('SELECT template_guid,active_version,is_active FROM promo_templates WHERE template_guid=? LOCK IN SHARE MODE');
            $q->execute([$config['g']]);
        }
        $templates=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($templates)!==1 || (int)$templates[0]['active_version']<1 || (int)$templates[0]['is_active']!==1) {$p->commit();return 'unavailable';}
        $t=$templates[0];
        $q=$p->prepare("SELECT p.code FROM promo_codes p WHERE p.template_guid=? AND p.template_version=? AND ".loyalty_welcome_stock_predicate()." ORDER BY p.queue_at ASC, p.id ASC LIMIT 1 FOR UPDATE");
        $q->execute([$t['template_guid'],(int)$t['active_version']]);$code=$q->fetchColumn();
        if (!is_string($code)||!preg_match('/\A[A-Z0-9]{10}\z/',$code)) {$p->commit();return 'unavailable';}
        $now=new DateTimeImmutable('now',new DateTimeZone('Europe/Simferopol'));
        $from=$now->format('Y-m-d');$until=$now->modify('+'.($days-1).' days')->format('Y-m-d');
        $q=$p->prepare("UPDATE promo_codes SET user_id=?,valid_from=?,valid_until=? WHERE code=?
           AND template_guid=? AND template_version=? AND status='active' AND site_managed=1
           AND user_id IS NULL AND reservation_id IS NULL AND valid_from IS NULL AND valid_until IS NULL");
        $q->execute([$uid,$from,$until,$code,$t['template_guid'],(int)$t['active_version']]);
        if ($q->rowCount()!==1) throw new RuntimeException('welcome stock conflict');
        $q=$p->prepare('INSERT INTO loyalty_welcome_promos(user_id,card_id,code,title) VALUES (?,?,?,?)');
        $q->execute([$uid,$id,$code,$config['t']]);
        $p->commit();return 'issued';
    } catch(Throwable $e) {
        if ($p->inTransaction()) $p->rollBack();
        throw $e;
    }
}
function loyalty_welcome_promos(int $uid): array {
    $q=loyalty1c_db()->prepare("SELECT w.code,w.title,w.issued_at,p.status,p.valid_from,p.valid_until,p.used_at
       FROM loyalty_welcome_promos w LEFT JOIN promo_codes p ON BINARY p.code=BINARY w.code AND p.user_id=w.user_id
       WHERE w.user_id=?");
    $q->execute([$uid]);$rows=[];
    while ($r=$q->fetch(PDO::FETCH_ASSOC)) {
        $status=$r['status'];
        $available=in_array($status,['active','reserved'],true)&&$r['valid_from']&&$r['valid_until'];
        $rows[]=[
            'code'=>$r['code'],'title'=>$r['title'],'description'=>'Приветственный промокод за получение новой карты.',
            'reward_type'=>'Промокод','reward_value'=>'',
            'starts_at'=>$r['valid_from']?$r['valid_from'].' 00:00:00':null,
            'expires_at'=>$r['valid_until']?$r['valid_until'].' 23:59:59':null,
            'used_at'=>$r['used_at'],
            'status'=>$status==='used'?'redeemed':($status==='disabled'?'disabled':($available?($status==='reserved'?'reserved':'active'):'lottery_unavailable'))
        ];
    }
    return $rows;
}
