<?php
require_once __DIR__.'/../pv_security.php';
function check($condition,$name): void {
    if (!$condition) throw new RuntimeException('FAILED: '.$name);
    echo "PASS: ".$name.PHP_EOL;
}
$db=new mysqli('127.0.0.1','root',getenv('PV_CI_DB_PASS'),'pivland_ci',3306);
$db->set_charset('utf8mb4');
$db->query("CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, login VARCHAR(50) UNIQUE, password_hash VARCHAR(255) NOT NULL, role VARCHAR(20) NOT NULL)");
$q=$db->prepare('INSERT INTO users(login,password_hash,role) VALUES(?,?,?)');
foreach ([['customer','sample-pass-001','user'],['administrator','sample-pass-002','admin']] as [$login,$pass,$role]) {
    $hash=password_hash($pass,PASSWORD_DEFAULT);$q->bind_param('sss',$login,$hash,$role);$q->execute();
}
// Run session assertions before output to avoid headers already sent.
$_SERVER['HTTPS']='on';$_SERVER['HTTP_HOST']='app.example.test';$_SERVER['DOCUMENT_ROOT']=dirname(__DIR__);
$_SERVER['HTTP_ORIGIN']='https://app.example.test';$_SERVER['HTTP_SEC_FETCH_SITE']='same-origin';
pv_session_start();
$old=session_id();
$_SESSION['user']=['id'=>1,'role'=>'user'];
pv_session_start();
$legacyCleared=!isset($_SESSION['user']);
$user=pv_auth_account($db,'customer','sample-pass-001');
pv_login_session($user);
$sessionRotated=session_id()!==$old && $_SESSION['pv_auth_v2']===true;
$cookie=session_get_cookie_params();
$token=pv_csrf();$_POST=['pv_csrf'=>$token];$csrfGood=pv_csrf_valid();$_POST=['pv_csrf'=>'incorrect'];$csrfBad=!pv_csrf_valid();
$originGood=pv_same_origin();$_SERVER['HTTP_ORIGIN']='https://evil.example.test';$originBad=!pv_same_origin();unset($_SERVER['HTTP_ORIGIN']);$_SERVER['HTTP_SEC_FETCH_SITE']='cross-site';$fetchBad=!pv_same_origin();
pv_logout();
check($legacyCleared,'old unverified session rejected');
check($sessionRotated,'successful auth rotates session ID');
check($cookie['secure']&&$cookie['httponly']&&$cookie['samesite']==='Lax','secure cookie flags');
check($user['role']==='user'&&$user['id']>0,'customer correct password');
check(pv_auth_account($db,'customer','wrong')===null,'customer incorrect password rejected');
check(pv_auth_account($db,'customer','')===null,'customer empty password rejected');
check(pv_auth_account($db,'missing','sample-pass-001')===null,'unknown account rejected');
check(pv_auth_account($db,'customer','sample-pass-001',true)===null,'customer denied admin login');
check(pv_auth_account($db,'administrator','sample-pass-002',true)['role']==='admin','correct admin password');
check(pv_auth_account($db,["customer"],"x")===null,'invalid types rejected');
check($csrfGood&&$csrfBad,'CSRF token match');
check($originGood&&$originBad&&$fetchBad,'cross-origin browser requests rejected');
check(empty($_SESSION),'logout clears session');
$_SERVER['REMOTE_ADDR']='192.0.2.'.random_int(1,254);
$limiterOk=true;for($i=0;$i<20;$i++) if(!pv_login_limit())$limiterOk=false;
check($limiterOk&&!pv_login_limit(),'IP limiter survives multiple sessions and rejects 21st attempt');

$deviceName='PVREG'.substr(hash('sha256',dirname(__DIR__)),0,12);
$_COOKIE[$deviceName]=bin2hex(random_bytes(32));
$_SERVER['REMOTE_ADDR']='198.51.100.'.random_int(1,254);
$reg1=pv_registration_limit();$reg2=pv_registration_limit();$reg3=pv_registration_limit();
$_SERVER['REMOTE_ADDR']='203.0.113.'.random_int(1,254);
check($reg1&&$reg2&&$reg3&&!pv_registration_limit(),'registration limiter follows browser even if IP changes');
