<?php
require_once __DIR__.'/../gold_cipher.php';
function cipher_db(): mysqli {
    $db=new mysqli('127.0.0.1','brewery_test','brewery_test_password','brewery_test',3306);
    $db->set_charset('utf8mb4');return $db;
}
function cipher_equal($actual,$expected,string $msg): void {
    if($actual!==$expected)throw new RuntimeException($msg.': '.var_export($actual,true));
    echo "PASS: $msg\n";
}
function cipher_solve(array $puzzle,array $path=[]): ?array {
    if(count($path)===count($puzzle['target']))return $path;
    $choices=$path?pv_cipher_neighbors(end($path),$puzzle['size']):array_keys($puzzle['grid']);
    foreach($choices as $i) {
        if(in_array($i,$path,true)||$puzzle['grid'][$i]!==$puzzle['target'][count($path)])continue;
        $result=cipher_solve($puzzle,array_merge($path,[$i]));
        if($result!==null)return $result;
    }
    return null;
}
$config=pv_cipher_config(['enabled'=>true]);
$now=(new DateTimeImmutable('2026-12-27 14:01:00',new DateTimeZone('Europe/Moscow')))->getTimestamp();
if(($argv[1]??'')==='worker'){
    $result=pv_cipher_play(cipher_db(),(int)$argv[2],$config,'submit',json_decode($argv[3],true),$now);
    echo $result['state'];exit;
}
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
foreach(range(4,7) as $size)for($i=0;$i<80;$i++){
    $p=pv_cipher_generate($size);$solution=cipher_solve($p);
    if(!pv_cipher_valid_path($p,$solution))throw new RuntimeException('Unsolvable board');
    $bad=$solution;$bad[1]=$bad[0];if(pv_cipher_valid_path($p,$bad))throw new RuntimeException('Repeated cell accepted');
}
echo "PASS: 320 guaranteed-solvable generated boards; repeated cells rejected\n";
cipher_equal(pv_cipher_window($config,$now-61)['open'],false,'before opening');
cipher_equal(pv_cipher_window($config,$now-60)['open'],true,'opening boundary');
cipher_equal(pv_cipher_window($config,$now+1740)['open'],false,'closing boundary');
cipher_equal(pv_cipher_neighbors(4,5),[9,3],'no horizontal wrap');
$db=cipher_db();
pv_cipher_migrate($db);
$db->query('DELETE FROM gold_cipher_days WHERE user_id BETWEEN 82001 AND 82005');
$db->query('DELETE FROM user_gold_coins WHERE user_id BETWEEN 82001 AND 82005');
$start=pv_cipher_play($db,82001,$config,'start',[],$now);
cipher_equal($start['state'],'active','start');
cipher_equal($start['left'],0,'attempt consumed at reveal');
$repeat=pv_cipher_play($db,82001,$config,'start',[],$now+1);
cipher_equal($repeat['round'],$start['round'],'refresh cannot reroll');
cipher_equal($repeat['deadline'],$start['deadline'],'refresh cannot reset timer');
$answer=['round'=>$start['round'],'path'=>cipher_solve($start['puzzle'])];
$jobs=[];
foreach([1,2] as $_){
    $proc=proc_open([PHP_BINARY,__FILE__,'worker','82001',json_encode($answer)],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($proc))throw new RuntimeException('Worker unavailable');
    fclose($pipes[0]);$jobs[]=[$proc,$pipes];
}
foreach($jobs as [$proc,$pipes]){
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($proc)!==0)throw new RuntimeException($err);
    cipher_equal($out,'won','concurrent submission');
}
cipher_equal((string)pv_brewery_rows($db,'SELECT balance FROM user_gold_coins WHERE user_id=82001')[0]['balance'],'10','concurrent credit exactly once');
cipher_equal(pv_cipher_play($db,82001,$config,'start',[],$now+2)['state'],'won','no second reward');
$second=pv_cipher_play($db,82002,$config,'start',[],$now);
cipher_equal(pv_cipher_play($db,82002,$config,'submit',$answer,$now+1)['state'],'active','another round id rejected');
cipher_equal(pv_cipher_play($db,82002,$config,'submit',['round'=>$second['round'],'path'=>[]],$now+1)['state'],'failed','invalid path consumes attempt');
cipher_equal(pv_cipher_play($db,82002,$config,'start',[],$now+1)['state'],'failed','no retry by default');
$third=pv_cipher_play($db,82003,$config,'start',[],$now);
cipher_equal(pv_cipher_play($db,82003,$config,'submit',['round'=>$third['round'],'path'=>cipher_solve($third['puzzle'])],$now+30)['state'],'failed','deadline enforced');
cipher_equal(count(pv_brewery_rows($db,'SELECT balance FROM user_gold_coins WHERE user_id IN (82002,82003)')),0,'no failed awards');
$late=pv_cipher_play($db,82004,$config,'start',[],$now+1739);
cipher_equal($late['deadline'],$now+1740,'deadline limited by event close');
$next=pv_cipher_play($db,82001,$config,'start',[],$now+86400);
cipher_equal($next['state'],'active','new day new attempt');
$retryConfig=pv_cipher_config(['enabled'=>true,'attempts'=>2]);
$retry=pv_cipher_play($db,82005,$retryConfig,'start',[],$now);
cipher_equal(pv_cipher_play($db,82005,$retryConfig,'submit',['round'=>$retry['round'],'path'=>[]],$now+1)['state'],'ready','configured retry offered');
$retry2=pv_cipher_play($db,82005,$retryConfig,'start',[],$now+2);
cipher_equal($retry2['left'],0,'second attempt consumed');
if($retry2['round']===$retry['round'])throw new RuntimeException('Round id reused');
