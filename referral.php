<?php
require_once __DIR__.'/referral_core.php';
require_once __DIR__.'/brewery_market.php';
function pv_ref_db(): PDO {
    static $p;
    if(!$p) $p=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    return $p;
}
function pv_ref_query(PDO $p,string $sql,array $args=[]): PDOStatement {
    $q=$p->prepare($sql);$q->execute($args);return $q;
}
function pv_ref_migrate(PDO $p): void {
    // The deploy workflow excludes SQL files. Keep runtime DDL identical to the migration.
    $ddl=[
"CREATE TABLE IF NOT EXISTS referral_members (user_id INT NOT NULL PRIMARY KEY,sponsor_id INT DEFAULT NULL,invite_code CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,joined_at DATETIME NOT NULL,UNIQUE KEY referral_code (invite_code),KEY referral_sponsor (sponsor_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS referral_configs (effective_month DATE NOT NULL PRIMARY KEY,config_json TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS referral_intervals (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,started_at DATETIME NOT NULL,ended_at DATETIME DEFAULT NULL,KEY referral_interval (started_at,ended_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS referral_transfers (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,month_start DATE NOT NULL,user_id INT NOT NULL,amount_cents BIGINT NOT NULL,external_reference VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,admin_id INT NOT NULL,recorded_at DATETIME NOT NULL,UNIQUE KEY referral_transfer_ref (external_reference),KEY referral_transfer_member (month_start,user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"INSERT IGNORE INTO settings(setting_key,setting_value) VALUES ('cabinet_referrals_enabled','0')"];
    foreach($ddl as $sql) $p->exec($sql);
}
function pv_ref_config_for(PDO $p,string $month): ?array {
    $json=pv_ref_query($p,'SELECT config_json FROM referral_configs WHERE effective_month<=? ORDER BY effective_month DESC LIMIT 1',[$month])->fetchColumn();
    return $json===false?null:pv_ref_config(json_decode($json,true,512,JSON_THROW_ON_ERROR));
}
function pv_ref_lock(PDO $p): bool {
    return pv_ref_query($p,"SELECT setting_value FROM settings WHERE setting_key='cabinet_referrals_enabled' FOR UPDATE")->fetchColumn()==='1';
}
function pv_ref_save(PDO $p,array $config,bool $enabled): string {
    $config=pv_ref_config($config);
    if(!$config['categories']) throw new InvalidArgumentException('Выберите категории разливного пива.');
    $now=pv_ref_now();$month=substr($now,0,7).'-01';
    $p->beginTransaction();
    try {
        $old=pv_ref_lock($p);
        if($config['categories']) {
            $marks=implode(',',array_fill(0,count($config['categories']),'?'));
            $n=pv_ref_query($p,"SELECT COUNT(*) FROM categories WHERE id IN ($marks)",$config['categories'])->fetchColumn();
            if((int)$n!==count($config['categories'])) throw new InvalidArgumentException('Категория не найдена.');
        }
        $current=pv_ref_config_for($p,$month);
        // Once a month has a tariff, don't rewrite it retroactively.
        $effective=$current===null?$month:pv_ref_next_month($month);
        if($enabled&&$current!==null&&!$current['categories']) throw new InvalidArgumentException('На текущий месяц не настроены категории.');
        if($current===null||$config!==$current) {
            pv_ref_query($p,'INSERT INTO referral_configs(effective_month,config_json) VALUES (?,?) ON DUPLICATE KEY UPDATE config_json=VALUES(config_json)',[$effective,json_encode($config,JSON_THROW_ON_ERROR)]);
        } elseif($current!==null) {
            pv_ref_query($p,'DELETE FROM referral_configs WHERE effective_month=?',[$effective]);
        }
        if($old!==$enabled) {
            if($enabled) pv_ref_query($p,'INSERT INTO referral_intervals(started_at) VALUES (?)',[$now]);
            else pv_ref_query($p,'UPDATE referral_intervals SET ended_at=? WHERE ended_at IS NULL',[$now]);
            pv_ref_query($p,"UPDATE settings SET setting_value=? WHERE setting_key='cabinet_referrals_enabled'",[$enabled?'1':'0']);
        }
        $p->commit();return $effective;
    } catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
function pv_ref_capture(mysqli $db,$code): bool {
    if(!is_string($code)||!preg_match('/\A[a-f0-9]{32}\z/D',$code)||!pv_site_feature_enabled($db,'cabinet_referrals_enabled'))return false;
    $rows=pv_brewery_rows($db,'SELECT m.user_id FROM referral_members m JOIN users u ON u.id=m.user_id WHERE m.invite_code=? AND u.role=\'user\'','s',$code);
    if(!$rows)return false;
    // Keep the first referral for 30 days. A logged-in account cannot be reparented.
    if(empty($_SESSION['pv_ref_invite'])||($_SESSION['pv_ref_invite']['expires']??0)<time()) $_SESSION['pv_ref_invite']=['code'=>$code,'expires'=>time()+30*86400];
    return true;
}
function pv_ref_register(mysqli $db,int $uid): bool {
    $invite=$_SESSION['pv_ref_invite']??null;
    if(!is_array($invite)||($invite['expires']??0)<time()||!is_string($invite['code']??null))return false;
    // Called within the same transaction as creation of the user. Recheck switch
    // under the same row lock as admin saves, including stale invitation sessions.
    $flags=pv_brewery_rows($db,"SELECT setting_value FROM settings WHERE setting_key='cabinet_referrals_enabled' FOR UPDATE");
    if(($flags[0]['setting_value']??'0')!=='1')return false;
    $rows=pv_brewery_rows($db,"SELECT m.user_id FROM referral_members m JOIN users u ON u.id=m.user_id WHERE m.invite_code=? AND m.user_id<? AND u.role='user'",'si',$invite['code'],$uid);
    if(!$rows)return false;
    pv_brewery_execute($db,'INSERT INTO referral_members(user_id,sponsor_id,invite_code,joined_at) VALUES (?,?,?,?)','iiss',$uid,(int)$rows[0]['user_id'],bin2hex(random_bytes(16)),pv_ref_now());
    return true;
}
function pv_ref_join(PDO $p,int $uid): void {
    $p->beginTransaction();
    try {
        if(!pv_ref_lock($p)) throw new RuntimeException('Программа отключена.');
        if(!pv_ref_query($p,"SELECT id FROM users WHERE id=? AND role='user'",[$uid])->fetchColumn())throw new RuntimeException('Участие недоступно.');
        pv_ref_query($p,'INSERT INTO referral_members(user_id,invite_code,joined_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE user_id=user_id',[$uid,bin2hex(random_bytes(16)),pv_ref_now()]);
        $p->commit();
    } catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
function pv_ref_report(PDO $p,PDO $exchange,string $month): array {
    $month=pv_ref_month($month);$end=pv_ref_next_month($month);
    $config=pv_ref_config_for($p,$month);
    if($config===null) return ['config'=>null,'members'=>[],'children'=>[],'excluded'=>0,'transfers'=>[]];
    $intervals=pv_ref_query($p,'SELECT started_at,ended_at FROM referral_intervals WHERE started_at<? AND (ended_at IS NULL OR ended_at>?) ORDER BY started_at',[$end,$month])->fetchAll(PDO::FETCH_ASSOC);
    $members=[];
    foreach(pv_ref_query($p,'SELECT m.*,u.id AS existing_id FROM referral_members m LEFT JOIN users u ON u.id=m.user_id AND u.role=\'user\' WHERE m.joined_at<? ORDER BY m.user_id',[$end]) as $m) {
        $m['has_card']=false;$members[(int)$m['user_id']]=$m;
    }
    $draft=[];
    if($config['categories']) {
        $marks=implode(',',array_fill(0,count($config['categories']),'?'));
        foreach(pv_ref_query($p,"SELECT MIN(sku) AS sku,MIN(category_id IN ($marks)) AS is_draft FROM products WHERE sku IS NOT NULL AND sku<>'' GROUP BY BINARY sku",$config['categories']) as $row) {
            if((int)$row['is_draft']===1)$draft[trim($row['sku'])]=true;
        }
    }
    $personal=[];$excluded=0;
    if($members&&$intervals) {
        $q=$exchange->query('SELECT user_id FROM loyalty_cards_1c WHERE is_active=1 AND user_id IS NOT NULL AND owner_guid IS NOT NULL');
        foreach($q as $r) if(isset($members[(int)$r['user_id']])&&$members[(int)$r['user_id']]['existing_id']!==null) $members[(int)$r['user_id']]['has_card']=true;
        $q=pv_ref_query($exchange,"SELECT c.user_id,r.receipt_date,r.total_amount,r.bonus_spent,r.tobacco_amount,r.is_return,r.lottery_items_json
          FROM loyalty_receipts r JOIN loyalty_cards_1c c ON c.card_guid COLLATE utf8mb4_bin=r.card_guid COLLATE utf8mb4_bin AND c.owner_guid COLLATE utf8mb4_bin=r.owner_guid COLLATE utf8mb4_bin
          WHERE c.user_id IS NOT NULL AND r.is_cancelled=0 AND r.receipt_date>=? AND r.receipt_date<? AND c.linked_at IS NOT NULL AND r.receipt_date>=DATE_ADD(c.linked_at, INTERVAL 3 HOUR)",[$month.' 00:00:00',$end.' 00:00:00']);
        foreach($q as $r) {
            $uid=(int)$r['user_id'];$date=$r['receipt_date'];
            if(!isset($members[$uid])||$members[$uid]['joined_at']>$date)continue;
            $included=false;
            foreach($intervals as $interval) if($date>=$interval['started_at']&&($interval['ended_at']===null||$date<$interval['ended_at'])){$included=true;break;}
            if(!$included)continue;
            $amount=pv_ref_receipt_amount($r,$draft);
            if($amount===null){$excluded++;continue;}
            $personal[$uid]=($personal[$uid]??0)+$amount;
        }
    }
    $report=pv_ref_calculate($members,$personal,$config);
    $report['config']=$config;$report['excluded']=$excluded;$report['transfers']=[];
    foreach(pv_ref_query($p,'SELECT user_id,SUM(amount_cents) AS amount FROM referral_transfers WHERE month_start=? GROUP BY user_id',[$month]) as $r) $report['transfers'][(int)$r['user_id']]=(int)$r['amount'];
    return $report;
}
function pv_ref_transfer(PDO $p,PDO $exchange,string $month,int $uid,int $expected,string $reference,int $admin): void {
    if($month>=substr(pv_ref_now(),0,7).'-01'||$uid<=0||$admin<=0||$expected===0||!preg_match('/\A[^\p{C}]{1,100}\z/u',$reference)) throw new InvalidArgumentException('Некорректное подтверждение.');
    $p->beginTransaction();
    try {
        pv_ref_lock($p); // Serialize adjustment records and config changes.
        $existing=pv_ref_query($p,'SELECT month_start,user_id,amount_cents FROM referral_transfers WHERE external_reference=?',[$reference])->fetch(PDO::FETCH_ASSOC);
        if($existing) {
            if($existing['month_start']!==$month||(int)$existing['user_id']!==$uid||(int)$existing['amount_cents']!==$expected)throw new InvalidArgumentException('Номер операции уже использован.');
            $p->commit();return;
        }
        $r=pv_ref_report($p,$exchange,$month);
        if($r['excluded'])throw new InvalidArgumentException('Есть чеки без достаточных данных. Сначала уточните выгрузку.');
        $d=$r['members'][$uid]??null;
        $delta=($d['bonus']??0)-($r['transfers'][$uid]??0);
        if(!$d||$delta!==$expected)throw new InvalidArgumentException('Расчёт изменился. Обновите страницу и сверьте сумму в 1С.');
        pv_ref_query($p,'INSERT INTO referral_transfers(month_start,user_id,amount_cents,external_reference,admin_id,recorded_at) VALUES (?,?,?,?,?,?)',[$month,$uid,$delta,$reference,$admin,pv_ref_now()]);
        $p->commit();
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
function pv_ref_money(int $cents): string {return number_format($cents/100,2,',',' ');}
function pv_ref_e($s): string {return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
