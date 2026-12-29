<?php
declare(strict_types=1);
// Only CI: two temporary schemas on the MySQL 5.7 test service. Never uses pass.php.
$password=getenv('PV_REG_TEST_DB_PASSWORD');
if (!$password) throw new RuntimeException('Dedicated CI database credentials required');
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$root=new mysqli('127.0.0.1','root',$password,'',3306);
$suffix=bin2hex(random_bytes(5));
$site='pv_reg_site_'.$suffix;$loyalty='pv_reg_loyalty_'.$suffix;
define('LOYALTY_DB_NAME',$loyalty);define('LOYALTY_DB_HOST','127.0.0.1');
define('LOYALTY_DB_USER','root');define('LOYALTY_DB_PASS',$password);
define('LOYALTY_LINK_PEPPER',str_repeat('t',40));
define('DB_NAME',$site);define('DB_HOST','127.0.0.1');define('DB_USER','root');define('DB_PASS',$password);
require_once __DIR__.'/../registration_card.php';
require_once __DIR__.'/../registration_consents.php';
require_once __DIR__.'/../loyalty_1c.php';
function checkReg($ok,string $label): void {if (!$ok) throw new RuntimeException($label);echo "PASS $label\n";}
function rejectReg(callable $fn): void {try {$fn();} catch (InvalidArgumentException $e) {return;} throw new RuntimeException('Expected rejection');}
require_once __DIR__.'/../pv_security.php';
$regLimitOk=true;
for ($i=0;$i<105;$i++) if (!pv_registration_limit()) $regLimitOk=false;
checkReg($regLimitOk,'test registration form is not throttled');
try {
    $root->query("CREATE DATABASE `$site` CHARACTER SET utf8mb4");
    $root->query("CREATE DATABASE `$loyalty` CHARACTER SET utf8mb4");
    $db=new mysqli('127.0.0.1','root',$password,$site,3306);
    $db->set_charset('utf8mb4');
    $l=loyalty1c_db();
    $db->query("CREATE TABLE users(id INT AUTO_INCREMENT PRIMARY KEY,login VARCHAR(50) UNIQUE,password_hash VARCHAR(255),role VARCHAR(20),registration_phone CHAR(12) UNIQUE,registration_shop_id INT,favorite_shop_id INT,name VARCHAR(100) NULL) ENGINE=InnoDB");
    $db->query("CREATE TABLE shops(id INT PRIMARY KEY,name VARCHAR(100),guid_1c CHAR(36) UNIQUE) ENGINE=InnoDB");
    $shop='11111111-2222-4333-8444-555555555555';$unknown='22222222-3333-4444-8555-666666666666';
    $db->query("INSERT INTO shops VALUES (1,'Test A','$shop'),(2,'Test B',NULL)");
    $l->exec("CREATE TABLE loyalty_cards_1c(id INT PRIMARY KEY,user_id INT UNIQUE,owner_guid CHAR(36),is_active TINYINT,barcode VARCHAR(40),phone VARCHAR(40),linked_at DATETIME,cashback_percent DECIMAL(5,2),bonus_balance DECIMAL(15,2)) ENGINE=InnoDB");
    $l->exec("CREATE TABLE loyalty_link_codes(card_id INT PRIMARY KEY,code_hash BINARY(32) UNIQUE,owner_guid CHAR(36),shop_guid CHAR(36),expires_at DATETIME,consumed_at DATETIME) ENGINE=InnoDB");
    $l->exec("CREATE TABLE loyalty_card_reserve(card_id INT PRIMARY KEY,state VARCHAR(16),issued_at DATETIME) ENGINE=InnoDB");
    $l->exec("CREATE TABLE loyalty_link_log(id INT AUTO_INCREMENT PRIMARY KEY,card_id INT,user_id INT,event_type VARCHAR(32),created_at DATETIME) ENGINE=InnoDB");
    $l->exec("INSERT INTO loyalty_cards_1c VALUES(1,NULL,NULL,0,'7823652777700001',NULL,NULL,NULL,NULL),(2,NULL,NULL,0,'7823652777700002',NULL,NULL,NULL,NULL)");
    $l->exec("INSERT INTO loyalty_card_reserve VALUES(1,'ready',NULL),(2,'ready',NULL)");
    $q=$l->prepare("INSERT INTO loyalty_link_codes VALUES(?,?, '00000000-0000-0000-0000-000000000000',?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),NULL)");
    $q->execute([1,pv_reg_code_hash('0123'),$shop]);$q->execute([2,pv_reg_code_hash('0234'),$unknown]);
    $pending=['phone'=>'+79780000001','password_hash'=>password_hash(pv_reg_password('123456'),PASSWORD_DEFAULT),'birth_date'=>'1990-05-20','name'=>'Иван','gender'=>'male'];
    $docs=pv_consent_current();$accepted=['loyalty'=>true,'personal_data'=>true];$_SESSION=[];
    $today=new DateTimeImmutable('2026-12-29',new DateTimeZone('Europe/Simferopol'));
    checkReg(pv_reg_birth_date('2008-12-29',$today)==='2008-12-29','exact 18th birthday accepted');
    foreach ([null,'','2008-12-30','2027-01-01','2000-02-30','2001-2-03','1899-12-31',[]] as $bad) rejectReg(fn()=>pv_reg_birth_date($bad,$today));
    checkReg(pv_reg_birth_max(new DateTimeImmutable('2024-02-29'))==='2006-02-28','leap day boundary');
    foreach (['123456','abcdef','абвгде','!@#$%^','😀😀😀😀😀😀',' 1234 '] as $pass)
        checkReg(pv_reg_password($pass)===$pass,'six character password accepted without composition rules');
    foreach (['12345','абвгд','😀😀😀',str_repeat('a',73),"12345\0",null,[]] as $bad) rejectReg(fn()=>pv_reg_password($bad));
    checkReg(pv_reg_identity(['name'=>' Анна-Мария ','gender'=>'female'])===['name'=>'Анна-Мария','gender'=>'female'],'identity validated and normalized');
    foreach ([['name'=>'','gender'=>'female'],['name'=>'Иван'],['name'=>'Иван','gender'=>'other'],['name'=>str_repeat('я',101),'gender'=>'male']] as $bad)
        rejectReg(fn()=>pv_reg_identity($bad));
    rejectReg(fn()=>pv_reg_complete($db,array_replace($pending,['name'=>'']),'0123',$docs,$accepted));
    rejectReg(fn()=>pv_reg_complete($db,array_replace($pending,['gender'=>null]),'0123',$docs,$accepted));
    rejectReg(fn()=>pv_reg_complete($db,array_replace($pending,['birth_date'=>'2099-01-01']),'0123',$docs,$accepted));
    rejectReg(fn()=>pv_reg_complete($db,$pending,'9999',$docs,$accepted));
    rejectReg(fn()=>pv_reg_complete($db,$pending,'0234',$docs,$accepted));
    checkReg((int)$db->query('SELECT COUNT(*) FROM users')->fetch_row()[0]===0,'wrong code and unknown shop create no user');
    $l->exec("CREATE TRIGGER reject_log BEFORE INSERT ON loyalty_link_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='forced failure'");
    $failed=false;
    try {pv_reg_complete($db,$pending,'0123',$docs,$accepted);} catch (Throwable $e) {$failed=true;}
    checkReg($failed && (int)$db->query('SELECT COUNT(*) FROM users')->fetch_row()[0]===0 && $l->query('SELECT user_id FROM loyalty_cards_1c WHERE id=1')->fetchColumn()===null && $l->query('SELECT consumed_at FROM loyalty_link_codes WHERE card_id=1')->fetchColumn()===null,'cross-schema transaction rolls back card and user on final write failure');
    $initial=$l->query('SELECT cashback_percent,bonus_balance FROM loyalty_cards_1c WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    checkReg($initial['cashback_percent']===null && $initial['bonus_balance']===null,'card wallet defaults roll back with failed registration');
    $l->exec('DROP TRIGGER reject_log');
    $done=pv_reg_complete($db,$pending,'0123',$docs,$accepted);
    $uid=$done['uid'];
    checkReg($uid>0 && (int)$l->query('SELECT user_id FROM loyalty_cards_1c WHERE id=1')->fetchColumn()===$uid,'valid four digit code activates card');
    $initial=$l->query('SELECT cashback_percent,bonus_balance FROM loyalty_cards_1c WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    checkReg((float)$initial['cashback_percent']===1.0 && $initial['bonus_balance']!==null && (float)$initial['bonus_balance']===0.0,'new card starts at 1 percent and zero bonus balance');
    $row=pv_reg_row($db,'SELECT registration_shop_id,favorite_shop_id FROM users WHERE id=?',[$uid]);
    checkReg((int)$row['registration_shop_id']===1 && (int)$row['favorite_shop_id']===1,'registration GUID sets both shops');
    checkReg(pv_reg_row($db,'SELECT birth_date FROM users WHERE id=?',[$uid])['birth_date']==='1990-05-20','DOB persisted in site schema (exchange has no DOB column)');
    $person=pv_reg_row($db,'SELECT name,gender,password_hash FROM users WHERE id=?',[$uid]);
    checkReg($person['name']==='Иван'&&$person['gender']==='male'&&password_verify('123456',$person['password_hash']),'name, gender and six-character password saved in site only');
    checkReg((int)$db->query('SELECT COUNT(*) FROM pv_registration_consents')->fetch_row()[0]===2,'two consents stored atomically');
    rejectReg(fn()=>pv_reg_complete($db,['phone'=>'+79780000002','password_hash'=>$pending['password_hash'],'birth_date'=>'1990-05-20','name'=>'Анна','gender'=>'female'],'0123',$docs,$accepted));
    pv_reg_write($db,'UPDATE users SET favorite_shop_id=2 WHERE id=?',[$uid]);
    $row=pv_reg_row($db,'SELECT registration_shop_id,favorite_shop_id FROM users WHERE id=?',[$uid]);
    checkReg((int)$row['registration_shop_id']===1 && (int)$row['favorite_shop_id']===2,'favorite change preserves registration shop');
    checkReg((int)$db->query('SELECT COUNT(*) FROM users')->fetch_row()[0]===1,'code cannot be reused');
    $l->exec("UPDATE loyalty_link_codes SET shop_guid='$shop',expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE card_id=2");
    rejectReg(fn()=>pv_reg_complete($db,['phone'=>'+79780000002','password_hash'=>$pending['password_hash'],'birth_date'=>'1990-05-20','name'=>'Анна','gender'=>'female'],'0234',$docs,$accepted));
    checkReg((int)$db->query('SELECT COUNT(*) FROM users')->fetch_row()[0]===1,'expired code cannot create user');
    $owner='12345678-2222-4333-8444-555555555555';
    $l->exec("INSERT INTO loyalty_cards_1c VALUES(3,NULL,'$owner',1,'existing-card','+79781111111',NULL,4,125.50)");
    $q=$l->prepare("INSERT INTO loyalty_link_codes VALUES(3,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),NULL)");
    $q->execute([pv_reg_code_hash('0345'),$owner,$shop]);
    $existing=pv_reg_complete($db,['phone'=>'+79780000003','password_hash'=>$pending['password_hash'],'birth_date'=>'1990-05-20','name'=>'Анна','gender'=>'female'],'0345',$docs,$accepted);
    checkReg((int)$l->query('SELECT user_id FROM loyalty_cards_1c WHERE id=3')->fetchColumn()===$existing['uid'],'existing card code links without phone binding');
    $initial=$l->query('SELECT cashback_percent,bonus_balance FROM loyalty_cards_1c WHERE id=3')->fetch(PDO::FETCH_ASSOC);
    checkReg((float)$initial['cashback_percent']===4.0 && (float)$initial['bonus_balance']===125.50,'existing card cashback and balance are preserved');

    // Card export fields and receipts, including several deliberately unsafe matches.
    $l->exec("ALTER TABLE loyalty_cards_1c ADD card_guid CHAR(36), ADD card_number VARCHAR(50), ADD last_name VARCHAR(100), ADD first_name VARCHAR(100), ADD middle_name VARCHAR(100), ADD birth_date DATE, ADD updated_at DATETIME");
    $cardGuid='11111111-1111-4111-8111-111111111111';$otherGuid='33333333-3333-4333-8333-333333333333';
    require_once __DIR__.'/../lottery.php';
    require_once __DIR__.'/../profile_requests.php';
    [$from,$to]=lottery_receipt_bounds(lottery_today());
    $yesterday=substr($from,0,10);
    $l->exec("UPDATE loyalty_cards_1c SET card_guid='$cardGuid',linked_at='$yesterday 09:00:00',cashback_percent=1,bonus_balance=98.40 WHERE id=1");
    $l->exec("UPDATE loyalty_cards_1c SET card_guid='$otherGuid',birth_date='1980-01-01' WHERE id=3");
    $l->exec("CREATE TABLE loyalty_receipts(id INT PRIMARY KEY,card_guid CHAR(36),owner_guid CHAR(36),receipt_date DATETIME,eligible_amount DECIMAL(12,2),is_return TINYINT,is_cancelled TINYINT,lottery_items_json JSON) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $rq=$l->prepare("INSERT INTO loyalty_receipts VALUES(?,?,?,?,?,?,?,?)");
    $items=json_encode([['code'=>'test-beer','quantity'=>3]]);
    $rq->execute([1,$cardGuid,null,"$yesterday 13:00:00",9840,0,0,$items]);
    $rq->execute([2,$cardGuid,null,"$yesterday 11:00:00",5000,0,0,$items]); // pre-link
    $rq->execute([3,$cardGuid,$owner,"$yesterday 14:00:00",5000,0,0,$items]); // other owner
    $rq->execute([4,$otherGuid,null,"$yesterday 14:00:00",5000,0,0,$items]); // other card
    $rq->execute([5,$cardGuid,null,"$yesterday 14:00:00",5000,0,1,$items]); // cancelled
    $rq->execute([6,$cardGuid,null,"$yesterday 15:00:00",5000,1,0,$items]); // return
    $rq->execute([7,$otherGuid,$owner,"$yesterday 16:00:00",1000,0,0,$items]);
    $card=lottery_card($uid);
    checkReg($card&&lottery_adult($card)&&lottery_identity($card)===$cardGuid,'ownerless active card uses site DOB and unique card GUID');
    $receipts=lottery_receipts($card,['step_amount'=>500],lottery_today());
    checkReg($receipts['units']===19&&(float)$receipts['amount']===9840.0,'9840 receipt yields 19 attempts; pre-link, foreign, cancelled, returns excluded');
    checkReg(lottery_boost_total($card,['boost_enabled'=>1,'boost_codes'=>'test-beer'],lottery_today(),500)===3,'boost uses exactly the same receipt scope');
    $owned=lottery_card($existing['uid']);
    checkReg($owned&&lottery_identity($owned)===$owner&&lottery_receipts($owned,['step_amount'=>500],lottery_today())['units']===2,'legacy owner match remains functional');
    $history=profile_query($l,"SELECT r.id FROM loyalty_receipts r JOIN loyalty_cards_1c c ON ".loyalty1c_receipt_join()." WHERE c.user_id=? AND c.is_active=1 AND r.is_cancelled=0 ORDER BY r.id",[$uid])->fetchAll(PDO::FETCH_COLUMN);
    checkReg(array_map('intval',$history)===[1,6],'history includes own sale and return only');
    checkReg((float)loyalty1c_card($uid)['bonus_balance']===98.4,'ownerless card exposes its actual exported bonus balance');
    $l->exec(file_get_contents(__DIR__.'/../profile_requests_install.sql'));
    profile_site_schema(profile_site_db());
    checkReg(array_keys(profile_customer_fields())===['first_name','phone','birth_date'],'customer profile exposes only name, phone and DOB');
    checkReg(array_keys(profile_fields())===['last_name','first_name','middle_name','phone','birth_date'],'full legacy and admin profile fields retained');
    $l->exec("UPDATE loyalty_cards_1c SET last_name='StoredSurname',middle_name='StoredPatronymic' WHERE id=1");
    $_POST=['profile_csrf'=>profile_csrf(),'first_name'=>'User','phone'=>'+79780000001','birth_date'=>'1991-05-20'];
    profile_submit($uid);
    $req=profile_latest($uid);
    checkReg($req['request_source']==='site'&&$req['status']==='pending'&&$req['owner_guid']===null,'ownerless profile submits site-only request');
    $oldData=json_decode($req['old_data'],true,512,JSON_THROW_ON_ERROR);
    $newData=json_decode($req['new_data'],true,512,JSON_THROW_ON_ERROR);
    checkReg($oldData['last_name']==='StoredSurname'&&$newData['last_name']===$oldData['last_name']&&$newData['middle_name']===$oldData['middle_name']&&$newData['middle_name']==='StoredPatronymic','omitted hidden names retained in request');
    checkReg((int)$l->query('SELECT COUNT(*) FROM loyalty_profile_requests')->fetchColumn()===0,'no personal data sent to exchange request table');
    $_POST=['profile_csrf'=>profile_csrf(),'profile_request_id'=>$req['id'],'profile_source'=>'site','profile_decision'=>'approved'];
    profile_decide(999);
    $user=pv_reg_row($db,'SELECT * FROM users WHERE id=?',[$uid]);
    $display=profile_display($uid,loyalty1c_card($uid),$user);
    checkReg($display['first_name']==='User'&&$display['birth_date']==='1991-05-20'&&$user['birth_date']==='1991-05-20'&&profile_latest($uid)['status']==='applied','admin approval updates site-only personal data');
    checkReg($display['last_name']==='StoredSurname'&&$display['middle_name']==='StoredPatronymic','approval preserves stored hidden names');
    checkReg($l->query('SELECT birth_date FROM loyalty_cards_1c WHERE id=1')->fetchColumn()===null,'1C DOB remains unchanged');
    // Named card: even old clients or crafted POSTs cannot replace hidden names.
    $l->exec("UPDATE loyalty_cards_1c SET last_name='LegacySurname',first_name='LegacyName',middle_name='LegacyPatronymic' WHERE id=3");
    $_POST=['profile_csrf'=>profile_csrf(),'first_name'=>'UpdatedName','phone'=>'+79781111111','birth_date'=>'1990-05-20','last_name'=>'Tampered','middle_name'=>'Tampered'];
    profile_submit($existing['uid']);
    $namedReq=profile_latest($existing['uid']);
    $namedData=json_decode($namedReq['new_data'],true,512,JSON_THROW_ON_ERROR);
    checkReg($namedData['last_name']==='LegacySurname'&&$namedData['middle_name']==='LegacyPatronymic'&&$namedData['first_name']==='UpdatedName','named card request ignores posted hidden names');
    $_POST=['profile_csrf'=>profile_csrf(),'profile_request_id'=>$namedReq['id'],'profile_source'=>'site','profile_decision'=>'approved'];
    profile_decide(999);
    checkReg(profile_latest($existing['uid'])['status']==='approved','named card still waits for exported change');
    $l->exec("UPDATE loyalty_cards_1c SET first_name='UpdatedName' WHERE id=3");
    profile_reconcile();
    checkReg(profile_latest($existing['uid'])['status']==='applied','named card reconciliation preserves legacy workflow');
    // Earlier test accounts can enter a missing date once without admin approval.
    $db->query("UPDATE users SET birth_date=NULL WHERE id=$uid");
    $_POST=['profile_csrf'=>profile_csrf(),'birth_date'=>'1990-05-20'];
    profile_save_missing_birth($uid);
    checkReg(lottery_adult(lottery_card($uid)),'older account can supply a missing DOB');
    $repeated=false;
    try {profile_save_missing_birth($uid);} catch (RuntimeException $e) {$repeated=true;}
    checkReg($repeated,'initial DOB cannot be overwritten without a request');
} finally {
    $root->query("DROP DATABASE IF EXISTS `$site`");
    $root->query("DROP DATABASE IF EXISTS `$loyalty`");
}
