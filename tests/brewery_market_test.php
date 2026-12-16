<?php
// Integration test for an isolated, disposable MySQL 5.7 database only.
require_once __DIR__.'/../brewery_market.php';
mysqli_report(MYSQLI_REPORT_OFF);

function test_db(): mysqli {
    $db = new mysqli('127.0.0.1', 'brewery_test', 'brewery_test_password', 'brewery_test', 3306);
    if ($db->connect_errno || !$db->set_charset('utf8mb4')) throw new RuntimeException('Test DB unavailable');
    return $db;
}
function equal($actual, $expected, string $test): void {
    if ($actual !== $expected) throw new RuntimeException($test.': '.var_export($actual,true).' expected '.var_export($expected,true));
    echo "PASS: $test\n";
}
function sql(mysqli $db,string $sql): void {
    if (!$db->query($sql)) throw new RuntimeException($db->error);
}
function migrate(mysqli $db): void {
    if (!$db->multi_query(file_get_contents(__DIR__.'/../brewery_market_install.sql'))) throw new RuntimeException($db->error);
    do {
        if ($r=$db->store_result()) $r->free();
        if (!$db->more_results()) break;
        if (!$db->next_result()) throw new RuntimeException($db->error);
    } while (true);
}
function balance(mysqli $db,int $uid): string {
    return (string)pv_brewery_rows($db,'SELECT balance FROM user_gold_coins WHERE user_id=?','i',$uid)[0]['balance'];
}
function state(mysqli $db,int $uid): array {
    $inventory=pv_brewery_inventory($db,$uid);
    return [balance($db,$uid),array_sum(array_column($inventory,'quantity')),count(pv_brewery_history($db,$uid))];
}
function reject(callable $fn): void {
    try { $fn(); } catch (PvBreweryPurchaseRejected $e) { return; }
    throw new RuntimeException('Expected purchase rejection');
}
function token(): string { return bin2hex(random_bytes(32)); }
if (($argv[1]??'')==='worker') {
    try { echo pv_brewery_purchase(test_db(),(int)$argv[2],(int)$argv[3],10,$argv[4]); }
    catch (PvBreweryPurchaseRejected $e) { echo 'rejected'; }
    exit;
}
function concurrent(int $uid,int $id,string $a,string $b): array {
    $jobs=[];
    foreach ([$a,$b] as $token) {
        $job=proc_open([PHP_BINARY,__FILE__,'worker',(string)$uid,(string)$id,$token],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if (!is_resource($job)) throw new RuntimeException('Worker start failed');
        fclose($pipes[0]); $jobs[]=[$job,$pipes];
    }
    $results=[];
    foreach ($jobs as [$job,$pipes]) {
        $results[]=stream_get_contents($pipes[1]);
        $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($job)!==0) throw new RuntimeException('Worker failed: '.$err);
    }
    sort($results);
    return $results;
}
$db=test_db();
migrate($db);
$offers=pv_brewery_offers($db);
equal(count($offers),5,'five seeded recipes');
equal(array_map('intval',array_column($offers,'price_gold')),[10,10,10,10,10],'initial prices');
$id=(int)$offers[0]['id'];
sql($db,"INSERT INTO user_gold_coins (user_id,balance) VALUES (101,30),(102,10),(103,10)");
$t=token();
equal(pv_brewery_purchase($db,101,$id,10,$t),'purchased','first purchase');
equal(state($db,101),['20',1,1],'atomic debit and inventory credit');
equal(pv_brewery_purchase($db,101,$id,10,$t),'replayed','same request replay');
equal(state($db,101),['20',1,1],'replay does not debit');
reject(fn()=>pv_brewery_purchase($db,101,(int)$offers[1]['id'],10,$t));
reject(fn()=>pv_brewery_purchase($db,101,$id,1,token()));
reject(fn()=>pv_brewery_purchase($db,999,$id,10,token()));
equal(state($db,101),['20',1,1],'tampering rejected');
equal(pv_brewery_inventory($db,102),[],'player isolation');
sql($db,"UPDATE brewery_recipe_offers SET price_gold=11 WHERE recipe_id=$id");
migrate($db);
equal((int)pv_brewery_offers($db)[0]['price_gold'],11,'migration preserves edited price');
reject(fn()=>pv_brewery_purchase($db,101,$id,10,token()));
sql($db,"UPDATE brewery_recipe_offers SET price_gold=10 WHERE recipe_id=$id");
sql($db,"CREATE TRIGGER test_fail_receipt BEFORE INSERT ON brewery_recipe_purchases FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='forced failure'");
$failed=false;
try { pv_brewery_purchase($db,101,$id,10,token()); } catch (RuntimeException $e) { $failed=true; }
equal($failed,true,'injected receipt failure');
equal(state($db,101),['20',1,1],'rollback after debit and credit');
sql($db,'DROP TRIGGER test_fail_receipt');
equal(pv_brewery_purchase($db,101,$id,10,token()),'purchased','repeat intentional purchase');
equal(state($db,101),['10',2,2],'quantity increases');
$dupe=token();
equal(concurrent(102,$id,$dupe,$dupe),['purchased','replayed'],'concurrent duplicate');
equal(state($db,102),['0',1,1],'duplicate cannot overdraw');
equal(concurrent(103,$id,token(),token()),['purchased','rejected'],'concurrent distinct requests with insufficient funds');
equal(state($db,103),['0',1,1],'no negative balance');
reject(fn()=>pv_brewery_purchase($db,103,$id,10,token()));
equal(state($db,103),['0',1,1],'insufficient balance unchanged');
