<?php
// Manual assignment uses the same database connection and stock as lottery prizes.
if (!defined('DB_NAME')) {http_response_code(403);exit;}
require_once __DIR__.'/lottery.php';
function pv_manual_promo_free(): string {
    return str_replace("('gift','gift_group','discount')","('gift','gift_group','discount','welcome_discount')",lottery_pool_free_where());
}
function pv_manual_promo_options(PDO $p): array {
    $q=$p->query("SELECT t.template_guid,t.name,t.active_version,t.current_version,
        (SELECT COUNT(*) FROM ".lottery_promo_table()." pc WHERE ".pv_manual_promo_free()." AND pc.template_guid=t.template_guid AND pc.template_version=t.active_version) AS available
        FROM ".lottery_template_table()." t WHERE t.is_active=1 AND t.active_version>0 ORDER BY t.name,t.template_guid");
    return $q->fetchAll(PDO::FETCH_ASSOC);
}
function pv_manual_promo_date($v): string {
    if(!is_string($v)||!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/',$v,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||(int)$m[1]<2000||(int)$m[1]>2099) throw new InvalidArgumentException('Укажите корректные даты начала и окончания.');
    return $v;
}
function pv_manual_promo_issue(PDO $p,array $input,int $adminId): array {
    $uid=filter_var($input['promo_user_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $guid=$input['promo_template_guid']??null;
    $version=filter_var($input['promo_template_version']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if(!$uid||!$version||!is_string($guid)||!preg_match('/\A[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}\z/',$guid)) throw new InvalidArgumentException('Выберите клиента и акцию.');
    $from=pv_manual_promo_date($input['promo_starts_at']??null);
    $until=pv_manual_promo_date($input['promo_expires_at']??null);
    if($from>$until||$until<lottery_today()) throw new InvalidArgumentException('Дата окончания не может быть раньше начала или сегодняшнего дня.');
    if($adminId<=0) throw new LogicException('Admin required');
    $p->beginTransaction();
    try {
        $user=lottery_one($p,'SELECT id FROM users WHERE id=? FOR UPDATE',[$uid]);
        if(!$user) throw new InvalidArgumentException('Клиент не найден.');
        $t=lottery_template($p,$guid,true);
        if(!$t||!(int)$t['is_active']||(int)$t['active_version']!==$version) throw new InvalidArgumentException('Акция изменена или отключена. Обновите страницу и выберите её заново.');
        // Refuse to allocate if the tables cannot participate in one transaction.
        $engines=$p->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE (TABLE_SCHEMA=DATABASE() AND TABLE_NAME='loyalty_promocodes') OR (TABLE_SCHEMA='u1677858_1c' AND TABLE_NAME='promo_codes')")->fetchAll(PDO::FETCH_KEY_PAIR);
        if(strtoupper((string)($engines['loyalty_promocodes']??''))!=='INNODB'||strtoupper((string)($engines['promo_codes']??''))!=='INNODB') throw new RuntimeException('Выдача недоступна: обе таблицы должны поддерживать транзакции InnoDB.');
        $r=lottery_one($p,'SELECT pc.code,pc.promo_type FROM '.lottery_promo_table().' pc WHERE '.pv_manual_promo_free().' AND pc.template_guid=? AND pc.template_version=? ORDER BY pc.queue_at,pc.id LIMIT 1 FOR UPDATE',[$guid,$version]);
        if(!$r||!preg_match('/\A[A-Z0-9]{10}\z/',(string)$r['code'])) throw new InvalidArgumentException('Свободных промокодов по этой акции нет. Пополните запас в 1С.');
        $q=$p->prepare('UPDATE '.lottery_promo_table()." SET user_id=?,valid_from=?,valid_until=? WHERE code=? AND template_guid=? AND template_version=? AND status='active' AND site_managed=1 AND user_id IS NULL AND reservation_id IS NULL AND valid_from IS NULL AND valid_until IS NULL");
        $q->execute([$uid,$from,$until,$r['code'],$guid,$version]);
        if($q->rowCount()!==1) throw new RuntimeException('Промокод уже занят. Повторите выдачу.');
        $title=mb_substr((string)$t['name'],0,150,'UTF-8');
        $type=in_array($r['promo_type'],['discount','welcome_discount'],true)?'discount':'gift';
        $q=$p->prepare('INSERT INTO loyalty_promocodes(user_id,code,title,description,reward_type,reward_value,starts_at,expires_at,created_by) VALUES(?,?,?,?,?,?,?,?,?)');
        $q->execute([$uid,$r['code'],$title,'Персональный промокод. Предъявите QR-код на кассе.',$type,'',$from.' 00:00:00',$until.' 23:59:59',$adminId]);
        $p->commit();
        return ['code'=>$r['code'],'title'=>$title];
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
// The old website-only assignments never become redeemable merely by appearing in a cabinet.
// Do not modify or auto-assign historic codes; hide QR for unverified codes.
function pv_manual_promo_sync(array $rows,int $uid): array {
    if(!$rows) return $rows;
    try {
        $p=lottery_db();
        $q=$p->prepare('SELECT status,valid_from,valid_until,site_managed,used_at,user_id FROM '.lottery_promo_table().' WHERE BINARY code=BINARY ?');
        foreach($rows as &$row){
            $q->execute([(string)$row['code']]);$r=$q->fetch(PDO::FETCH_ASSOC);
            if(!$r||!(int)$r['site_managed']||(int)$r['user_id']!==$uid||!$r['valid_from']||!$r['valid_until']){
                if(!in_array((string)($row['status']??''),['redeemed','used','expired','disabled'],true)){
                    $row['status']='lottery_pending';
                    $row['description']='Старый промокод не подтверждён в 1С. Обратитесь к администратору.';
                }
                continue;
            }
            $row['starts_at']=$r['valid_from'].' 00:00:00';
            $row['expires_at']=$r['valid_until'].' 23:59:59';
            $row['used_at']=$r['used_at'];
            $row['status']=['used'=>'redeemed','reserved'=>'reserved','disabled'=>'disabled','active'=>'active'][$r['status']]??'lottery_unavailable';
        }
        unset($row);
    }catch(Throwable $e){
        unset($row);error_log('Pivland: manual promo sync failed: '.get_class($e));
        foreach($rows as &$row) if(!in_array((string)($row['status']??''),['redeemed','used','expired','disabled'],true)){$row['status']='lottery_unavailable';$row['description']='Не удалось проверить промокод в 1С.';}
        unset($row);
    }
    return $rows;
}
function pv_manual_promo_admin_handle(): void {
    if(!is_admin()||($_SERVER['REQUEST_METHOD']??'')!=='POST'||!pv_same_origin()||!pv_csrf_valid()){http_response_code(403);exit;}
    $token=$_POST['manual_promo_token']??null;
    if(!is_string($token)||empty($_SESSION['manual_promo_token'])||!hash_equals($_SESSION['manual_promo_token'],$token)){
        $_SESSION['manual_promo_flash']=['ok'=>false,'text'=>'Форма устарела. Обновите страницу перед новой выдачей.'];
    }else{
        try{
            $r=pv_manual_promo_issue(lottery_db(),$_POST,(int)$_SESSION['user']['id']);
            unset($_SESSION['manual_promo_token']);
            $_SESSION['manual_promo_flash']=['ok'=>true,'text'=>'Промокод '.$r['code'].' выдан: '.$r['title'].'.'];
        }catch(InvalidArgumentException $e){$_SESSION['manual_promo_flash']=['ok'=>false,'text'=>$e->getMessage()];}
        catch(Throwable $e){error_log('Pivland: manual promo issue failed: '.get_class($e));$_SESSION['manual_promo_flash']=['ok'=>false,'text'=>'Не удалось выдать промокод. Проверьте подключение и права базы 1С.'];}
    }
    header('Location: admin.php?tab=loyalty#manual-promo');exit;
}

