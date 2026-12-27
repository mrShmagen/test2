<?php
require_once __DIR__.'/push_schema.php';

function pv_push_db(): PDO {
    static $p;
    if(!$p) {
        require_once __DIR__.'/pass.php';
        $p=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
        $p->exec("SET time_zone='+00:00'");
    }
    return $p;
}
function pv_push_q(PDO $p,string $sql,array $args=[]): PDOStatement {
    $q=$p->prepare($sql);$q->execute($args);return $q;
}
function pv_push_config(PDO $p): array {
    try {return $p->query('SELECT * FROM pv_push_config WHERE id=1')->fetch(PDO::FETCH_ASSOC)?:[];}
    catch(PDOException $e) {if(($e->errorInfo[1]??0)===1146)return [];throw $e;}
}
function pv_push_enabled(PDO $p): bool {return !empty(pv_push_config($p)['enabled']);}
function pv_push_e($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function pv_push_cookie_name(): string {return 'PVPUSH'.substr(hash('sha256',__DIR__),0,12);}
function pv_push_device_token(): ?string {
    $v=$_COOKIE[pv_push_cookie_name()]??null;
    return is_string($v)&&preg_match('/\A[a-f0-9]{64}\z/',$v)?$v:null;
}
function pv_push_device_cookie(string $token): void {
    if(!pv_https()||!setcookie(pv_push_cookie_name(),$token,['expires'=>time()+400*86400,
        'path'=>session_get_cookie_params()['path'],'secure'=>true,'httponly'=>true,'samesite'=>'Strict']))
        throw new RuntimeException('Device cookie unavailable');
}
function pv_push_revoke_browser(): void {
    $t=pv_push_device_token();
    if(!$t)return;
    try {pv_push_q(pv_push_db(),'UPDATE pv_push_devices SET active=0 WHERE device_hash=?',[hash('sha256',$t)]);}
    catch(PDOException $e) {if(($e->errorInfo[1]??0)!==1146)throw $e;}
}
function pv_push_b64(string $s,int $length): bool {
    if(!preg_match('/\A[A-Za-z0-9_-]+\z/',$s)) return false;
    $b=base64_decode(strtr($s,'-_','+/'),true);
    return $b!==false&&strlen($b)===$length&&rtrim(strtr(base64_encode($b),'+/','-_'),'=')===$s;
}
function pv_push_endpoint(string $url): bool {
    if(strlen($url)>2048||preg_match('/[^\x21-\x7e]/',$url)||strpos($url,'\\')!==false)return false;
    $u=parse_url($url);
    if(!$u||($u['scheme']??'')!=='https'||isset($u['user'],$u['pass'])||isset($u['user'])||isset($u['pass'])||isset($u['fragment'])||isset($u['port']))return false;
    $h=strtolower($u['host']??'');
    return !empty($u['path'])&&($h==='fcm.googleapis.com'||$h==='updates.push.services.mozilla.com'||$h==='web.push.apple.com'||preg_match('/\A[a-z0-9-]+\.web\.push\.apple\.com\z/',$h));
}
function pv_push_links(): array {return [''=>'Центр уведомлений','cabinet.php?tab=loyalty'=>'Карта и бонусы','cabinet.php?tab=promos'=>'Промокоды','cabinet.php?tab=receipts'=>'Покупки','cabinet.php?tab=team'=>'Реферальная программа','cabinet.php?tab=gold'=>'Золото','index.php'=>'Главная'];}
function pv_push_payload(array $c): string {
    return json_encode(['title'=>!empty($c['preview'])?$c['title']:'Пивляндия',
        'body'=>!empty($c['preview'])?$c['body']:'У вас новое сообщение. Откройте личный кабинет.',
        'id'=>(string)$c['campaign_id']],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}
function pv_push_keys(bool $create=false): ?array {
    if(!defined('PV_PRIVATE_DIR'))return null;
    $file=PV_PRIVATE_DIR.'/webpush-'.substr(hash('sha256',__DIR__),0,16).'.json';
    if(is_link($file))throw new RuntimeException('Unsafe VAPID file');
    if($create&&!is_file($file)) {
        require_once __DIR__.'/push-deps/vendor/autoload.php';
        $keys=\Minishlink\WebPush\VAPID::createVapidKeys();
        $old=umask(0077);
        try {
            $fp=@fopen($file,'x');
            if($fp) {try {if(fwrite($fp,json_encode($keys,JSON_THROW_ON_ERROR))===false)throw new RuntimeException('VAPID write failed');}finally{fclose($fp);}}
        } finally {umask($old);}
    }
    if(!is_file($file))return null;
    if((fileperms($file)&0077)!==0)throw new RuntimeException('Unsafe VAPID permissions');
    $keys=json_decode(file_get_contents($file),true);
    if(!is_array($keys)||!pv_push_b64($keys['publicKey']??'',65)||!pv_push_b64($keys['privateKey']??'',32))throw new RuntimeException('Invalid VAPID keys');
    return $keys;
}
function pv_push_subscribe(PDO $p,int $uid,array $in): void {
    $endpoint=$in['endpoint']??null;$key=$in['keys']['p256dh']??null;$auth=$in['keys']['auth']??null;
    if(!is_string($endpoint)||!pv_push_endpoint($endpoint)||!is_string($key)||!pv_push_b64($key,65)||!is_string($auth)||!pv_push_b64($auth,16))
        throw new InvalidArgumentException('Браузер прислал неподдерживаемую подписку.');
    $token=pv_push_device_token()??bin2hex(random_bytes(32));
    $device=hash('sha256',$token);$hash=hash('sha256',$endpoint);
    $p->beginTransaction();
    try {
        $old=pv_push_q($p,'SELECT id,user_id,device_hash FROM pv_push_devices WHERE endpoint_hash=? FOR UPDATE',[$hash])->fetch(PDO::FETCH_ASSOC);
        if($old&&$old['device_hash']!==$device&&(int)$old['user_id']!==$uid)throw new InvalidArgumentException('Подписка связана с другим аккаунтом. Отключите её и подключите заново.');
        $credential=pv_push_q($p,'SELECT SHA2(password_hash,256) FROM users WHERE id=?',[$uid])->fetchColumn();
        if(!$credential)throw new RuntimeException('Account unavailable');
        pv_push_q($p,'DELETE FROM pv_push_devices WHERE device_hash=? AND endpoint_hash<>?',[$device,$hash]);
        if($old) pv_push_q($p,'UPDATE pv_push_devices SET user_id=?,device_hash=?,endpoint=?,public_key=?,auth_token=?,credential_hash=?,active=1,updated_at=UTC_TIMESTAMP() WHERE id=?',[$uid,$device,$endpoint,$key,$auth,$credential,$old['id']]);
        else pv_push_q($p,'INSERT INTO pv_push_devices(user_id,device_hash,endpoint_hash,endpoint,public_key,auth_token,credential_hash,updated_at) VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP())',[$uid,$device,$hash,$endpoint,$key,$auth,$credential]);
        pv_push_device_cookie($token);
        $p->commit();
    }catch(Throwable $e){$p->rollBack();throw $e;}
}
function pv_push_event(PDO $p,int $uid,string $event,string $reference,string $title,string $body,string $link): void {
    $c=pv_push_config($p);
    if(empty($c['enabled'])||!in_array($event,['receipt','bonus','gold'],true)||empty($c[$event.'_enabled']))return;
    if(!isset(pv_push_links()[$link]))throw new InvalidArgumentException('Invalid link');
    pv_push_q($p,"INSERT IGNORE INTO pv_push_campaigns(title,body,target,target_value,link,scheduled_at,event_key,created_at)
        VALUES (?,?,'one',?,?,UTC_TIMESTAMP(),?,UTC_TIMESTAMP())",
        [$title,$body,(string)$uid,$link,hash('sha256',$event.':'.$uid.':'.$reference)]);
}

/** Customer inbox: preserve historical read_at rows for admin statistics. */
function pv_push_inbox_page(PDO $p,int $uid,?int $before=null,int $page=1): array {
    $args=[$uid];
    $cursor='';
    if($before!==null){$cursor=' AND i.campaign_id<?';$args[]=$before;}
    $offset=$before===null?(max(1,min(1000,$page))-1)*30:0;
    $rows=pv_push_q($p,"SELECT c.id,c.title,c.body,c.link,c.scheduled_at,i.read_at
        FROM pv_push_inbox i JOIN pv_push_campaigns c ON c.id=i.campaign_id
        WHERE i.user_id=? AND c.state='ready' AND (i.read_at IS NULL OR i.read_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY))".$cursor."
        ORDER BY i.campaign_id DESC LIMIT 31 OFFSET ".$offset,$args)->fetchAll(PDO::FETCH_ASSOC);
    $more=count($rows)>30;$rows=array_slice($rows,0,30);
    foreach($rows as &$row)$row['id']=(string)$row['id'];
    unset($row);
    return ['items'=>$rows,'more'=>$more,'nextCursor'=>$more&&$rows?(string)$rows[count($rows)-1]['id']:null];
}
