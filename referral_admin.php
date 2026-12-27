<?php
if (!function_exists('is_admin') || !is_admin()) {http_response_code(404);exit;}
require_once __DIR__.'/referral.php';
require_once __DIR__.'/loyalty_1c.php';
$refSettings=null;$refReport=null;$refReportError=false;
$refCurrent=substr(pv_ref_now(),0,7).'-01';
try {
    $refDb=pv_ref_db();pv_ref_migrate($refDb);
    $refCategories=$refDb->query('SELECT id,name FROM categories ORDER BY sort_order,id')->fetchAll(PDO::FETCH_ASSOC);
    if(isset($_POST['ref_save'])) {
        $config=pv_ref_config(['personal'=>$_POST['ref_personal']??null,'thresholds'=>$_POST['ref_thresholds']??null,'categories'=>$_POST['ref_categories']??[]]);
        $effective=pv_ref_save($refDb,$config,isset($_POST['ref_enabled']));
        $message='Настройки сохранены. Изменения шкалы с '.substr($effective,0,7).'. Выключатель действует немедленно.';
    }
    $refMonth=pv_ref_month(is_string($_POST['ref_month']??$_GET['month']??null)?($_POST['ref_month']??$_GET['month']):$refCurrent);
    if($refMonth>$refCurrent)$refMonth=$refCurrent;
    if(isset($_POST['ref_transfer'])) {
        $uid=filter_var($_POST['ref_uid']??null,FILTER_VALIDATE_INT);
        $delta=filter_var($_POST['ref_delta']??null,FILTER_VALIDATE_INT);
        $reference=$_POST['ref_reference']??null;
        if(!$uid||$delta===false||!is_string($reference))throw new InvalidArgumentException('Проверьте реквизиты операции.');
        pv_ref_transfer($refDb,loyalty1c_db(),$refMonth,$uid,$delta,trim($reference),(int)$_SESSION['user']['id']);
        $message='Перенос бонусов в 1С отмечен в журнале. Повторная запись не начисляет бонусы.';
    }
} catch(Throwable $e) {
    $error=$e instanceof InvalidArgumentException?$e->getMessage():'Не удалось сохранить настройки или подтвердить операцию.';
    error_log('Referral admin: '.get_class($e));
}
if(isset($refDb,$refCategories)) {
    try {
        $refSettings=pv_ref_config_for($refDb,pv_ref_next_month($refCurrent))??pv_ref_defaults();
        if(!$refSettings['categories']) foreach($refCategories as $c) if(mb_stripos($c['name'],'разлив')!==false&&mb_stripos($c['name'],'пив')!==false)$refSettings['categories'][]=(int)$c['id'];
        $refEnabled=$refDb->query("SELECT setting_value FROM settings WHERE setting_key='cabinet_referrals_enabled'")->fetchColumn()==='1';
        $refMonth=$refMonth??$refCurrent;
        $refReport=pv_ref_report($refDb,loyalty1c_db(),$refMonth);
        $refUsers=[];
        foreach($refDb->query('SELECT id,login,name FROM users') as $u)$refUsers[(int)$u['id']]=$u;
    } catch(Throwable $e) {error_log('Referral report: '.get_class($e));$refReportError=true;}
}
