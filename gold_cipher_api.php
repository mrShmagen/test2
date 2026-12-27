<?php
if (!function_exists('send_json_response')) { http_response_code(404); exit; }
// Included only from the main API router.
require_once __DIR__.'/gold_cipher.php';
try {
    $db=get_db_connection();
    $config=pv_cipher_settings($db);
    $config['enabled']=$config['enabled'] && pv_site_feature_enabled($db,'cabinet_economy_enabled');
    $user=$_SESSION['user']??null;
    $uid=(int)($user['id']??0);
    $allowed=$uid>0 && pv_cabinet_allowed($db,$user);
    $method=$_SERVER['REQUEST_METHOD'];
    if ($method==='GET') {
        $now=time(); $window=pv_cipher_window($config,$now); $row=null;
        if ($config['enabled'] && $allowed) {
            pv_cipher_migrate($db);
            $row=pv_cipher_read($db,$uid,$window['day']);
        }
        $state=pv_cipher_state($config,$window,$row,$now,$allowed);
    } elseif ($method==='POST') {
        if (!$allowed || !$config['enabled'] || !pv_csrf_valid()) send_json_response(['success'=>false,'message'=>'Войдите в кабинет и обновите страницу.'],403);
        if (!pv_rate_limit('gold-cipher',(string)$uid,30,60)) send_json_response(['success'=>false,'message'=>'Слишком много запросов.'],429);
        $input=json_decode(file_get_contents('php://input',false,null,0,16385),true);
        if (!is_array($input) || !is_string($input['action']??null)) send_json_response(['success'=>false,'message'=>'Некорректный запрос.'],400);
        pv_cipher_migrate($db);
        $state=pv_cipher_play($db,$uid,$config,$input['action'],$input);
        if (($state['state']??'')==='won') try {
            require_once __DIR__.'/push.php';
            pv_push_event(pv_push_db(),$uid,'gold',(string)pv_cipher_window($config,time())['day'],'Золотой шифр разгадан','Награда за испытание зачислена.','cabinet.php?tab=gold');
        } catch(Throwable $e) {error_log('Web Push gold event: '.get_class($e));}
    } else send_json_response(['success'=>false,'message'=>'Метод недоступен.'],405);
    if ($state['state']==='login' && $uid>0) $state['state']='blocked';
    $state['csrf']=pv_csrf();
    if ($state['state']==='won' && $allowed) {
        $state['balance']=(string)(pv_brewery_rows($db,'SELECT balance FROM user_gold_coins WHERE user_id=?','i',$uid)[0]['balance']??'0');
    }
    send_json_response(['success'=>true,'game'=>$state]);
} catch (InvalidArgumentException $e) {
    send_json_response(['success'=>false,'message'=>$e->getMessage()],400);
} catch (Throwable $e) {
    error_log('Pivland gold cipher: '.get_class($e));
    send_json_response(['success'=>false,'message'=>'Испытание временно недоступно.'],503);
}

