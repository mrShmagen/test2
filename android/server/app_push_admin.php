<?php
if(session_status()===PHP_SESSION_NONE)session_start();
require_once __DIR__.'/app_push_common.php';
$uid=(int)($_SESSION['user']['id']??0);
if(!$uid||($_SESSION['user']['role']??'')!=='admin'){http_response_code(403);exit('Доступ запрещён');}
header('Cache-Control: no-store');
if(empty($_SESSION['app_push_csrf']))$_SESSION['app_push_csrf']=bin2hex(random_bytes(32));
$msg='';$err='';$routes=app_push_routes();
try{
    $db=app_push_db();
    $u=$db->prepare('SELECT role FROM users WHERE id=?');$u->execute([$uid]);if($u->fetchColumn()!=='admin'){http_response_code(403);exit('Доступ запрещён');}
    if($_SERVER['REQUEST_METHOD']==='POST'){
        $csrf=$_POST['csrf']??null;
        if(!is_string($csrf)||!hash_equals($_SESSION['app_push_csrf'],$csrf))throw new RuntimeException('Обновите страницу.');
        $title=trim((string)($_POST['title']??''));$body=trim((string)($_POST['body']??''));$route=(string)($_POST['route']??'home');
        $aud=(string)($_POST['audience']??'');$raw=trim((string)($_POST['user_ids']??''));
        if(!isset($routes[$route])||$title===''||$body===''||mb_strlen($title)>100||mb_strlen($body)>300||!in_array($aud,['all','selected'],true))throw new RuntimeException('Проверьте параметры уведомления.');
        $ids=[];
        if($aud==='selected'){
            foreach(preg_split('/[\s,;]+/',$raw,-1,PREG_SPLIT_NO_EMPTY) as $v){if(!ctype_digit($v)||(int)$v<1||strlen($v)>10)throw new RuntimeException('Некорректный ID.');$ids[]=(int)$v;}
            $ids=array_values(array_unique($ids));if(!$ids||count($ids)>1000)throw new RuntimeException('Укажите от 1 до 1000 ID.');
        }
        $db->beginTransaction();
        $db->prepare('INSERT INTO app_push_campaigns(created_by,title,body,route,audience) VALUES(?,?,?,?,?)')->execute([$uid,$title,$body,$route,$aud==='all'?'all':'selected: '.count($ids)]);
        $campaign=$db->lastInsertId();
        $sql="INSERT INTO app_push_queue(campaign_id,device_id,user_id,session_hash) SELECT ?,d.id,d.user_id,d.session_hash FROM app_push_devices d JOIN users u ON u.id=d.user_id WHERE d.enabled=1 AND d.session_hash IS NOT NULL AND d.updated_at>=NOW()-INTERVAL 30 DAY";
        $params=[$campaign];if($ids){$sql.=' AND d.user_id IN ('.implode(',',array_fill(0,count($ids),'?')).')';$params=array_merge($params,$ids);}
        $q=$db->prepare($sql);$q->execute($params);$n=$q->rowCount();$db->commit();
        $_SESSION['app_push_flash']="Поставлено в очередь: $n устройств.";
        header('Location: app_push_admin.php',true,303);exit;
    }
    $msg=(string)($_SESSION['app_push_flash']??'');unset($_SESSION['app_push_flash']);
    $devices=$db->query("SELECT COUNT(*) FROM app_push_devices WHERE enabled=1 AND updated_at>=NOW()-INTERVAL 30 DAY")->fetchColumn();
    $rows=$db->query("SELECT c.id,c.title,c.created_at,COUNT(q.id) total,COALESCE(SUM(q.status='sent'),0) sent,COALESCE(SUM(q.status IN('queued','sending')),0) waiting,COALESCE(SUM(q.status='failed'),0) failed,COALESCE(SUM(q.status='skipped'),0) skipped FROM app_push_campaigns c LEFT JOIN app_push_queue q ON q.campaign_id=c.id GROUP BY c.id,c.title,c.created_at ORDER BY c.id DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
}catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();$err=$e instanceof RuntimeException&&!($e instanceof PDOException)?$e->getMessage():'Не удалось загрузить уведомления. Проверьте установку SQL.';$devices=0;$rows=[];}
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Уведомления приложения</title><style>
*{box-sizing:border-box}body{background:#151b25;color:#edf0f5;font:15px system-ui;margin:0;padding:20px}main{max-width:900px;margin:auto}a{color:#e5b34d}section{border:1px solid #394658;background:#202936;border-radius:16px;padding:18px;margin:16px 0}label{display:grid;gap:6px;margin:12px 0}input,textarea,select,button{font:inherit;border:1px solid #4d596c;background:#161d27;color:#fff;padding:11px;border-radius:9px;min-width:0}button{background:#e5b34d;color:#18160e;font-weight:700;cursor:pointer}table{width:100%;border-collapse:collapse;min-width:640px}td,th{padding:10px;border-bottom:1px solid #394658;text-align:left}.scroll{overflow:auto}.err{color:#ffb5ad}.ok{color:#8fe5ac}
</style></head><body><main><a href="admin.php">← Админка</a><h1>Уведомления приложения</h1><p>Активных устройств: <b><?= (int)$devices ?></b></p>
<?php if($msg): ?><p class="ok"><?= app_push_e($msg) ?></p><?php endif; ?><?php if($err): ?><p class="err"><?= app_push_e($err) ?></p><?php endif; ?>
<section><h2>Новое уведомление</h2><p>Не указывайте личные данные, номера карт или промокоды в уведомлении. Отправка только устройствам с активным согласием.</p>
<form method="post" onsubmit="return confirm('Поставить это уведомление в очередь отправки?')"><input type="hidden" name="csrf" value="<?= app_push_e($_SESSION['app_push_csrf']) ?>">
<label>Заголовок<input name="title" maxlength="100" required></label><label>Сообщение<textarea name="body" maxlength="300" rows="4" required></textarea></label>
<label>Открывать раздел<select name="route"><?php foreach($routes as $k=>$label): ?><option value="<?= app_push_e($k) ?>"><?= app_push_e($label) ?></option><?php endforeach; ?></select></label>
<label>Получатели<select name="audience"><option value="selected">Выбранные пользователи</option><option value="all">Все подписавшиеся</option></select></label>
<label>ID пользователей (через пробел или запятую)<input name="user_ids" placeholder="Например: 3, 15, 21"></label><button type="submit">Поставить в очередь</button></form></section>
<section><h2>Последние отправки</h2><div class="scroll"><table><thead><tr><th>Дата</th><th>Заголовок</th><th>Всего</th><th>Отправлено</th><th>В очереди</th><th>Ошибки</th><th>Пропущено</th></tr></thead><tbody><?php foreach($rows as $r): ?><tr><td><?= app_push_e($r['created_at']) ?></td><td><?= app_push_e($r['title']) ?></td><td><?= (int)$r['total'] ?></td><td><?= (int)$r['sent'] ?></td><td><?= (int)$r['waiting'] ?></td><td><?= (int)$r['failed'] ?></td><td><?= (int)$r['skipped'] ?></td></tr><?php endforeach; ?></tbody></table></div></section></main></body></html>
