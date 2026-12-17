<?php
// Persistent customer login. Store only SHA-256 digests, never bearer tokens or passwords.
const PV_REMEMBER_TTL = 400 * 86400;
const PV_REMEMBER_RENEW = 86400;
function pv_remember_name(): string {
    return 'PVREMEMBER'.substr(hash('sha256',realpath(__DIR__)?:__DIR__),0,12);
}
function pv_remember_cookie_token(): ?string {
    $value=$_COOKIE[pv_remember_name()]??null;
    return is_string($value)&&preg_match('/\\A[a-f0-9]{64}\\z/',$value)?$value:null;
}
function pv_remember_cookie(?string $token, int $expires=0): bool {
    $p=session_get_cookie_params();
    $name=pv_remember_name();
    if ($token!==null && !pv_https()) return false;
    $ok=setcookie($name,$token??'',[
        'expires'=>$token===null?time()-3600:$expires,'path'=>$p['path'],
        'secure'=>true,'httponly'=>true,'samesite'=>'Lax'
    ]);
    if ($token===null) unset($_COOKIE[$name]);
    elseif ($ok) $_COOKIE[$name]=$token;
    return $ok;
}
function pv_remember_db(): mysqli {
    static $db=null;
    if ($db!==null) return $db;
    require_once __DIR__.'/pass.php';
    $candidate=mysqli_init();
    if (!$candidate) throw new RuntimeException('Remember DB unavailable');
    mysqli_options($candidate,MYSQLI_OPT_CONNECT_TIMEOUT,5);
    mysqli_options($candidate,MYSQLI_OPT_READ_TIMEOUT,10);
    if (!@mysqli_real_connect($candidate,DB_HOST,DB_USER,DB_PASS,DB_NAME,3306) ||
        !mysqli_set_charset($candidate,'utf8mb4')) throw new RuntimeException('Remember DB unavailable');
    return $db=$candidate;
}
function pv_remember_query(mysqli $db,string $sql,string $types='',...$params): mysqli_stmt {
    $stmt=$db->prepare($sql);
    if (!$stmt) throw new RuntimeException('Remember query unavailable',(int)$db->errno);
    try {
        if ($types!==''&&!$stmt->bind_param($types,...$params)) throw new RuntimeException('Remember bind failed');
        if (!$stmt->execute()) throw new RuntimeException('Remember query failed',(int)$stmt->errno);
        return $stmt;
    } catch (Throwable $e) { $stmt->close(); throw $e; }
}
function pv_remember_install(mysqli $db): void {
    // Use existing table without needing CREATE privilege. First login installs it when permitted.
    try {
        $r=$db->query('SELECT token_hash FROM pv_remember_tokens LIMIT 0');
        if ($r) {$r->free();return;}
    } catch (mysqli_sql_exception $e) {if ($e->getCode()!==1146) throw $e;}
    if (!$db->query("CREATE TABLE IF NOT EXISTS pv_remember_tokens (
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    credential_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    native_verified TINYINT(1) NOT NULL DEFAULT 0,
    expires_at BIGINT UNSIGNED NOT NULL,
    KEY idx_pv_remember_user (user_id),
    KEY idx_pv_remember_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) throw new RuntimeException('Remember migration required');
}
function pv_remember_create(mysqli $db,int $uid,string $verifiedHash,bool $native=false): ?string {
    pv_remember_install($db);
    $token=bin2hex(random_bytes(32));
    $digest=hash('sha256',$token);
    $expiry=time()+PV_REMEMBER_TTL;
    $credential=hash('sha256',$verifiedHash);
    $nativeInt=$native?1:0;
    // The verified password must still be current; never issue a token for an admin.
    $s=pv_remember_query($db,
        "INSERT INTO pv_remember_tokens (token_hash,user_id,credential_hash,native_verified,expires_at)
         SELECT ?,id,?,?,? FROM users WHERE id=? AND role='user' AND BINARY password_hash=BINARY ?",
        'ssiiis',$digest,$credential,$nativeInt,$expiry,$uid,$verifiedHash);
    $created=$s->affected_rows===1;$s->close();
    if (!$created) return null;
    // Bounded cleanup; expiry is enforced even if cleanup has not run.
    try {$s=pv_remember_query($db,'DELETE FROM pv_remember_tokens WHERE expires_at<=? LIMIT 100','i',time());$s->close();}
    catch (Throwable $e) {error_log('Pivland: remember token cleanup unavailable');}
    return $token;
}
function pv_remember_lookup(mysqli $db,string $digest): ?array {
    if (!preg_match('/\\A[a-f0-9]{64}\\z/',$digest)) return null;
    $s=pv_remember_query($db,
        "SELECT t.user_id,u.login,t.native_verified,t.expires_at
         FROM pv_remember_tokens t JOIN users u ON u.id=t.user_id
         WHERE t.token_hash=? AND t.expires_at>? AND u.role='user'
           AND t.credential_hash=SHA2(u.password_hash,256)",
        'si',$digest,time());
    $row=$s->get_result()->fetch_assoc();$s->close();
    return $row?:null;
}
function pv_remember_revoke(mysqli $db,string $digest): void {
    if (!preg_match('/\\A[a-f0-9]{64}\\z/',$digest)) return;
    try {$s=pv_remember_query($db,'DELETE FROM pv_remember_tokens WHERE token_hash=?','s',$digest);$s->close();}
    catch (Throwable $e) {if ((int)$db->errno!==1146 && (int)$e->getCode()!==1146) throw $e;}
}
function pv_remember_revoke_user(mysqli $db,int $uid): void {
    try {$s=pv_remember_query($db,'DELETE FROM pv_remember_tokens WHERE user_id=?','i',$uid);$s->close();}
    catch (Throwable $e) {
        if ((int)$db->errno!==1146 && (int)$e->getCode()!==1146) throw $e;
    }
}
function pv_remember_clear_device(?mysqli $db=null): void {
    $token=pv_remember_cookie_token();
    $hash=$_SESSION['pv_remember_hash']??null;
    // Revoke both the session's credential and the cookie (if distinct).
    $digests=[];
    if (is_string($hash)) $digests[]=$hash;
    if ($token!==null) $digests[]=hash('sha256',$token);
    if ($digests) {
        $db=$db??pv_remember_db();
        foreach (array_unique($digests) as $digest) pv_remember_revoke($db,$digest);
    }
    unset($_SESSION['pv_remember_hash']);
    if ($token!==null||isset($_COOKIE[pv_remember_name()])) pv_remember_cookie(null);
}
function pv_remember_attach(mysqli $db,array $user,string $verifiedHash): void {
    if (($user['role']??'')!=='user'||!pv_https()) return;
    $token=pv_remember_create($db,(int)$user['id'],$verifiedHash,!empty($user['native_password_verified']));
    if ($token===null) return;
    $digest=hash('sha256',$token);
    if (!pv_remember_cookie($token,time()+PV_REMEMBER_TTL)) {pv_remember_revoke($db,$digest);return;}
    $_SESSION['pv_remember_hash']=$digest;
}
function pv_remember_bootstrap(?mysqli $db=null): void {
    if (!pv_https()) return;
    $user=$_SESSION['user']??null;
    if (is_array($user)&&($user['role']??'')==='admin') return;
    $bound=$_SESSION['pv_remember_hash']??null;
    $token=pv_remember_cookie_token();
    if (!is_string($bound)&&($user!==null||$token===null)) return;
    $digest=is_string($bound)?$bound:hash('sha256',$token);
    try {
        $db=$db??pv_remember_db();
        $row=pv_remember_lookup($db,$digest);
    } catch (Throwable $e) {
        // Temporary database outage must not silently authenticate or revoke a valid cookie.
        error_log('Pivland: persistent login validation unavailable');
        http_response_code(503);exit('Сервис временно недоступен.');
    }
    if (!$row || ($user!==null&&(int)$user['id']!==(int)$row['user_id'])) {
        if (is_string($bound)) $_SESSION=[];
        if ($token!==null&&hash_equals($digest,hash('sha256',$token))) pv_remember_cookie(null);
        return;
    }
    if ($user===null) {
        if (!session_regenerate_id(true)) {http_response_code(503);exit('Сервис временно недоступен.');}
        $_SESSION=['user'=>['id'=>(int)$row['user_id'],'login'=>$row['login'],'name'=>$row['login'],'role'=>'user',
            'cabinet_password_verified'=>true,'native_password_verified'=>(bool)$row['native_verified']],
            'pv_auth_v2'=>true,'pv_remember_hash'=>$digest];
    } else {
        $_SESSION['user']['login']=$row['login'];
    }
    // Sliding expiration, renewed at most daily; no password or token in URLs/logs.
    if ($token!==null&&hash_equals($digest,hash('sha256',$token)) &&
        (int)$row['expires_at']<=time()+PV_REMEMBER_TTL-PV_REMEMBER_RENEW) {
        $expiry=time()+PV_REMEMBER_TTL;
        try {
            $s=pv_remember_query($db,'UPDATE pv_remember_tokens SET expires_at=? WHERE token_hash=? AND expires_at>?','isi',$expiry,$digest,time());
            $renewed=$s->affected_rows===1;$s->close();
            if ($renewed) pv_remember_cookie($token,$expiry);
        } catch (Throwable $e) {error_log('Pivland: persistent login renewal unavailable');}
    }
}

// Password hashes are bound into every token, so even if DELETE fails the old token
// cannot authenticate with the changed password. Explicitly delete all existing devices.
function pv_remember_password_changed(mysqli $db,int $uid,string $newHash): void {
    try {pv_remember_revoke_user($db,$uid);}
    catch (Throwable $e) {error_log('Pivland: old credentials token cleanup unavailable');}
    unset($_SESSION['pv_remember_hash']);
    pv_remember_cookie(null);
    if (!session_regenerate_id(true)) {http_response_code(503);exit('Сервис временно недоступен.');}
    try {pv_remember_attach($db,$_SESSION['user']??[],$newHash);}
    catch (Throwable $e) {error_log('Pivland: new persistent login unavailable');}
}
