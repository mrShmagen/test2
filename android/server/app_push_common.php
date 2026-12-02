<?php
// Place beside pass.php in the customer site's directory.
require_once __DIR__.'/pass.php';
function app_push_db(): PDO {
    static $db;
    if(!$db)$db=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    return $db;
}
function app_push_routes(): array {
    return ['home'=>'Главная','catalog'=>'Каталог','shops'=>'Магазины','loyalty'=>'Прогресс и промокоды','drink'=>'Любимый напиток','lottery'=>'Розыгрыш','receipts'=>'Мои баллы','favorites'=>'Избранное','profile'=>'Профиль','security'=>'Безопасность'];
}
function app_push_e($s): string {return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function app_push_session_revoke(): void {
    // Call before destroying the authenticated PHP session on all logout paths.
    if(session_id()==='')return;
    try {
        app_push_db()->prepare('UPDATE app_push_devices SET enabled=0,user_id=NULL,session_hash=NULL WHERE session_hash=?')->execute([hash('sha256',session_id())]);
    }catch(Throwable $e){error_log('App push revoke: '.get_class($e));}
}
function app_push_json(array $data,int $code=200): void {
    http_response_code($code);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
    echo json_encode($data,JSON_UNESCAPED_UNICODE);exit;
}
