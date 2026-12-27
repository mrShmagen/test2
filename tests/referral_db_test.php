<?php
require_once __DIR__.'/../referral.php';
require_once __DIR__.'/../cabinet_access.php';
function check_ref($v,string $s): void {if(!$v)throw new RuntimeException($s); echo "PASS: $s\n";}
$db=new mysqli('127.0.0.1','brewery_test','brewery_test_password','brewery_test');
$db->set_charset('utf8mb4');
$p=new PDO('mysql:host=127.0.0.1;dbname=brewery_test;charset=utf8mb4','brewery_test','brewery_test_password',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$p->exec('CREATE TABLE IF NOT EXISTS settings(setting_key VARCHAR(50) PRIMARY KEY,setting_value VARCHAR(255) NOT NULL) ENGINE=InnoDB');
$p->exec("CREATE TABLE IF NOT EXISTS categories(id INT PRIMARY KEY,name VARCHAR(100)) ENGINE=InnoDB");
$p->exec("CREATE TABLE IF NOT EXISTS users(id INT PRIMARY KEY,role VARCHAR(10)) ENGINE=InnoDB");
$p->exec("INSERT INTO categories(id,name) VALUES(91001,'Draft') ON DUPLICATE KEY UPDATE id=id");
$p->exec("INSERT INTO users(id,role) VALUES(91001,'user'),(91002,'user'),(91003,'user') ON DUPLICATE KEY UPDATE id=id");
pv_ref_migrate($p);pv_ref_migrate($p);
check_ref(!pv_site_feature_enabled($db,'cabinet_referrals_enabled'),'program disabled after migration');
$config=pv_ref_defaults();$config['categories']=[91001];
pv_ref_save($p,$config,true);
pv_ref_join($p,91001);pv_ref_join($p,91001);
$token=pv_ref_query($p,'SELECT invite_code FROM referral_members WHERE user_id=91001')->fetchColumn();
$_SESSION=['pv_ref_invite'=>['code'=>$token,'expires'=>time()+600]];
$db->begin_transaction();check_ref(pv_ref_register($db,91002),'new registrar attached');$db->commit();
check_ref((int)pv_ref_query($p,'SELECT sponsor_id FROM referral_members WHERE user_id=91002')->fetchColumn()===91001,'sponsor saved');
pv_ref_join($p,91002);
check_ref((int)pv_ref_query($p,'SELECT sponsor_id FROM referral_members WHERE user_id=91002')->fetchColumn()===91001,'repeated join cannot reparent');
$db->begin_transaction();check_ref(!pv_ref_register($db,91001),'self-referral rejected');$db->rollback();
$db->begin_transaction();check_ref(pv_ref_register($db,91003),'attach before rollback');$db->rollback();
check_ref(!pv_ref_query($p,'SELECT 1 FROM referral_members WHERE user_id=91003')->fetchColumn(),'registration rollback also removes edge');
pv_ref_save($p,$config,false);
$db->begin_transaction();check_ref(!pv_ref_register($db,91003),'stale invite rejected when disabled');$db->commit();
check_ref((int)$p->query('SELECT COUNT(*) FROM referral_intervals WHERE ended_at IS NULL')->fetchColumn()===0,'disable closes active interval');
$config['personal']=2000;$effective=pv_ref_save($p,$config,false);
$month=substr(pv_ref_now(),0,7).'-01';
check_ref(pv_ref_config_for($p,$month)['personal']===1500,'current tariff remains frozen');
check_ref($effective===pv_ref_next_month($month)&&pv_ref_config_for($p,$effective)['personal']===2000,'new tariff effective next month');
// Disposable exchange fixtures for a closed month; exercise the real report and
// the idempotent manual transfer journal (no production card balance writes).
$old=(new DateTimeImmutable($month))->modify('-1 month')->format('Y-m-d');
$oldEnd=pv_ref_next_month($old);
$oldConfig=pv_ref_defaults();$oldConfig['categories']=[91001];
pv_ref_query($p,'INSERT INTO referral_configs(effective_month,config_json) VALUES (?,?)',[$old,json_encode($oldConfig)]);
pv_ref_query($p,'INSERT INTO referral_intervals(started_at,ended_at) VALUES (?,?)',[$old.' 00:00:00',$oldEnd.' 00:00:00']);
pv_ref_query($p,'UPDATE referral_members SET joined_at=? WHERE user_id IN (91001,91002)',[$old.' 00:00:00']);
$p->exec('CREATE TABLE products(id INT PRIMARY KEY,sku VARCHAR(50),category_id INT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$p->exec("INSERT INTO products VALUES(1,'draft',91001)");
$p->exec('CREATE TABLE loyalty_cards_1c(user_id INT,card_guid VARCHAR(36),owner_guid VARCHAR(36),is_active TINYINT,linked_at DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$p->exec('CREATE TABLE loyalty_receipts(receipt_guid VARCHAR(36) PRIMARY KEY,card_guid VARCHAR(36),owner_guid VARCHAR(36),receipt_date DATETIME,total_amount DECIMAL(15,2),bonus_spent DECIMAL(15,2),tobacco_amount DECIMAL(15,2),is_return TINYINT,is_cancelled TINYINT,lottery_items_json TEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
foreach([91001=>2000,91002=>4000] as $id=>$amount){
    pv_ref_query($p,'INSERT INTO loyalty_cards_1c VALUES(?,?,?,?,?)',[$id,'card'.$id,'owner'.$id,1,$old.' 00:00:00']);
    pv_ref_query($p,'INSERT INTO loyalty_receipts VALUES(?,?,?,?,?,?,?,?,?,?)',['receipt'.$id,'card'.$id,'owner'.$id,$old.' 12:00:00',$amount,0,0,0,0,json_encode([['code'=>'draft','quantity'=>1,'line_amount'=>$amount]])]);
}
$report=pv_ref_report($p,$p,$old);
check_ref($report['excluded']===0&&$report['members'][91001]['bonus']===12000,'closed month actual receipt report');
pv_ref_transfer($p,$p,$old,91001,12000,'TEST-1',999);
pv_ref_transfer($p,$p,$old,91001,12000,'TEST-1',999);
check_ref((int)$p->query('SELECT COUNT(*) FROM referral_transfers')->fetchColumn()===1,'same external operation is idempotent');
$p->exec("UPDATE loyalty_receipts SET is_cancelled=1 WHERE receipt_guid='receipt91002'");
$report=pv_ref_report($p,$p,$old);
check_ref($report['members'][91001]['bonus']===0&&$report['transfers'][91001]===12000,'cancelled receipt creates a correction');
pv_ref_transfer($p,$p,$old,91001,-12000,'TEST-2',999);
check_ref((int)$p->query('SELECT SUM(amount_cents) FROM referral_transfers')->fetchColumn()===0,'negative correction recorded once');
