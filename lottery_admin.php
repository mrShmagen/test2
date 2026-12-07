<?php
if (!defined('DB_NAME')||!function_exists('is_admin')||!is_admin()) {http_response_code(403);exit;}
try {
$p=lottery_db();
if (isset($_POST['lottery_admin_action'])) {
    lottery_check_csrf();
    $p->beginTransaction();lottery_settings($p,true);
    $action=$_POST['lottery_admin_action'];
    if ($action==='settings') {
        $amount=filter_var($_POST['step_amount']??null,FILTER_VALIDATE_FLOAT);
        $chance=filter_var($_POST['step_chance']??null,FILTER_VALIDATE_INT);
        $max=filter_var($_POST['max_chance']??null,FILTER_VALIDATE_INT);
        $title=trim((string)($_POST['prize_title']??''));
        if ($amount===false||$amount<1||$amount>1000000||$chance===false||$chance<1||$chance>100||$max===false||$max<$chance||$max>100||$title===''||mb_strlen($title)>150) throw new RuntimeException('Проверьте параметры.');
        $p->prepare('UPDATE lottery_settings SET enabled=?,step_amount=?,step_chance=?,max_chance=?,prize_title=? WHERE id=1')->execute([isset($_POST['enabled'])?1:0,number_format($amount,2,'.',''),$chance,$max,$title]);
    } elseif ($action==='promo_pool') {
        $key=$_POST['prize_pool_key']??'';
        $days=filter_var($_POST['prize_valid_days']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>365]]);
        if (!is_string($key)||($key!==''&&!preg_match('/^[a-f0-9]{64}$/D',$key))||$days===false) throw new RuntimeException('Проверьте набор промокодов и срок действия.');
        $current=lottery_pool_config($p);
        if ($key!=='' && $key!==$current['key']) {
            lottery_pool_write_check($p);
            if (lottery_pool_count($p,['key'=>$key])<1) throw new RuntimeException('В выбранном наборе больше нет свободных промокодов.');
        }
        $q=$p->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
        $q->execute(['lottery_prize_pool_key',$key]);$q->execute(['lottery_prize_valid_days',(string)$days]);
    } elseif ($action==='boost') {
        $current=lottery_settings($p);
        if (!array_key_exists('boost_enabled',$current)) throw new RuntimeException('Сначала выполните SQL обновления усиления.');
        $title=trim((string)($_POST['boost_title']??''));
        $codes=lottery_boost_config(['boost_enabled'=>1,'boost_codes'=>(string)($_POST['boost_codes']??'')])['codes'];
        if (mb_strlen($title)>255||count($codes)>100||array_filter($codes,static function($v){return mb_strlen($v)>100;})|| (isset($_POST['boost_enabled'])&&(!$codes||$title===''))) throw new RuntimeException('Укажите условие и коды товаров (до 100).');
        $p->prepare('UPDATE lottery_settings SET boost_enabled=?,boost_title=?,boost_codes=? WHERE id=1')->execute([isset($_POST['boost_enabled'])?1:0,$title,implode("\n",$codes)]);
    } elseif ($action==='user') {
        $uid=filter_var($_POST['lottery_user']??null,FILTER_VALIDATE_INT);$mode=$_POST['lottery_mode']??'';
        if (!$uid||!lottery_one($p,'SELECT id FROM users WHERE id=?',[$uid])||!in_array($mode,['normal','excluded','gift','test_win','test_loss'],true)) throw new RuntimeException('Проверьте пользователя и режим.');
        $p->prepare('INSERT INTO lottery_user_settings(user_id,mode,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE mode=VALUES(mode),updated_by=VALUES(updated_by)')->execute([$uid,$mode,(int)$_SESSION['user']['id']]);
    } else throw new RuntimeException('Неизвестная команда.');
    $p->commit();$message='Настройки розыгрыша сохранены.';
}
$lottery_admin_settings=lottery_settings($p);
$lottery_pool=lottery_pool_config($p);$lottery_pool_available=null;$lottery_pool_error='';$lottery_pool_options=[];
try {
    $p->query('SELECT code,user_id,promo_type,product_group_guid,include_subgroups,excluded_product_guids,site_managed,gift_quantity,valid_from,valid_until,status,reservation_id FROM '.lottery_promo_table().' LIMIT 0');
    lottery_pool_write_check($p);
    $lottery_pool_options=lottery_pool_options($p);
    $lottery_pool_available=lottery_pool_count($p,$lottery_pool);
} catch(Throwable $e) {
    $errno=$e instanceof PDOException?(int)($e->errorInfo[1]??0):0;
    $lottery_pool_error='Ошибка доступа к промокодам (MySQL '.$errno.'). ';
    if (in_array($errno,[1044,1045,1142,1143,1227],true)) {
        $lottery_pool_error.='Недостаточно прав пользователя базы сайта: нужны SELECT и UPDATE(user_id, valid_from, valid_until) на u1677858_1c.promo_codes.';
    } elseif ($errno===1054) {
        $lottery_pool_error.='Не хватает колонок метаданных в одной из таблиц. Проверьте структуру promo_codes.';
    } elseif (in_array($errno,[1049,1146],true)) {
        $lottery_pool_error.='Не найдена база или таблица. Проверьте имя базы 1С и наличие promo_codes.';
    } else {
        $lottery_pool_error.='Не удалось проверить пул промокодов.';
    }
    try {
        $account=(string)$p->query('SELECT CURRENT_USER()')->fetchColumn();
        $lottery_pool_error.=' Пользователь сайта: '.$account.'.';
    } catch(Throwable $ignored) {}
    try {
        $check=loyalty1c_db();
        $check->query('SELECT code,user_id,promo_type,product_group_guid,include_subgroups,excluded_product_guids,site_managed,gift_quantity,valid_from,valid_until,status,reservation_id FROM promo_codes LIMIT 0');
        $lottery_pool_error.=' Через отдельное подключение 1С таблица и нужные колонки доступны.';
    } catch(Throwable $checkError) {
        $checkErrno=$checkError instanceof PDOException?(int)($checkError->errorInfo[1]??0):0;
        $lottery_pool_error.=' Проверка через подключение 1С: ошибка MySQL '.$checkErrno.'.';
    }
    error_log('Lottery promo pool admin: '.get_class($e).' MySQL '.$errno);
}
$lottery_search=trim((string)($_GET['lottery_search']??''));
$uq=$p->prepare("SELECT u.id,u.login,u.name,COALESCE(l.mode,'normal') AS mode FROM users u LEFT JOIN lottery_user_settings l ON l.user_id=u.id WHERE u.login LIKE ? OR COALESCE(u.name,'') LIKE ? OR CAST(u.id AS CHAR)=? ORDER BY (l.mode IS NOT NULL AND l.mode<>'normal') DESC,u.id DESC LIMIT 100");
$uq->execute(['%'.$lottery_search.'%','%'.$lottery_search.'%',$lottery_search]);$lottery_users=$uq->fetchAll(PDO::FETCH_ASSOC);
// New spins record exact consumption. Reconstruct only pre-migration spins
// using the original rule (one per spin, except the last legacy spin).
$spinUnitsExpr=lottery_has_spin_units($p)
    ? 'CASE WHEN s.used_units IS NOT NULL THEN s.used_units WHEN s.id=(SELECT MAX(x.id) FROM lottery_spins x WHERE x.day_id=d.id AND x.used_units IS NULL) THEN GREATEST(1,d.used_units-COALESCE((SELECT SUM(y.used_units) FROM lottery_spins y WHERE y.day_id=d.id),0)-(SELECT COUNT(*) FROM lottery_spins z WHERE z.day_id=d.id AND z.used_units IS NULL)+1) ELSE 1 END'
    : 'CASE WHEN s.id=(SELECT MAX(x.id) FROM lottery_spins x WHERE x.day_id=d.id) THEN GREATEST(1,d.used_units-(SELECT COUNT(*) FROM lottery_spins y WHERE y.day_id=d.id)+1) ELSE 1 END';
$lottery_log=$p->query('SELECT s.*,u.login,d.play_date,d.eligible_total,d.total_units,'.$spinUnitsExpr.' AS spin_units FROM lottery_spins s JOIN lottery_days d ON d.id=s.day_id LEFT JOIN users u ON u.id=s.user_id ORDER BY s.id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);
$lottery_stats=$p->query('SELECT COUNT(*) AS spins,COALESCE(SUM(won),0) AS wins FROM lottery_spins')->fetch(PDO::FETCH_ASSOC);
} catch(Throwable $e) {if(isset($p)&&$p->inTransaction())$p->rollBack();error_log('Lottery admin: '.$e->getMessage());$error=$e instanceof PDOException?'Не удалось открыть розыгрыш. Проверьте установку SQL.':$e->getMessage();$lottery_admin_settings=null;}
