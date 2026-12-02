<?php
// Run from CLI via cron. Never expose the private service-account JSON in the document root.
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/app_push_common.php';
function push_b64($s){return rtrim(strtr(base64_encode($s),'+/','-_'),'=');}
function push_request($url,$body,array $headers): array{
    $c=curl_init($url);curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
    $res=curl_exec($c);$status=(int)curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);
    return [$status,is_string($res)?(json_decode($res,true)?:[]):[]];
}
function push_credentials(): array{
    $file=getenv('PIVLAND_FCM_KEY_FILE');if(!$file||!is_readable($file))throw new RuntimeException('FCM credentials not configured');
    $k=json_decode(file_get_contents($file),true);
    if(!is_array($k)||empty($k['client_email'])||empty($k['private_key'])||!preg_match('/\A[a-z0-9\-]+\z/',$k['project_id']??''))throw new RuntimeException('FCM credentials invalid');
    return $k;
}
function push_oauth(array $k): string{
    $now=time();$jwt=push_b64(json_encode(['alg'=>'RS256','typ'=>'JWT'])).'.'.push_b64(json_encode(['iss'=>$k['client_email'],'scope'=>'https://www.googleapis.com/auth/firebase.messaging','aud'=>'https://oauth2.googleapis.com/token','iat'=>$now,'exp'=>$now+3600]));
    if(!openssl_sign($jwt,$sig,$k['private_key'],OPENSSL_ALGO_SHA256))throw new RuntimeException('FCM signature failed');
    [$status,$r]=push_request('https://oauth2.googleapis.com/token',http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$jwt.'.'.push_b64($sig)]),['Content-Type: application/x-www-form-urlencoded']);
    if($status!==200||empty($r['access_token']))throw new RuntimeException('FCM OAuth failed');
    return $r['access_token'];
}
$db=app_push_db();
if(!(int)$db->query("SELECT GET_LOCK('pivland_app_push_worker',0)")->fetchColumn())exit;
try{
    $k=push_credentials();$token=push_oauth($k);
    // A worker interrupted after requesting delivery has unknown status: fail rather than risk duplicate notifications.
    $db->exec("UPDATE app_push_queue SET status='failed',last_error='interrupted' WHERE status='sending' AND changed_at<NOW()-INTERVAL 5 MINUTE");
    $rows=$db->query("SELECT id FROM app_push_queue WHERE status='queued' AND available_at<=NOW() ORDER BY id LIMIT 100")->fetchAll(PDO::FETCH_COLUMN);
    foreach($rows as $id){
        $db->beginTransaction();
        $q=$db->prepare("SELECT q.*,d.fcm_token,d.enabled,d.user_id AS current_user,d.session_hash AS current_session,d.updated_at,c.title,c.body,c.route FROM app_push_queue q JOIN app_push_devices d ON d.id=q.device_id JOIN app_push_campaigns c ON c.id=q.campaign_id WHERE q.id=? AND q.status='queued' FOR UPDATE");$q->execute([$id]);$r=$q->fetch(PDO::FETCH_ASSOC);
        if(!$r){$db->commit();continue;}
        if(!$r['enabled']||(int)$r['user_id']!==(int)$r['current_user']||$r['session_hash']!==$r['current_session']||strtotime($r['updated_at'])<time()-30*86400){
            $db->prepare("UPDATE app_push_queue SET status='skipped' WHERE id=?")->execute([$id]);$db->commit();continue;
        }
        $db->prepare("UPDATE app_push_queue SET status='sending',attempts=attempts+1 WHERE id=?")->execute([$id]);$db->commit();
        $payload=['message'=>['token'=>$r['fcm_token'],'data'=>['title'=>$r['title'],'body'=>$r['body'],'route'=>$r['route']],'android'=>['priority'=>'high','ttl'=>'86400s']]];
        [$status,$res]=push_request('https://fcm.googleapis.com/v1/projects/'.rawurlencode($k['project_id']).'/messages:send',json_encode($payload,JSON_UNESCAPED_UNICODE),['Content-Type: application/json','Authorization: Bearer '.$token]);
        if($status===200){$db->prepare("UPDATE app_push_queue SET status='sent',last_error=NULL WHERE id=?")->execute([$id]);continue;}
        $code='HTTP_'.$status;foreach(($res['error']['details']??[]) as $d)if(($d['errorCode']??'')==='UNREGISTERED')$code='UNREGISTERED';
        if($code==='UNREGISTERED')$db->prepare('UPDATE app_push_devices SET enabled=0 WHERE id=? AND token_hash=?')->execute([$r['device_id'],hash('sha256',$r['fcm_token'])]);
        if(in_array($status,[429,500,502,503,504],true)&&(int)$r['attempts']<3){
            $db->prepare("UPDATE app_push_queue SET status='queued',last_error=?,available_at=NOW()+INTERVAL 5 MINUTE WHERE id=?")->execute([$code,$id]);
        }else $db->prepare("UPDATE app_push_queue SET status='failed',last_error=? WHERE id=?")->execute([$code,$id]);
    }
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();fwrite(STDERR,"Push worker: ".$e->getMessage().PHP_EOL);exit(1);}
finally{$db->query("SELECT RELEASE_LOCK('pivland_app_push_worker')");}
