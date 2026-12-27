<?php
require_once __DIR__.'/../push_queue.php';
require_once __DIR__.'/../push_worker_diagnostics.php';
function expect($value,string $message):void{if(!$value)throw new RuntimeException($message);}
foreach(['https://fcm.googleapis.com/fcm/send/abc','https://updates.push.services.mozilla.com/wpush/v2/a','https://web.push.apple.com/Qabc'] as $url)expect(pv_push_endpoint($url),'valid endpoint');
foreach(['http://fcm.googleapis.com/send','https://localhost/a','https://fcm.googleapis.com.evil.example/a','https://fcm.googleapis.com@127.0.0.1/a','https://fcm.googleapis.com:443/a','https://fcm.googleapis.com/a#b','https://web.push.apple.com\\@evil/a'] as $url)expect(!pv_push_endpoint($url),'reject endpoint');
expect(pv_push_b64(rtrim(strtr(base64_encode(random_bytes(16)),'+/','-_'),'='),16),'valid key');
expect(!pv_push_b64('not-a-key',16),'bad key');
$payload=json_decode(pv_push_payload(['campaign_id'=>1,'title'=>'sensitive','body'=>'secret','preview'=>0]),true);
expect(strpos(json_encode($payload),'secret')===false,'private preview');
require_once __DIR__.'/../push-deps/vendor/autoload.php';
$keys=\Minishlink\WebPush\VAPID::createVapidKeys();
expect(pv_push_b64($keys['publicKey'],65)&&pv_push_b64($keys['privateKey'],32),'VAPID key format');
// Isolated CI DB only; never load the production pass.php or transport.
$p=new PDO('mysql:host=127.0.0.1;dbname=brewery_test;charset=utf8mb4','brewery_test','brewery_test_password',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
foreach(['pv_push_delivery','pv_push_inbox','pv_push_campaigns','pv_push_devices','pv_push_config'] as $table)$p->exec("DROP TABLE IF EXISTS $table");
$p->exec("CREATE TEMPORARY TABLE users (id INT PRIMARY KEY,role VARCHAR(20),password_hash VARCHAR(255))");
$p->exec("INSERT INTO users VALUES (1,'user','hash-a'),(2,'user','hash-b'),(3,'admin','hash-c')");
pv_push_migrate($p);pv_push_migrate($p);
expect(!pv_push_enabled($p),'disabled by default');
$p->exec("UPDATE pv_push_config SET enabled=1,gold_enabled=1");
foreach([1,1,2] as $i=>$uid) {
    $cred=pv_push_q($p,'SELECT SHA2(password_hash,256) FROM users WHERE id=?',[$uid])->fetchColumn();
    pv_push_q($p,"INSERT INTO pv_push_devices(user_id,device_hash,endpoint_hash,endpoint,public_key,auth_token,credential_hash,updated_at) VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP())",[$uid,hash('sha256','d'.$i),hash('sha256','e'.$i),'https://fcm.googleapis.com/fcm/send/'.$i,'key','auth',$cred]);
}
pv_push_event($p,1,'gold','test','title','message','cabinet.php?tab=gold');
pv_push_event($p,1,'gold','test','title','message','cabinet.php?tab=gold');
expect((int)$p->query('SELECT COUNT(*) FROM pv_push_campaigns')->fetchColumn()===1,'event dedup');
$c=$p->query('SELECT * FROM pv_push_campaigns')->fetch(PDO::FETCH_ASSOC);
pv_push_expand($p,$c);pv_push_expand($p,$c);
expect((int)$p->query('SELECT COUNT(*) FROM pv_push_inbox')->fetchColumn()===1,'one account');
expect((int)$p->query('SELECT COUNT(*) FROM pv_push_delivery')->fetchColumn()===2,'two devices, no duplicate');
expect((int)$p->query('SELECT COUNT(*) FROM pv_push_delivery WHERE user_id=2')->fetchColumn()===0,'no cross-user delivery');
$p->exec("UPDATE users SET password_hash='changed' WHERE id=2");
$p->exec("INSERT INTO pv_push_campaigns(title,body,target,scheduled_at,created_at) VALUES ('all','body','all',UTC_TIMESTAMP(),UTC_TIMESTAMP())");
$c=$p->query("SELECT * FROM pv_push_campaigns WHERE target='all'")->fetch(PDO::FETCH_ASSOC);
pv_push_expand($p,$c);
expect((int)$p->query('SELECT COUNT(*) FROM pv_push_inbox WHERE campaign_id='.$c['id'])->fetchColumn()===2,'broadcast excludes admin');
expect((int)$p->query('SELECT COUNT(*) FROM pv_push_delivery WHERE campaign_id='.$c['id'])->fetchColumn()===2,'credential change blocks old device');
$p->exec("CREATE TEMPORARY TABLE loyalty_cards_1c (user_id INT,card_guid VARCHAR(40) CHARACTER SET utf8mb4,owner_guid VARCHAR(40) CHARACTER SET utf8mb4,is_active TINYINT,linked_at DATETIME)");
$p->exec("CREATE TEMPORARY TABLE loyalty_receipts (id BIGINT,card_guid VARCHAR(40) CHARACTER SET utf8mb4,owner_guid VARCHAR(40) CHARACTER SET utf8mb4,receipt_date DATETIME,store_name VARCHAR(50),is_cancelled TINYINT,is_return TINYINT,bonus_accrued DECIMAL(10,2))");
$p->exec("INSERT INTO loyalty_cards_1c VALUES(1,'c1','o1',1,'2020-01-01'),(2,'c2','o2',1,'2020-01-01')");
$p->exec("INSERT INTO loyalty_receipts VALUES(1,'c1','o1',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 3 HOUR),'Shop A',0,0,10),(2,'c2','o2',DATE_SUB(UTC_TIMESTAMP(),INTERVAL 90 DAY),'Shop B',0,0,5),(3,'c2','wrong',UTC_TIMESTAMP(),'Shop A',0,0,999)");
expect(array_map('intval',pv_push_audience($p,'shop','Shop A'))===[1],'shop audience ownership');
expect(array_map('intval',pv_push_audience($p,'active','30'))===[1],'recent customers');
expect(array_map('intval',pv_push_audience($p,'inactive','30'))===[2],'inactive customers');
// Execute the actual worker SQL, not just queue expansion (no network calls).
$jobs=$p->query(pv_push_worker_jobs_sql())->fetchAll(PDO::FETCH_ASSOC);
expect(count($jobs)===4,'worker pending SELECT on MySQL 5.7');
foreach($jobs as $job) {
    $device=pv_push_q($p,pv_push_worker_current_sql(),[$job['campaign_id'],$job['device_id']])->fetch(PDO::FETCH_ASSOC);
    expect($device&&$device['credential_ok']&&$device['campaign_state']==='ready','worker device ownership query');
}
$snapshot=static function()use($p): string {
    $rows=[];
    foreach(['pv_push_config','pv_push_campaigns','pv_push_inbox','pv_push_delivery','pv_push_devices'] as $table)
        $rows[$table]=$p->query("SELECT * FROM $table")->fetchAll(PDO::FETCH_ASSOC);
    return hash('sha256',serialize($rows));
};
$before=$snapshot();
expect(pv_push_debug_site($p),'worker site SQL diagnostic');
expect(pv_push_debug_exchange($p),'worker exchange SQL diagnostic');
expect($before===$snapshot(),'diagnostic does not change any queue row or heartbeat');
ob_start();
$failed=pv_push_debug_sql($p,['test.missing-column'=>['SELECT pv_test_missing_column FROM pv_push_config']]);
$output=ob_get_clean();
expect(!$failed&&strpos($output,'test.missing-column')!==false&&strpos($output,'1054')!==false,'diagnostic SQL error includes stage and MySQL driver code');
$p->exec('UPDATE pv_push_config SET enabled=0');
pv_push_event($p,1,'gold','new','title','body','');
expect((int)$p->query('SELECT COUNT(*) FROM pv_push_campaigns')->fetchColumn()===2,'kill switch');
 // Inbox retention and keyset pagination: no network or destructive production cleanup.
$insertInbox=static function(string $title,?string $readAt,int $uid=1,string $state='ready')use($p):string{
    pv_push_q($p,"INSERT INTO pv_push_campaigns(title,body,target,state,scheduled_at,created_at) VALUES (?,?,'one',?,DATE_SUB(UTC_TIMESTAMP(),INTERVAL 7 DAY),UTC_TIMESTAMP())",[$title,'test',$state]);
    $id=$p->lastInsertId();
    pv_push_q($p,'INSERT INTO pv_push_inbox(campaign_id,user_id,read_at) VALUES (?,?,?)',[$id,$uid,$readAt]);
    return $id;
};
$oldRead=$insertInbox('expired',gmdate('Y-m-d H:i:s',time()-86400-60));
$recentRead=$insertInbox('recent',gmdate('Y-m-d H:i:s',time()-86300));
$unreadOld=$insertInbox('old unread',null);
$cancelled=$insertInbox('cancelled',null,1,'cancelled');
$other=$insertInbox('other account',null,2);
for($i=0;$i<35;$i++)$insertInbox('page '.$i,null);
$historyCount=(int)$p->query('SELECT COUNT(*) FROM pv_push_inbox')->fetchColumn();
$first=pv_push_inbox_page($p,1);
expect(count($first['items'])===30&&$first['more']&&$first['nextCursor'],'first page cursor');
$second=pv_push_inbox_page($p,1,(int)$first['nextCursor']);
$ids=array_column(array_merge($first['items'],$second['items']),'id');
expect(count($ids)===count(array_unique($ids))&&!$second['more'],'cursor has no duplicates and reaches end');
expect(in_array($recentRead,$ids,true)&&in_array($unreadOld,$ids,true),'recent read and old unread retained');
expect(!in_array($oldRead,$ids,true)&&!in_array($cancelled,$ids,true)&&!in_array($other,$ids,true),'expired, cancelled and other account hidden');
expect((int)$p->query('SELECT COUNT(*) FROM pv_push_inbox')->fetchColumn()===$historyCount,'retention preserves statistics rows');
expect((bool)pv_push_q($p,'SELECT read_at FROM pv_push_inbox WHERE campaign_id=? AND user_id=1',[$oldRead])->fetchColumn(),'expired read timestamp preserved');

foreach(['pv_push_delivery','pv_push_inbox','pv_push_campaigns','pv_push_devices','pv_push_config'] as $table)$p->exec("DROP TABLE $table");
echo "Web Push tests passed, zero network sends\n";
