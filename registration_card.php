<?php
// A single MySQL transaction owns both the new user and the card. The site
// connection must have narrowly scoped access to the configured loyalty schema.
function pv_reg_stmt(mysqli $db,string $sql,array $args=[]): mysqli_stmt {
    $stmt=$db->prepare($sql);
    if (!$stmt || !$stmt->execute($args)) {
        $errno=$stmt ? $stmt->errno : $db->errno;
        if ($stmt) $stmt->close();
        throw new RuntimeException('Registration query failed',$errno);
    }
    return $stmt;
}
function pv_reg_row(mysqli $db,string $sql,array $args=[]): ?array {
    $stmt=pv_reg_stmt($db,$sql,$args);
    try {return $stmt->get_result()->fetch_assoc()?:null;} finally {$stmt->close();}
}
function pv_reg_write(mysqli $db,string $sql,array $args=[]): int {
    $stmt=pv_reg_stmt($db,$sql,$args);
    try {return $stmt->affected_rows;} finally {$stmt->close();}
}
function pv_reg_birth_max(?DateTimeImmutable $today=null): string {
    $today=$today??new DateTimeImmutable('today',new DateTimeZone('Europe/Simferopol'));
    $year=(int)$today->format('Y')-18;
    $month=(int)$today->format('m');$day=(int)$today->format('d');
    while (!checkdate($month,$day,$year)) --$day;
    return sprintf('%04d-%02d-%02d',$year,$month,$day);
}
function pv_reg_birth_date($value,?DateTimeImmutable $today=null): string {
    if (!is_string($value)||!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/',$value,$m)
        ||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||$value<'1900-01-01'||$value>pv_reg_birth_max($today))
        throw new InvalidArgumentException('Укажите корректную дату рождения. Регистрация доступна с 18 лет.');
    return $value;
}
function pv_reg_birth_schema(mysqli $db): void {
    if (pv_reg_row($db,"SHOW COLUMNS FROM users LIKE 'birth_date'")) return;
    try {$db->query('ALTER TABLE users ADD COLUMN birth_date DATE NULL DEFAULT NULL');}
    catch (Throwable $e) {if (!pv_reg_row($db,"SHOW COLUMNS FROM users LIKE 'birth_date'")) throw $e;}
    if (!pv_reg_row($db,"SHOW COLUMNS FROM users LIKE 'birth_date'")) throw new RuntimeException('Birth date migration required');
}
// Public registration only: do not change administrator login/password policy.
function pv_reg_password($value): string {
    if (!is_string($value)||!mb_check_encoding($value,'UTF-8')||mb_strlen($value,'UTF-8')<6
        ||strlen($value)>72||strpos($value,"\0")!==false)
        throw new InvalidArgumentException('Пароль должен содержать минимум 6 символов и не более 72 байт.');
    return $value;
}
function pv_reg_identity(array $input): array {
    $name=$input['name']??null;$gender=$input['gender']??null;
    if (!is_string($name)||strlen($name)>400||!mb_check_encoding($name,'UTF-8'))
        throw new InvalidArgumentException('Введите имя (до 100 символов).');
    $name=preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u','',$name);
    if ($name===''||mb_strlen($name,'UTF-8')>100||preg_match('/[\p{C}<>]/u',$name))
        throw new InvalidArgumentException('Введите имя (до 100 символов).');
    if (!is_string($gender)||!in_array($gender,['male','female'],true))
        throw new InvalidArgumentException('Выберите пол.');
    return ['name'=>$name,'gender'=>$gender];
}
function pv_reg_person_schema(mysqli $db): void {
    // Existing users and administrator may have no gender. New registrations require it.
    if (pv_reg_row($db,"SHOW COLUMNS FROM users LIKE 'gender'")) return;
    try {$db->query("ALTER TABLE users ADD COLUMN gender ENUM('male','female') NULL DEFAULT NULL");}
    catch (Throwable $e) {if (!pv_reg_row($db,"SHOW COLUMNS FROM users LIKE 'gender'")) throw $e;}
    if (!pv_reg_row($db,"SHOW COLUMNS FROM users LIKE 'gender'")) throw new RuntimeException('Gender migration required');
}
function pv_reg_guid($value): bool {
    return is_string($value) && preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i',$value)
        && strtolower($value)!=='00000000-0000-0000-0000-000000000000';
}
function pv_reg_code_hash(string $code): string {
    if (!defined('LOYALTY_LINK_PEPPER') || strlen(LOYALTY_LINK_PEPPER)<32 || LOYALTY_LINK_PEPPER==='REPLACE_WITH_RANDOM_SECRET_KEY')
        throw new RuntimeException('Link configuration');
    if (!preg_match('/\A[0-9]{4}\z/',$code)) throw new InvalidArgumentException('Invalid code');
    return hash_hmac('sha256','link-v3:'.$code,LOYALTY_LINK_PEPPER,true);
}
function pv_reg_code_limit(string $key): bool {
    return pv_rate_limit('reg-code-key',$key,5,900)
        && pv_rate_limit('reg-code-ip',(string)($_SERVER['REMOTE_ADDR']??'unknown'),30,900);
}
// One network-wide guessing counter shared with old-account linking; reserve
// the attempt in a separate transaction so failed code checks cannot roll it back.
function pv_reg_reserve_attempt(): bool {
    $p=loyalty1c_db();$p->beginTransaction();
    try {
        $p->exec('INSERT INTO loyalty_link_global_limit(id,window_started,attempts) VALUES (1,NOW(),0) ON DUPLICATE KEY UPDATE id=id');
        $g=$p->query('SELECT attempts,window_started<=DATE_SUB(NOW(),INTERVAL 15 MINUTE) AS reset_window FROM loyalty_link_global_limit WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
        if ((int)$g['reset_window']) $p->exec('UPDATE loyalty_link_global_limit SET window_started=NOW(),attempts=0 WHERE id=1');
        elseif ((int)$g['attempts']>=20) {$p->commit();return false;}
        $p->exec('UPDATE loyalty_link_global_limit SET attempts=attempts+1 WHERE id=1');
        $p->commit();return true;
    } catch (Throwable $e) {if ($p->inTransaction()) $p->rollBack();throw $e;}
}
function pv_reg_refund_attempt(): void {
    try {loyalty1c_db()->exec('UPDATE loyalty_link_global_limit SET attempts=GREATEST(attempts-1,0) WHERE id=1');}
    catch (Throwable $e) {error_log('Registration attempt refund failed');}
}
function pv_reg_loyalty_schema(): string {
    if (!defined('LOYALTY_DB_NAME') || !preg_match('/\A[A-Za-z0-9_]+\z/',LOYALTY_DB_NAME)) throw new RuntimeException('Loyalty database configuration');
    return '`'.LOYALTY_DB_NAME.'`.';
}
// Must be called before beginning the transaction. All tables participating in
// the transaction must be on the same server and support rollback.
function pv_reg_verify_storage(mysqli $db,bool $consents,bool $referral): void {
    $site=pv_reg_row($db,'SELECT DATABASE() AS db, @@server_uuid AS uuid');
    $loyalty=loyalty1c_db()->query('SELECT DATABASE() AS db, @@server_uuid AS uuid')->fetch(PDO::FETCH_ASSOC);
    if (!$site || !$loyalty || $site['uuid']!==$loyalty['uuid'] || $loyalty['db']!==LOYALTY_DB_NAME)
        throw new RuntimeException('Registration requires both schemas on one MySQL server');
    $tables=['users','shops'];
    if ($consents) $tables[]='pv_registration_consents';
    if ($referral) { $tables[]='settings'; $tables[]='referral_members'; }
    $groups=[[$site['db'],$tables],[LOYALTY_DB_NAME,['loyalty_cards_1c','loyalty_link_codes','loyalty_card_reserve','loyalty_link_log']]];
    foreach ($groups as [$schema,$names]) foreach ($names as $name) {
        $r=pv_reg_row($db,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?',[$schema,$name]);
        if (strcasecmp((string)($r['ENGINE']??''),'InnoDB')!==0) throw new RuntimeException('Nontransactional registration table');
    }
}
function pv_reg_complete(mysqli $db,array $pending,string $code,?array $docs,array $choices): array {
    $birth=pv_reg_birth_date($pending['birth_date']??null);
    $identity=pv_reg_identity($pending);
    $phone=$pending['phone'];$login=substr($phone,1);$hash=$pending['password_hash'];
    $codeHash=pv_reg_code_hash($code);$l=pv_reg_loyalty_schema();
    $referral=!empty($_SESSION['pv_ref_invite']);
    if ($referral) require_once __DIR__.'/referral.php';
    if ($docs!==null) pv_consent_schema($db);
    pv_reg_birth_schema($db);
    pv_reg_person_schema($db);
    pv_reg_verify_storage($db,$docs!==null,$referral);
    if (!$db->begin_transaction()) throw new RuntimeException('Cannot start registration');
    try {
        $found=pv_reg_row($db,"SELECT card_id FROM {$l}loyalty_link_codes WHERE code_hash=? AND consumed_at IS NULL AND expires_at>UTC_TIMESTAMP()",[$codeHash]);
        if (!$found) throw new InvalidArgumentException('Код неверный или истёк. Запросите новый у кассира.');
        $id=(int)$found['card_id'];
        // Match the cashier lock order: card first, token second, reserve third.
        $card=pv_reg_row($db,"SELECT id,user_id,owner_guid,is_active,barcode,phone FROM {$l}loyalty_cards_1c WHERE id=? FOR UPDATE",[$id]);
        $token=pv_reg_row($db,"SELECT code_hash,owner_guid,shop_guid FROM {$l}loyalty_link_codes WHERE card_id=? AND consumed_at IS NULL AND expires_at>UTC_TIMESTAMP() FOR UPDATE",[$id]);
        if (!$card || !$token || !hash_equals($token['code_hash'],$codeHash) || $card['user_id']!==null || !$card['barcode'])
            throw new InvalidArgumentException('Код уже использован или карта недоступна.');
        $newCard=$token['owner_guid']==='00000000-0000-0000-0000-000000000000';
        if ($newCard) {
            $reserve=pv_reg_row($db,"SELECT state FROM {$l}loyalty_card_reserve WHERE card_id=? FOR UPDATE",[$id]);
            if ($card['owner_guid']!==null || (int)$card['is_active']!==0 || !preg_match('/\A78236527777[0-9]{5}\z/',$card['barcode']) || ($reserve['state']??'')!=='ready')
                throw new InvalidArgumentException('Карта временно недоступна. Запросите новый код.');
        } elseif ((int)$card['is_active']!==1 || !$card['owner_guid'] || $token['owner_guid']!==$card['owner_guid']) {
            throw new InvalidArgumentException('Карта недоступна. Запросите новый код.');
        }
        if (!pv_reg_guid($token['shop_guid'])) throw new InvalidArgumentException('Код выпущен старой версией 1С. Запросите новый.');
        $shop=pv_reg_row($db,'SELECT id FROM shops WHERE guid_1c=? FOR UPDATE',[strtolower($token['shop_guid'])]);
        if (!$shop) throw new InvalidArgumentException('Магазин ещё не настроен. Обратитесь к кассиру.');
        $shopId=(int)$shop['id'];$phone10=substr($phone,2);
        if (pv_reg_row($db,'SELECT id FROM users WHERE registration_phone=? OR (registration_phone IS NULL AND login IN (?,?,?,?)) LIMIT 1',[$phone,$login,'8'.$phone10,$phone10,$phone]))
            throw new InvalidArgumentException('Этот номер телефона уже используется.');
        if (pv_reg_row($db,"SELECT id FROM {$l}loyalty_cards_1c WHERE user_id IS NOT NULL AND REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone,'+',''),' ',''),'-',''),'(',''),')','') IN (?,?,?) LIMIT 1",[$login,'8'.$phone10,$phone10]))
            throw new InvalidArgumentException('Этот номер телефона уже используется.');
        $insert=pv_reg_stmt($db,"INSERT INTO users (login,password_hash,role,registration_phone,registration_shop_id,favorite_shop_id,birth_date,name,gender) VALUES (?,?,'user',?,?,?,?,?,?)",[$login,$hash,$phone,$shopId,$shopId,$birth,$identity['name'],$identity['gender']]);
        $uid=(int)$insert->insert_id;$affected=$insert->affected_rows;$insert->close();
        if ($affected!==1 || $uid<=0) throw new RuntimeException('User insert failed');
        if ($docs!==null) pv_consent_record($db,$uid,$docs,$choices);
        $referred=$referral && pv_ref_register($db,$uid);
        if ($newCard) {
            if (pv_reg_write($db,"UPDATE {$l}loyalty_cards_1c SET user_id=?,linked_at=UTC_TIMESTAMP(),is_active=1 WHERE id=? AND user_id IS NULL AND owner_guid IS NULL AND is_active=0",[$uid,$id])!==1
                || pv_reg_write($db,"UPDATE {$l}loyalty_card_reserve SET state='issued',issued_at=UTC_TIMESTAMP() WHERE card_id=? AND state='ready'",[$id])!==1)
                throw new RuntimeException('Reserve conflict');
            // Start a newly issued reserve card at 1% / zero, preserving any known values.
            // Older restricted deployments may not yet have the two new column grants.
            try {
                pv_reg_write($db,"UPDATE {$l}loyalty_cards_1c SET cashback_percent=COALESCE(cashback_percent,1),bonus_balance=COALESCE(bonus_balance,0) WHERE id=?",[$id]);
            } catch (Throwable $e) {
                if (!in_array((int)$e->getCode(),[1142,1143],true)) throw $e;
                error_log('New card defaults not stored: missing loyalty wallet column UPDATE grants');
            }
        } elseif (pv_reg_write($db,"UPDATE {$l}loyalty_cards_1c SET user_id=?,linked_at=UTC_TIMESTAMP() WHERE id=? AND user_id IS NULL AND is_active=1",[$uid,$id])!==1) {
            throw new RuntimeException('Card conflict');
        }
        if (pv_reg_write($db,"UPDATE {$l}loyalty_link_codes SET consumed_at=UTC_TIMESTAMP() WHERE card_id=? AND consumed_at IS NULL AND expires_at>UTC_TIMESTAMP()",[$id])!==1)
            throw new InvalidArgumentException('Срок действия кода истёк. Запросите новый.');
        if (pv_reg_write($db,"INSERT INTO {$l}loyalty_link_log(card_id,user_id,event_type,created_at) VALUES (?,?,?,UTC_TIMESTAMP())",[$id,$uid,$newCard?'new_card_linked':'linked'])!==1)
            throw new RuntimeException('Card log failed');
        if (!$db->commit()) throw new RuntimeException('Registration commit failed');
        return ['uid'=>$uid,'referred'=>$referred];
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}
