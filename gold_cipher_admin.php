<?php
if (!function_exists('is_admin') || !is_admin()) { http_response_code(404); exit; }
require_once __DIR__.'/gold_cipher.php';
try {
    $cipherDb=get_db_connection();
    if (isset($_POST['save_gold_cipher'])) {
        $cipherConfig=pv_cipher_config([
            'enabled'=>isset($_POST['cipher_enabled']),
            'start'=>$_POST['cipher_start']??'', 'end'=>$_POST['cipher_end']??'',
            'reward'=>$_POST['cipher_reward']??'', 'seconds'=>$_POST['cipher_seconds']??'',
            'size'=>$_POST['cipher_size']??'', 'attempts'=>$_POST['cipher_attempts']??''
        ]);
        pv_brewery_execute($cipherDb,"INSERT INTO settings (setting_key,setting_value) VALUES ('gold_cipher_config',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)",'s',json_encode($cipherConfig));
        $message='Настройки золотого шифра сохранены.';
    }
    $cipherConfig=pv_cipher_settings($cipherDb);
    pv_cipher_migrate($cipherDb);
    $cipherDay=pv_cipher_window($cipherConfig,time())['day'];
    $cipherStats=pv_brewery_rows($cipherDb,"SELECT COUNT(*) AS players,COALESCE(SUM(attempts),0) AS attempts,COALESCE(SUM(state='won'),0) AS winners,COALESCE(SUM(awarded),0) AS gold FROM gold_cipher_days WHERE game_day=? AND attempts>0",'s',$cipherDay)[0];
    $cipherHistory=pv_brewery_rows($cipherDb,"SELECT game_day,COUNT(*) AS players,SUM(state='won') AS winners,SUM(awarded) AS gold FROM gold_cipher_days WHERE attempts>0 GROUP BY game_day ORDER BY game_day DESC LIMIT 30");
} catch (Throwable $e) {
    $error=$e instanceof InvalidArgumentException?$e->getMessage():'Настройки или статистика шифра временно недоступны.';
    error_log('Gold cipher admin: '.get_class($e));
    try { $cipherConfig=pv_cipher_settings(get_db_connection()); } catch (Throwable $ignored) { $cipherConfig=null; }
}
