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
require_once __DIR__.'/../registration_card.php';
require_once __DIR__.'/../registration_consents.php';
require_once __DIR__.'/../loyalty_1c.php';
function checkReg($ok,string $label): void {if (!$ok) throw new RuntimeException($label);echo "PASS $label\n";}
function rejectReg(callable $fn): void {try {$fn();} catch (InvalidArgumentException $e) {return;} throw new RuntimeException('Expected rejection');}
try {
    $root->query("CREATE DATABASE `$site` CHARACTER SET utf8mb4");
    $root->query("CREATE DATABASE `$loyalty` CHARACTER SET utf8mb4");
    $db=new mysqli('127.0.0.1','root',$password,$site,3306);
    $l=loyalty1c_db();
    $db->query("CREATE TABLE users(id INT AUTO_INCREMENT PRIMARY KEY,login VARCHAR(50) UNIQUE,password_hash VARCHAR(255),role VARCHAR(20),registration_phone CHAR(12) UNIQUE,registration_shop_id INT,favorite_shop_id INT) ENGINE=InnoDB");
    $db->query("CREATE TABLE shops(id INT PRIMARY KEY,name VARCHAR(100),guid_1c CHAR(36) UNIQUE) ENGINE=InnoDB");
    $shop='11111111-2222-4333-8444-555555555555';$unknown='22222222-3333-4444-8555-666666666666';
    $db->query("INSERT INTO shops VALUES (1,'Test A','$shop'),(2,'Test B',NULL)");
    $l->exec("CREATE TABLE loyalty_cards_1c(id INT PRIMARY KEY,user_id INT UNIQUE,owner_guid CHAR(36),is_active TINYINT,barcode VARCHAR(40),phone VARCHAR(40),linked_at DATETIME) ENGINE=InnoDB");
    $l->exec("CREATE TABLE loyalty_link_codes(card_id INT PRIMARY KEY,code_hash BINARY(32) UNIQUE,owner_guid CHAR(36),shop_guid CHAR(36),expires_at DATETIME,consumed_at DATETIME) ENGINE=InnoDB");
    $l->exec("CREATE TABLE loyalty_card_reserve(card_id INT PRIMARY KEY,state VARCHAR(16),issued_at DATETIME) ENGINE=InnoDB");
    $l->exec("CREATE TABLE loyalty_link_log(id INT AUTO_INCREMENT PRIMARY KEY,card_id INT,user_id INT,event_type VARCHAR(32),created_at DATETIME) ENGINE=InnoDB");
    $l->exec("INSERT INTO loyalty_cards_1c VALUES(1,NULL,NULL,0,'7823652777700001',NULL,NULL),(2,NULL,NULL,0,'7823652777700002',NULL,NULL)");
    $l->exec("INSERT INTO loyalty_card_reserve VALUES(1,'ready',NULL),(2,'ready',NULL)");
    $q=$l->prepare("INSERT INTO loyalty_link_codes VALUES(?,?, '00000000-0000-0000-0000-000000000000',?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),NULL)");
    $q->execute([1,pv_reg_code_hash('0123'),$shop]);$q->execute([2,pv_reg_code_hash('0234'),$unknown]);
    $pending=['phone'=>'+79780000001','password_hash'=>password_hash('testpass123',PASSWORD_DEFAULT)];
    $docs=pv_consent_current();$accepted=['loyalty'=>true,'personal_data'=>true];$_SESSION=[];
    rejectReg(fn()=>pv_reg_complete($db,$pending,'9999',$docs,$accepted));
    rejectReg(fn()=>pv_reg_complete($db,$pending,'0234',$docs,$accepted));
    checkReg((int)$db->query('SELECT COUNT(*) FROM users')->fetch_row()[0]===0,'wrong code and unknown shop create no user');
    $l->exec("CREATE TRIGGER reject_log BEFORE INSERT ON loyalty_link_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='forced failure'");
    $failed=false;
    try {pv_reg_complete($db,$pending,'0123',$docs,$accepted);} catch (Throwable $e) {$failed=true;}
    checkReg($failed && (int)$db->query('SELECT COUNT(*) FROM users')->fetch_row()[0]===0 && $l->query('SELECT user_id FROM loyalty_cards_1c WHERE id=1')->fetchColumn()===null && $l->query('SELECT consumed_at FROM loyalty_link_codes WHERE card_id=1')->fetchColumn()===null,'cross-schema transaction rolls back card and user on final write failure');
    $l->exec('DROP TRIGGER reject_log');
    $done=pv_reg_complete($db,$pending,'0123',$docs,$accepted);
    $uid=$done['uid'];
    checkReg($uid>0 && (int)$l->query('SELECT user_id FROM loyalty_cards_1c WHERE id=1')->fetchColumn()===$uid,'valid four digit code activates card');
    $row=pv_reg_row($db,'SELECT registration_shop_id,favorite_shop_id FROM users WHERE id=?',[$uid]);
    checkReg((int)$row['registration_shop_id']===1 && (int)$row['favorite_shop_id']===1,'registration GUID sets both shops');
    checkReg((int)$db->query('SELECT COUNT(*) FROM pv_registration_consents')->fetch_row()[0]===2,'two consents stored atomically');
    rejectReg(fn()=>pv_reg_complete($db,['phone'=>'+79780000002','password_hash'=>$pending['password_hash']],'0123',$docs,$accepted));
    pv_reg_write($db,'UPDATE users SET favorite_shop_id=2 WHERE id=?',[$uid]);
    $row=pv_reg_row($db,'SELECT registration_shop_id,favorite_shop_id FROM users WHERE id=?',[$uid]);
    checkReg((int)$row['registration_shop_id']===1 && (int)$row['favorite_shop_id']===2,'favorite change preserves registration shop');
    checkReg((int)$db->query('SELECT COUNT(*) FROM users')->fetch_row()[0]===1,'code cannot be reused');
    $l->exec("UPDATE loyalty_link_codes SET shop_guid='$shop',expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE card_id=2");
    rejectReg(fn()=>pv_reg_complete($db,['phone'=>'+79780000002','password_hash'=>$pending['password_hash']],'0234',$docs,$accepted));
    checkReg((int)$db->query('SELECT COUNT(*) FROM users')->fetch_row()[0]===1,'expired code cannot create user');
    $owner='12345678-2222-4333-8444-555555555555';
    $l->exec("INSERT INTO loyalty_cards_1c VALUES(3,NULL,'$owner',1,'existing-card','+79781111111',NULL)");
    $q=$l->prepare("INSERT INTO loyalty_link_codes VALUES(3,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),NULL)");
    $q->execute([pv_reg_code_hash('0345'),$owner,$shop]);
    $existing=pv_reg_complete($db,['phone'=>'+79780000003','password_hash'=>$pending['password_hash']],'0345',$docs,$accepted);
    checkReg((int)$l->query('SELECT user_id FROM loyalty_cards_1c WHERE id=3')->fetchColumn()===$existing['uid'],'existing card code links without phone binding');

} finally {
    $root->query("DROP DATABASE IF EXISTS `$site`");
    $root->query("DROP DATABASE IF EXISTS `$loyalty`");
}
