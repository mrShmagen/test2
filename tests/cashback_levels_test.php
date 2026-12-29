<?php
declare(strict_types=1);
require_once __DIR__.'/../cashback_levels.php';
function checkCashback(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}
checkCashback(pv_cashback_levels() === [
    ['percent'=>1,'above'=>null],
    ['percent'=>2,'above'=>10000],
    ['percent'=>3,'above'=>30000],
    ['percent'=>4,'above'=>70000],
    ['percent'=>5,'above'=>120000],
], 'public cashback schedule has five strictly exceeded thresholds');
$root=__DIR__.'/../';
$cabinet=file_get_contents($root.'cabinet.php');
$nav=file_get_contents($root.'mobile_nav.php');
$mobile=file_get_contents($root.'mobile_card.php');
checkCashback(str_contains($cabinet,'pv_cashback_levels()') && str_contains($cabinet,'Покупки сигарет в накопления не входят.'), 'cabinet explains tiers and cigarette exclusion');
checkCashback(!str_contains($cabinet,'$walletCashback') && !str_contains($cabinet,'$walletBalance') && !str_contains($cabinet,'pv-wallet-stats'), 'cabinet suppresses live wallet values');
checkCashback(str_contains($nav,'#cashback-conditions') && !str_contains($nav,'d.cashback'), 'quick QR dialog links to rules without live percentage');
checkCashback(str_contains($mobile,"'cashback'=>null"), 'mobile endpoint masks actual percentage');
// Execute the native GET payload without network or database access.
$_SERVER['REQUEST_METHOD']='GET';
$_SESSION=['native_v3_csrf'=>'csrf','loyalty_csrf'=>'link'];
$native_v3=true;$user_id=1;$db=new stdClass();$active_tab='loyalty';
$loyalty_unavailable=false;
$real_card=['is_active'=>1,'barcode'=>'test-card','cashback_percent'=>4,'bonus_balance'=>125.50];
$loyalty_categories=[];$loyalty_active_promos=[];$loyalty_archived_promos=[];
function pv_cabinet_sections($db,$web): array {return [];}
function pv_native_reply(int $status,array $payload): void {
    $GLOBALS['captured_cashback_payload']=$payload;
}
require $root.'native_v3_payload.php';
$payload=$GLOBALS['captured_cashback_payload'];
checkCashback($payload['card']['barcode']==='test-card' && $payload['card']['cashback_percent']===null && $payload['card']['bonus_balance']===null,'native response preserves QR but masks wallet values');
checkCashback($payload['wallet_values_visible']===false && $payload['cashback_levels']===pv_cashback_levels(),'native response exposes informational schedule');
