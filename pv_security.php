<?php
// Shared security bootstrap; credentials are not stored here.
require_once __DIR__.'/pv_remember.php';
function pv_security_headers(): void {
    ini_set('display_errors','0');
    ini_set('log_errors','1');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}
function pv_https(): bool {
    return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS'])!=='off') || (int)($_SERVER['SERVER_PORT']??0)===443;
}
function pv_session_start(?mysqli $rememberDb=null): void {
    pv_security_headers();
    header('Cache-Control: private, no-store');
    if (session_status()===PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode','1');
        ini_set('session.use_only_cookies','1');
        ini_set('session.use_trans_sid','0');
        $root=realpath($_SERVER['DOCUMENT_ROOT']??'')?:'';
        $dir=realpath(__DIR__)?:__DIR__;
        $path=$root!==''&&($dir===$root||strpos($dir,$root.'/')===0)?rtrim(substr($dir,strlen($root)),'/').'/':'/';
        // Each installation has its own cookie; old unverified sessions cannot migrate.
        session_name('PVSESSID'.substr(hash('sha256',$dir),0,12));
        session_set_cookie_params(['lifetime'=>0,'path'=>$path,'secure'=>pv_https(),'httponly'=>true,'samesite'=>'Lax']);
        if (!session_start()) {http_response_code(503);exit('Сервис временно недоступен.');}
    }
    if (!empty($_SESSION['user']) && empty($_SESSION['pv_auth_v2'])) unset($_SESSION['user']);
    pv_remember_bootstrap($rememberDb);
}
function pv_login_session(array $user, ?mysqli $db=null, ?string $verifiedHash=null): void {
    try {require_once __DIR__.'/push.php';pv_push_revoke_browser();pv_remember_clear_device($db);}
    catch (Throwable $e) {error_log('Pivland: previous login revocation failed');http_response_code(503);exit('Сервис временно недоступен.');}
    if (!session_regenerate_id(true)) {http_response_code(503);exit('Сервис временно недоступен.');}
    $_SESSION=['user'=>$user,'pv_auth_v2'=>true];
    if ($db!==null&&$verifiedHash!==null) {
        try {pv_remember_attach($db,$user,$verifiedHash);}
        catch (Throwable $e) {error_log('Pivland: persistent login unavailable; check token table migration');}
    }
}
function pv_logout(?mysqli $rememberDb=null): void {
    try {require_once __DIR__.'/push.php';pv_push_revoke_browser();pv_remember_clear_device($rememberDb);}
    catch (Throwable $e) {error_log('Pivland: logout revocation failed');http_response_code(503);exit('Сервис временно недоступен.');}
    $_SESSION=[];
    if (session_status()===PHP_SESSION_ACTIVE) {
        $p=session_get_cookie_params();
        setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>$p['path'],'domain'=>$p['domain'],'secure'=>$p['secure'],'httponly'=>true,'samesite'=>'Lax']);
        session_destroy();
    }
}
function pv_same_origin(bool $allowNonBrowser=false): bool {
    $fetch=$_SERVER['HTTP_SEC_FETCH_SITE']??'';
    if ($fetch!=='' && $fetch!=='same-origin') return false;
    $source=$_SERVER['HTTP_ORIGIN']??$_SERVER['HTTP_REFERER']??'';
    if ($source==='') return $fetch==='same-origin'||($allowNonBrowser&&$fetch==='');
    $url=parse_url($source);
    if (!is_array($url)||empty($url['host'])||($url['scheme']??'')!==(pv_https()?'https':'http')) return false;
    $authority=strtolower($url['host'].(isset($url['port'])?':'.$url['port']:''));
    return hash_equals(strtolower((string)($_SERVER['HTTP_HOST']??'')),$authority);
}
function pv_csrf(): string {
    if (empty($_SESSION['pv_csrf'])) $_SESSION['pv_csrf']=bin2hex(random_bytes(32));
    return $_SESSION['pv_csrf'];
}
function pv_csrf_input(): string {
    return '<input type="hidden" name="pv_csrf" value="'.htmlspecialchars(pv_csrf(),ENT_QUOTES,'UTF-8').'">';
}
function pv_csrf_valid(): bool {
    $v=$_POST['pv_csrf']??$_SERVER['HTTP_X_PV_CSRF']??null;
    return is_string($v)&&hash_equals(pv_csrf(),$v);
}
// Shared limiter independent of PHP sessions. Bounded file buckets, private directory.
function pv_rate_limit(string $scope,string $key,int $limit,int $window): bool {
    $dir=rtrim(sys_get_temp_dir(),DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'pv-auth-'.substr(hash('sha256',__DIR__),0,24);
    if (!is_dir($dir)&&!@mkdir($dir,0700)&&!is_dir($dir)) {error_log('Pivland: limiter unavailable');return false;}
    if (is_link($dir)||(fileperms($dir)&0077)!==0) {error_log('Pivland: unsafe limiter permissions');return false;}
    $bucket=$scope.'-'.substr(hash('sha256',$key),0,4);
    $fp=@fopen($dir.'/'.$bucket,'c+');
    if (!$fp) return false;
    try {
        if (!flock($fp,LOCK_EX)) return false;
        $now=time();$data=json_decode(stream_get_contents($fp),true);
        if (!is_array($data)||!isset($data['start'],$data['count'])||$data['start']>$now||$data['start']<=$now-$window) $data=['start'=>$now,'count'=>0];
        if ((int)$data['count']>=$limit) return false;
        $data['count']++;
        $json=json_encode($data);
        rewind($fp);return ftruncate($fp,0)&&fwrite($fp,$json)===strlen($json)&&fflush($fp);
    } finally {flock($fp,LOCK_UN);fclose($fp);}
}
function pv_login_limit(): bool {
    return pv_rate_limit('login',(string)($_SERVER['REMOTE_ADDR']??'unknown'),20,300);
}
// Test new4 only: restore to true before public launch. Card-code and login limits remain active.
const PV_REGISTRATION_LIMIT_ENABLED = false;
// The cookie is only a supplementary anti-abuse signal, not verified identity.
function pv_registration_limit(): bool {
    if (!PV_REGISTRATION_LIMIT_ENABLED) return true;
    $name='PVREG'.substr(hash('sha256',__DIR__),0,12);
    $device=$_COOKIE[$name]??'';
    if (!is_string($device)||!preg_match('/\A[a-f0-9]{64}\z/',$device)) {
        $device=bin2hex(random_bytes(32));
        $p=session_get_cookie_params();
        setcookie($name,$device,['expires'=>time()+86400*30,'path'=>$p['path'],'secure'=>pv_https(),'httponly'=>true,'samesite'=>'Lax']);
        $_COOKIE[$name]=$device;
    }
    return pv_rate_limit('reg-device',$device,3,86400)
        && pv_rate_limit('reg-global','all',100,900);
}
// Registration form tokens are session-bound, bounded and single-use on success.
function pv_registration_start(): array {
    $now=time();
    $forms=(array)($_SESSION['pv_registration_forms']??[]);
    $forms=array_filter($forms,static function($f)use($now){
        return is_array($f)&&isset($f['created'])&&$f['created']>=$now-3600;
    });
    $forms=array_slice($forms,-7,null,true);
    $token=bin2hex(random_bytes(24));
    $forms[$token]=['created'=>$now];
    $_SESSION['pv_registration_forms']=$forms;
    return ['success'=>true,'registration_token'=>$token];
}
function pv_registration_check(array $input): array {
    $token=$input['registration_token']??null;
    $trap=$input['website']??null;
    $answer=$input['captcha_answer']??null;
    $forms=&$_SESSION['pv_registration_forms'];
    if (!is_string($token)||!preg_match('/\A[a-f0-9]{48}\z/',$token)
        ||!is_array($forms)||!isset($forms[$token])||$forms[$token]['created']<time()-3600) {
        return ['success'=>false,'registration_restart'=>true,'message'=>'Обновите проверку и повторите регистрацию.'];
    }
    $form=&$forms[$token];
    $challenge=isset($form['answer']);
    $form['attempts']=(int)($form['attempts']??0)+1;
    $suspicious=!is_string($trap)||$trap!==''||time()-$form['created']<3||$form['attempts']>=3;
    if (!$challenge && !$suspicious) return ['success'=>true];
    if ($challenge && is_string($trap)&&$trap===''&&is_string($answer)
        && preg_match('/\A[0-9]{1,2}\z/',$answer)&&(int)$answer===$form['answer']) {
        $form['verified']=true;
        return ['success'=>true];
    }
    if (!empty($form['verified'])&&is_string($trap)&&$trap==='') return ['success'=>true];
    $a=random_int(1,9);$b=random_int(1,9);
    $form['answer']=$a+$b;
    unset($form['verified']);
    return ['success'=>false,'captcha_required'=>true,'captcha_question'=>$a.' + '.$b.' = ?','message'=>'Пожалуйста, решите простой пример.'];
}
function pv_registration_consume(string $token): void {
    unset($_SESSION['pv_registration_forms'][$token]);
}
function pv_registration_phone($input): ?string {
    if (!is_string($input)||strlen($input)>40||!preg_match('/\A[+0-9 ()-]+\z/',$input)) return null;
    $digits=preg_replace('/[^0-9]/','',$input);
    if (strlen($digits)===10) $digits='7'.$digits;
    elseif (strlen($digits)===11&&$digits[0]==='8') $digits='7'.substr($digits,1);
    if (!preg_match('/\A7[0-9]{10}\z/',$digits)) return null;
    return '+'.$digits;
}
function pv_valid_login_input($login,$password): bool {
    return is_string($login)&&is_string($password)&&trim($login)!==''&&strlen($login)<=200&&$password!==''&&strlen($password)<=1024;
}
function pv_auth_account($db,$login,$password,bool $adminOnly=false, ?string &$verifiedHash=null): ?array {
    $verifiedHash=null;
    if (!pv_valid_login_input($login,$password)) return null;
    $login=trim($login);
    $stmt=mysqli_prepare($db,'SELECT id,login,password_hash,role FROM users WHERE login=?');
    if (!$stmt) return null;
    mysqli_stmt_bind_param($stmt,'s',$login);
    if (!mysqli_stmt_execute($stmt)) {mysqli_stmt_close($stmt);return null;}
    $r=mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));mysqli_stmt_close($stmt);
    $hash=$r['password_hash']??'$2y$10$123456789012345678901uQ5vOG0cDPr5uS7cxJfOlTOs3.xW5z6y';
    $valid=password_verify($password,(string)$hash);
    if (!$r||!$valid||($adminOnly&&$r['role']!=='admin')) return null;
    $verifiedHash=(string)$r['password_hash'];
    return ['id'=>(int)$r['id'],'login'=>$r['login'],'name'=>$r['login'],'role'=>$r['role'],'cabinet_password_verified'=>true];
}

