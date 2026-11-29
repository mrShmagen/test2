<?php
// Isolated TEST economy. No operations write existing loyalty, promo or POS tables.
if (session_status() === PHP_SESSION_NONE) session_start();
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
$actor=(int)($_SESSION['user']['id']??0);
if ($actor<=0 || ($_SESSION['user']['role']??'')!=='admin') {
    http_response_code(403); exit('Требуется вход администратора. <a href="../admin.php">Админка сайта</a>');
}
require_once __DIR__.'/../pass.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
function e($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function number($s){return number_format((int)$s,0,',',' ');}
function dbq($db,$sql,$types='',...$args){
    $st=$db->prepare($sql);
    if($types!=='')$st->bind_param($types,...$args);
    $st->execute();return $st;
}
function rows($db,$sql,$types='',...$args){$st=dbq($db,$sql,$types,...$args);$r=$st->get_result();$out=$r->fetch_all(MYSQLI_ASSOC);$st->close();return $out;}
function one($db,$sql,$types='',...$args){$a=rows($db,$sql,$types,...$args);return $a[0]??null;}
function bounded($x,$min,$max){if(!is_scalar($x)||!preg_match('/^[0-9]+$/D',(string)$x))throw new RuntimeException('Введите целое число.');$v=(int)$x;if($v<$min||$v>$max)throw new RuntimeException('Число вне допустимого диапазона.');return $v;}
function go($tab,$message){$_SESSION['pv_tycoon_flash']=$message;header('Location: admin.php?tab='.rawurlencode($tab),true,303);exit;}
$defaults=['starter'=>100,'receipt_rubles'=>100,'receipt_energy'=>10,'click_energy'=>1,'beer_lot'=>10,'rate_min'=>1,'rate_max'=>3,'daily_energy_cap'=>1000,'discount_cap'=>5,'reward_budget'=>10000];
$fields=[
 'starter'=>['Стартовая энергия',0,100000,'Единоразово для каждого тестового игрока'],
 'receipt_rubles'=>['Сумма покупки, ₽',1,100000,'За каждые полные N рублей тестового чека'],
 'receipt_energy'=>['Энергия за эту сумму',0,10000,'Фиксированное начисление, не случайное'],
 'click_energy'=>['Энергия за клик',1,1000,'Цена каждого тестового клика разведки'],
 'beer_lot'=>['Пиво за лот',1,100000,'Количество виртуального пива для продажи за золото'],
 'rate_min'=>['Минимальный курс, золото/лот',1,10000,'Тестовый диапазон курса'],
 'rate_max'=>['Максимальный курс, золото/лот',1,10000,'Тестовый диапазон курса'],
 'daily_energy_cap'=>['Дневной лимит энергии',0,1000000,'На одного игрока за тестовые чеки, 0 — начисления отключены'],
 'discount_cap'=>['Предел прибавки скидки, п.п.',0,100,'Для черновиков наград любимого товара'],
 'reward_budget'=>['Бюджет наград в золоте / день',0,100000000,'Максимум тестовых списаний за награды по всем игрокам']
];
try{
    $db=mysqli_init();mysqli_options($db,MYSQLI_OPT_CONNECT_TIMEOUT,5);mysqli_options($db,MYSQLI_OPT_READ_TIMEOUT,10);
    mysqli_real_connect($db,DB_HOST,DB_USER,DB_PASS,DB_NAME,3306);$db->set_charset('utf8mb4');
    $admin=one($db,"SELECT id FROM users WHERE id=? AND role='admin'",'i',$actor);
    if(!$admin){http_response_code(403);exit('Нет прав администратора.');}
    // Separate prefix and tables; never reuse production promo balances.
    foreach([
    "CREATE TABLE IF NOT EXISTS tycoon_test_settings (id TINYINT PRIMARY KEY, config TEXT NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS tycoon_test_wallets (user_id INT UNSIGNED PRIMARY KEY, energy BIGINT UNSIGNED NOT NULL DEFAULT 0, gold BIGINT UNSIGNED NOT NULL DEFAULT 0, beer BIGINT UNSIGNED NOT NULL DEFAULT 0, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS tycoon_test_offers (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(160) NOT NULL, kind VARCHAR(32) NOT NULL, detail VARCHAR(240) NOT NULL DEFAULT '', price BIGINT UNSIGNED NOT NULL, stock INT UNSIGNED NOT NULL, active TINYINT NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS tycoon_test_ledger (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, actor_id INT UNSIGNED NOT NULL, action VARCHAR(32) NOT NULL, energy_delta BIGINT NOT NULL DEFAULT 0, gold_delta BIGINT NOT NULL DEFAULT 0, beer_delta BIGINT NOT NULL DEFAULT 0, ref VARCHAR(128) NOT NULL, note VARCHAR(255) NOT NULL DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uniq_ref (ref), KEY player_date (user_id,created_at), KEY action_date(action,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    ] as $ddl)$db->query($ddl);
    $init=json_encode($defaults,JSON_UNESCAPED_UNICODE);dbq($db,"INSERT IGNORE INTO tycoon_test_settings(id,config) VALUES(1,?)",'s',$init)->close();
    $cfg=array_replace($defaults,(array)json_decode(one($db,"SELECT config FROM tycoon_test_settings WHERE id=1")['config'],true));
}catch(Throwable $ex){error_log('Tycoon test setup: '.$ex->getMessage());http_response_code(500);exit('Не удалось подготовить тестовую БД игры. Проверьте права CREATE TABLE в MySQL и журнал ошибок хостинга. <a href="../admin.php">Назад</a>');}
if(empty($_SESSION['pv_tycoon_csrf']))$_SESSION['pv_tycoon_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['pv_tycoon_csrf'];$tab=$_GET['tab']??'overview';if(!in_array($tab,['overview','rules','offers','players','ledger'],true))$tab='overview';
function quote_rate($cfg){$lo=(int)$cfg['rate_min'];$hi=max($lo,(int)$cfg['rate_max']);return $lo+((int)sprintf('%u',crc32('pivland-test-'.floor(time()/600)))%($hi-$lo+1));}
function ledger($db,$uid,$actor,$action,$en,$gold,$beer,$ref,$note){
    dbq($db,"INSERT INTO tycoon_test_ledger(user_id,actor_id,action,energy_delta,gold_delta,beer_delta,ref,note) VALUES(?,?,?,?,?,?,?,?)",'iisiiiss',$uid,$actor,$action,$en,$gold,$beer,$ref,$note)->close();
}
function wallet($db,$uid,$actor,$cfg){
    if(!one($db,'SELECT id FROM users WHERE id=?','i',$uid))throw new RuntimeException('Пользователь не найден.');
    $st=dbq($db,'INSERT IGNORE INTO tycoon_test_wallets(user_id,energy) VALUES(?,?)','ii',$uid,$cfg['starter']);$added=$st->affected_rows;$st->close();
    if($added)ledger($db,$uid,$actor,'starter',$cfg['starter'],0,0,'starter:'.$uid,'Единоразовый стартовый тестовый пакет');
    return one($db,'SELECT * FROM tycoon_test_wallets WHERE user_id=? FOR UPDATE','i',$uid);
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);exit('Обновите страницу. Ошибка CSRF.');}
    $back=$_POST['back']??'overview';if(!in_array($back,['overview','rules','offers','players','ledger'],true))$back='overview';
    $op=$_POST['op']??''; $tx=false;
    try{
        if($op==='rules'){
            $next=[];foreach($fields as $key=>$f)$next[$key]=bounded($_POST[$key]??null,$f[1],$f[2]);
            if($next['rate_max']<$next['rate_min'])throw new RuntimeException('Максимальный курс должен быть не меньше минимального.');
            $json=json_encode($next,JSON_UNESCAPED_UNICODE);dbq($db,'UPDATE tycoon_test_settings SET config=? WHERE id=1','s',$json)->close();go('rules','Тестовые правила сохранены.');
        }
        if($op==='offer'){
            $title=trim((string)($_POST['title']??''));$detail=trim((string)($_POST['detail']??''));$kind=$_POST['kind']??'';
            if($title===''||strlen($title)>480||strlen($detail)>720||!in_array($kind,['promo','favorite','virtual'],true))throw new RuntimeException('Проверьте название, описание и тип награды.');
            $price=bounded($_POST['price']??null,1,100000000);$stock=bounded($_POST['stock']??null,0,1000000);
            if($kind==='favorite'){$percent=bounded($_POST['percent']??null,1,(int)$cfg['discount_cap']);$detail='+'.$percent.' п.п. · '.$detail;}
            $active=isset($_POST['active'])?1:0;$id=bounded($_POST['id']??0,0,2147483647);
            if($id)dbq($db,'UPDATE tycoon_test_offers SET title=?,kind=?,detail=?,price=?,stock=?,active=? WHERE id=?','sssiiii',$title,$kind,$detail,$price,$stock,$active,$id)->close();
            else dbq($db,'INSERT INTO tycoon_test_offers(title,kind,detail,price,stock,active) VALUES(?,?,?,?,?,?)','sssiii',$title,$kind,$detail,$price,$stock,$active)->close();
            go('offers','Черновик сохранён. Реальная награда не выпускается.');
        }
        if(!in_array($op,['start','receipt','click','brew','sell','redeem'],true))throw new RuntimeException('Неизвестная операция.');
        $uid=bounded($_POST['uid']??null,1,2147483647);
        $nonce=(string)($_POST['nonce']??'');if(!preg_match('/^[a-f0-9]{32}$/D',$nonce))throw new RuntimeException('Обновите форму.');
        $ref='test:'.$nonce;
        if($op==='receipt'){
            $receipt=trim((string)($_POST['receipt']??''));if(!preg_match('/^[A-Za-z0-9_:.\/-]{1,80}$/D',$receipt))throw new RuntimeException('Введите уникальный номер тестового чека латиницей или цифрами.');
            $ref='receipt:'.hash('sha256',$receipt);
        }
        $db->begin_transaction();$tx=true;
        // A settings row lock serializes test operations, including the global reward budget.
        $cfg=array_replace($defaults,(array)json_decode(one($db,'SELECT config FROM tycoon_test_settings WHERE id=1 FOR UPDATE')['config'],true));
        if(one($db,'SELECT id FROM tycoon_test_ledger WHERE ref=?','s',$ref))throw new RuntimeException('Эта операция уже учтена.');
        $w=wallet($db,$uid,$actor,$cfg);$en=0;$gold=0;$beer=0;$note='';
        switch($op){
            case 'start':$note='Открытие тестового кошелька';break;
            case 'receipt':
                $amount=bounded($_POST['amount']??null,1,100000000);
                $used=(int)one($db,"SELECT COALESCE(SUM(energy_delta),0) AS n FROM tycoon_test_ledger WHERE user_id=? AND action='receipt' AND created_at>=CURRENT_DATE",'i',$uid)['n'];
                $en=min(intdiv($amount,(int)$cfg['receipt_rubles'])*(int)$cfg['receipt_energy'],max(0,(int)$cfg['daily_energy_cap']-$used));
                if($en<=0)throw new RuntimeException('По этим правилам энергия не начисляется.');
                $note='Ручная симуляция чека '.$receipt.' на '.$amount.' ₽. Не фискальный чек.';break;
            case 'click':
                $n=bounded($_POST['amount']??null,1,100000);$en=-$n*(int)$cfg['click_energy'];$note='Симуляция '.$n.' кликов разведки';break;
            case 'brew':
                $beer=bounded($_POST['amount']??null,1,1000000);$note='Ручное тестовое производство';break;
            case 'sell':
                $qty=bounded($_POST['amount']??null,1,1000000);$lot=(int)$cfg['beer_lot'];
                if($qty%$lot!==0)throw new RuntimeException('Количество должно быть кратно размеру лота.');
                $rate=quote_rate($cfg);$submitted=bounded($_POST['quote']??null,1,10000);
                if($submitted!==$rate)throw new RuntimeException('Курс обновился. Проверьте новый курс.');
                $beer=-$qty;$gold=intdiv($qty,$lot)*$rate;$note='Продажа виртуального пива по курсу '.$rate;break;
            case 'redeem':
                $offer=bounded($_POST['offer']??null,1,2147483647);
                $o=one($db,'SELECT * FROM tycoon_test_offers WHERE id=? FOR UPDATE','i',$offer);
                if(!$o||!(int)$o['active']||(int)$o['stock']<1)throw new RuntimeException('Черновик награды недоступен.');
                $spent=(int)one($db,"SELECT COALESCE(SUM(-gold_delta),0) AS n FROM tycoon_test_ledger WHERE action='redeem' AND created_at>=CURRENT_DATE")['n'];
                if($spent+(int)$o['price']>(int)$cfg['reward_budget'])throw new RuntimeException('Дневной тестовый бюджет исчерпан.');
                $gold=-(int)$o['price'];$note='Симуляция получения: '.$o['title'].' (без выдачи реального приза)';
                dbq($db,'UPDATE tycoon_test_offers SET stock=stock-1 WHERE id=?','i',$offer)->close();break;
        }
        $ne=(int)$w['energy']+$en;$ng=(int)$w['gold']+$gold;$nb=(int)$w['beer']+$beer;
        if(min($ne,$ng,$nb)<0)throw new RuntimeException('Недостаточно тестовых ресурсов.');
        if(max($ne,$ng,$nb)>1000000000000)throw new RuntimeException('Превышен технический предел тестового кошелька.');
        dbq($db,'UPDATE tycoon_test_wallets SET energy=?,gold=?,beer=? WHERE user_id=?','iiii',$ne,$ng,$nb,$uid)->close();
        ledger($db,$uid,$actor,$op,$en,$gold,$beer,$ref,$note);$db->commit();$tx=false;go('players','Тестовая операция проведена.');
    }catch(Throwable $ex){if($tx)$db->rollback();if(!($ex instanceof mysqli_sql_exception)&&$ex instanceof RuntimeException)$msg=$ex->getMessage();else{error_log('Tycoon test admin: '.$ex->getMessage());$msg='Ошибка базы данных; операция отменена.';}go($back,$msg);}
}
$flash=$_SESSION['pv_tycoon_flash']??'';unset($_SESSION['pv_tycoon_flash']);
$stats=one($db,'SELECT COUNT(*) AS n,COALESCE(SUM(energy),0) AS energy,COALESCE(SUM(gold),0) AS gold,COALESCE(SUM(beer),0) AS beer FROM tycoon_test_wallets');
$offers=rows($db,'SELECT * FROM tycoon_test_offers ORDER BY id DESC LIMIT 200');
$wallets=rows($db,'SELECT w.*,u.login FROM tycoon_test_wallets w LEFT JOIN users u ON u.id=w.user_id ORDER BY w.updated_at DESC LIMIT 100');
$log=rows($db,'SELECT l.*,u.login FROM tycoon_test_ledger l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.id DESC LIMIT 200');
$rate=quote_rate($cfg);
function hidden($op,$back,$csrf){echo '<input type="hidden" name="op" value="'.e($op).'"><input type="hidden" name="back" value="'.e($back).'"><input type="hidden" name="csrf" value="'.e($csrf).'"><input type="hidden" name="nonce" value="'.bin2hex(random_bytes(16)).'">';}
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><title>Империя пивоваров · управление</title><style>
*{box-sizing:border-box}body{margin:0;background:#111a19;color:#ece8dc;font:14px system-ui,Arial,sans-serif}a{color:inherit;text-decoration:none}button,input,select{font:inherit}header{padding:18px 24px;border-bottom:1px solid #576653;background:#1a2924}header small{color:#b0bba7;letter-spacing:2px;font-size:10px}h1{font:700 29px Georgia,serif;color:#f0d093;margin:6px 0}h2{font-size:21px;margin:0 0 15px}h3{margin:0 0 9px;font-size:16px}.shell{max-width:1300px;margin:auto;padding:20px;display:grid;grid-template-columns:230px minmax(0,1fr);gap:20px}nav{display:flex;flex-direction:column;gap:7px;align-self:start;position:sticky;top:15px}nav a{padding:12px;border-radius:9px;color:#bdc9bc;background:#1e2b27;border:1px solid #ffffff0c}nav a.active{background:#403e2c;color:#f6d393;border-color:#b89a5c}nav a.back{margin-top:12px;background:none;border-color:#596455}.main{min-width:0}.notice,.flash{padding:14px;border:1px solid #d5ad6255;background:#3e3726;color:#f3d9a0;border-radius:10px;margin-bottom:16px;line-height:1.55}.flash{background:#263b2c;color:#d4e6b9}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px}.card{padding:18px;border:1px solid #89917b35;background:#202e29;border-radius:12px;margin-bottom:14px;min-width:0}.metric small,.muted,label small{color:#b5c3b0;font-size:12px}.metric b{display:block;color:#f3d59b;font-size:27px;margin:5px 0;word-break:break-word}.fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(215px,1fr));gap:15px}label{display:block;min-width:0}label small{display:block;line-height:1.4;margin-top:3px}input,select{width:100%;margin:5px 0 2px;background:#111d1a;color:#eee9da;padding:10px;border:1px solid #687766;border-radius:8px}input[type=checkbox]{width:auto;margin:0 6px 0 0}button{background:#d5b16a;color:#302718;font-weight:700;border:1px solid #e6ca8e;border-radius:8px;padding:10px 15px;cursor:pointer;margin-top:12px}button:hover{background:#e8c98a}.scroll{overflow-x:auto}table{border-collapse:collapse;width:100%;white-space:nowrap}th,td{text-align:left;padding:10px 9px;border-bottom:1px solid #ffffff12;font-size:13px}th{color:#acb9a7;font-weight:600}td.wrap{white-space:normal;min-width:180px}.pill{font-size:10px;border-radius:6px;border:1px solid #b5a16b55;padding:4px 7px;color:#e3c991}.two{display:grid;grid-template-columns:1fr 1fr;gap:12px}p{line-height:1.5}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px}.cards .card{margin:0}.pos{color:#a7d6a0}.neg{color:#eaa58f}.muted{line-height:1.5}
@media(max-width:720px){header{padding:14px}h1{font-size:23px}.shell{display:block;padding:10px}nav{position:static;display:flex;flex-direction:row;overflow-x:auto;gap:5px;margin-bottom:12px}nav a{white-space:nowrap;padding:9px 10px;font-size:12px}nav a.back{margin:0}.two{grid-template-columns:1fr}.card{padding:12px}.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.metric b{font-size:22px}}
/* Modern operations dashboard */
:root{color-scheme:dark;--bg:#101917;--surface:#192622;--edge:#b9c9b11e;--accent:#efd09a;--sub:#9eafa3}
body{background:radial-gradient(ellipse at 70% 0%,#263d30 0%,#131f1b 37%,#101917 80%);font-family:Inter,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;font-size:14px;min-height:100vh}
header{background:#121d19e8;border-bottom:1px solid #d5bd8433;padding:22px max(24px,calc((100vw - 1440px)/2));display:flex;align-items:center;justify-content:space-between;gap:14px}.brand-wrap{display:flex;align-items:center;gap:15px}.brand-mark{width:53px;height:53px;border-radius:16px;background:linear-gradient(145deg,#fae2ad,#b2894b);color:#40301e;display:grid;place-items:center;box-shadow:0 6px 25px #d6ae5b25}.brand-mark svg{width:29px;height:29px}header h1{font:750 clamp(20px,2.1vw,30px) system-ui,sans-serif;letter-spacing:-.7px;color:#f5e6ca;margin:4px 0 0}header small{font-weight:750;color:#c6a76c;letter-spacing:2px}.pill{display:inline-flex;align-items:center;gap:7px;letter-spacing:.7px;font-size:10px;font-weight:650;padding:8px 11px;background:#d9b26313;border-color:#c5a66f4d;color:#e8c98b}.pill:before{content:"";width:6px;height:6px;border-radius:50%;background:#dfb767;box-shadow:0 0 10px #dfb76788}.shell{max-width:1440px;grid-template-columns:235px minmax(0,1fr);gap:26px;padding:26px 24px}nav{top:22px;padding:13px;border:1px solid var(--edge);background:#192723b8;border-radius:18px;gap:5px}.nav-label{padding:9px 10px 12px;color:#8da496;font-size:10px;letter-spacing:1.6px;font-weight:700}nav a{display:flex;align-items:center;gap:10px;border-radius:10px;background:transparent;border:1px solid transparent;padding:12px 10px;color:#bac8bd;font-size:13px;font-weight:600;transition:background .15s,border .15s}nav a svg{width:18px;height:18px;stroke:currentColor;fill:none;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round;flex:none}nav a:hover{background:#ffffff09;color:#fff4d8}nav a.active{background:linear-gradient(110deg,#b79d6040,#a8a26b10);border-color:#d6b36c4f;color:#f5d399}nav a.back{margin-top:13px;border-top:1px solid var(--edge);border-radius:8px;background:#ffffff04}.main-head{display:flex;align-items:flex-end;justify-content:space-between;gap:10px;margin-bottom:19px}.main-head .kicker{color:#c3a76f;font-size:10px;font-weight:700;letter-spacing:2px}.main-head h2{font-size:clamp(23px,3vw,34px);letter-spacing:-1px;margin:6px 0 3px;color:#f0eddf}.main-head p{margin:0;color:var(--sub);font-size:13px}.main-head .live{font-size:11px;color:#adccab;white-space:nowrap}.notice,.flash{border:1px solid #d5ad6233;background:linear-gradient(110deg,#b48b3a19,#1b2a23);color:#ddc8a0;border-radius:12px;padding:13px 15px;font-size:12px}.notice b{color:#f4d9a1}.flash{background:#3156424d;border-color:#91ca9638;color:#c9e6c4}.card{background:linear-gradient(150deg,#23332b,#192722);border:1px solid var(--edge);border-radius:16px;padding:21px;box-shadow:0 8px 28px #060e0a22;margin-bottom:16px}.card h2{font-size:18px;letter-spacing:-.4px;margin:0 0 15px;color:#eae7db}.card h3{font-size:15px;color:#e9dfc5}.grid{gap:12px;grid-template-columns:repeat(4,minmax(0,1fr))}.metric{position:relative;overflow:hidden;padding:18px;min-height:125px}.metric:after{content:"";position:absolute;right:-20px;top:-30px;width:100px;height:100px;border-radius:50%;background:#d6bf7a0a;pointer-events:none}.metric .metric-icon{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;background:#e6c57f17;color:#edce8f;border-radius:10px;margin-bottom:7px;font-size:19px}.metric small{display:block;color:#aab8a9;font-size:12px}.metric b{font-size:30px;font-weight:750;letter-spacing:-.8px;font-variant-numeric:tabular-nums;color:#f6e5bb}.fields{gap:18px 16px}.fields label{padding:11px 12px;border:1px solid #9db39620;background:#111b174f;border-radius:12px;color:#dde2d8;font-weight:550;font-size:13px}label small{color:#9eada1;font-weight:400;font-size:11px}input,select{background:#101b17;border:1px solid #82968340;border-radius:10px;color:#eee8d7;padding:11px 12px;outline:none;transition:border-color .15s,box-shadow .15s}input:focus,select:focus{border-color:#d0ad6d;box-shadow:0 0 0 3px #d3b06c20}input[type=checkbox]{accent-color:#d6b374}.cards{gap:13px}.cards .card{padding:16px}.cards .card h3{padding-bottom:11px;border-bottom:1px solid var(--edge);margin-bottom:13px}.cards label{margin-top:8px;font-size:12px;color:#cdd7cb}button{background:linear-gradient(145deg,#f3d9a3,#cb9e55);border:1px solid #ead29a;color:#35291d;border-radius:10px;box-shadow:0 4px 13px #d5ad5c1a;font-weight:700;padding:11px 16px;transition:transform .15s,filter .15s}button:hover{background:linear-gradient(145deg,#ffe5ad,#e0b875);transform:translateY(-1px)}button:active{transform:translateY(0)}.scroll{border:1px solid var(--edge);border-radius:11px}table{font-variant-numeric:tabular-nums}th{background:#111e19;color:#92a597;text-transform:uppercase;font-size:10px;letter-spacing:.6px;padding:13px 10px}td{padding:12px 10px;font-size:12px}tbody tr:nth-child(even){background:#ffffff03}tbody tr:hover{background:#c9cfa008}.muted{color:#9eafa3}
@media(max-width:1050px){.shell{grid-template-columns:205px minmax(0,1fr);gap:16px;padding:17px}.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.metric{min-height:100px}}
@media(max-width:720px){header{padding:15px 12px;flex-wrap:wrap;gap:10px}.brand-wrap{gap:10px}.brand-mark{width:43px;height:43px;border-radius:12px}.brand-mark svg{width:24px;height:24px}header h1{font-size:21px}.pill{font-size:8px;padding:6px 8px}.shell{display:block;padding:12px}nav{position:static;display:flex;flex-direction:row;overflow-x:auto;border-radius:12px;padding:5px;gap:4px;scrollbar-width:thin;margin-bottom:16px}.nav-label{display:none}nav a{white-space:nowrap;padding:9px 10px;gap:6px;font-size:12px}nav a svg{width:15px;height:15px}nav a.back{margin:0;border-top:0}.main-head{margin-bottom:12px}.main-head p{font-size:11px}.main-head .live{display:none}.card{padding:14px;border-radius:13px}.metric{padding:13px;min-height:112px}.metric b{font-size:25px}.fields{grid-template-columns:1fr;gap:10px}.cards{grid-template-columns:1fr}.grid{gap:8px}.notice{font-size:11px}.two{grid-template-columns:1fr 1fr}}
</style></head><body><header><div class="brand-wrap"><div class="brand-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8h13v13H4zM17 10h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2h-3M8 11v7m5-7v7M4 8a3 3 0 0 1 3-5 3 3 0 0 1 5 0 3 3 0 0 1 5 5"/></svg></div><div><small>PIVLAND / TYCOON CONTROL</small><h1>Империя пивоваров</h1></div></div><span class="pill">ТЕСТОВЫЙ КОНТУР · НАГРАДЫ ОТКЛЮЧЕНЫ</span></header><div class="shell"><nav><div class="nav-label">УПРАВЛЕНИЕ ИГРОЙ</div><?php $navIcons=['overview'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>','rules'=>'<path d="M4 7h16M4 17h16"/><circle cx="9" cy="7" r="3" fill="#26372e"/><circle cx="15" cy="17" r="3" fill="#26372e"/>','offers'=>'<rect x="3" y="7" width="18" height="14" rx="2"/><path d="M12 7v14M3 12h18M12 7C3 7 6 0 12 7c6-7 9 0 0 0"/>','players'=>'<circle cx="9" cy="8" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3M16 5a3 3 0 0 1 0 6m2 3a5 5 0 0 1 3 5v2"/>','ledger'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h6"/>']; foreach(['overview'=>'Обзор','rules'=>'Правила экономики','offers'=>'Награды','players'=>'Тестовые игроки','ledger'=>'Журнал операций'] as $k=>$label): ?><a href="?tab=<?=e($k)?>" class="<?=$tab===$k?'active':''?>"><svg viewBox="0 0 24 24" aria-hidden="true"><?=$navIcons[$k]?></svg><?=e($label)?></a><?php endforeach; ?><a href="economy.php" style="border-color:#d6b36c4f;color:#f5d399">⚙ Настройки мира · MySQL</a><a class="back" href="../admin.php">← Админка сайта</a><a href="./" target="_blank" rel="noopener">Открыть игру ↗</a></nav><main class="main"><div class="main-head"><div><div class="kicker">ПАНЕЛЬ УПРАВЛЕНИЯ</div><h2><?=e(['overview'=>'Обзор экономики','rules'=>'Правила экономики','offers'=>'Каталог наград','players'=>'Тестовые игроки','ledger'=>'Журнал операций'][$tab])?></h2><p><?=e(['overview'=>'Баланс, ресурсы и состояние тестовой системы','rules'=>'Настройте начисления, биржу и лимиты','offers'=>'Управляйте черновиками будущих предложений','players'=>'Проверяйте операции в изолированных кошельках','ledger'=>'Отслеживайте каждое изменение баланса'][$tab])?></p></div><span class="live">● Серверный тест</span></div>
<div class="notice"><b>Реальные покупки и реальные скидки отключены.</b> Все начисления и обмены здесь тестовые. Публичная игра хранит собственное демо-сохранение в браузере; эти серверные кошельки не связаны с ним. Никаких изменений в 1С, промокодах или балансе любимого напитка.</div>
<?php if($flash): ?><div class="flash"><?=e($flash)?></div><?php endif; ?>
<?php if($tab==='overview'): ?>
<div class="grid"><?php foreach(['n'=>'Тестовых игроков','energy'=>'Энергия','gold'=>'Золото','beer'=>'Виртуальное пиво'] as $k=>$label): ?><div class="card metric"><span class="metric-icon"><?=e(['n'=>'♙','energy'=>'ϟ','gold'=>'✦','beer'=>'▤'][$k])?></span><small><?=e($label)?></small><b><?=number($stats[$k])?></b></div><?php endforeach; ?></div>
<div class="card"><h2>Экономическая модель</h2><p>Старт: <?=number($cfg['starter'])?> энергии. Тестовый чек: <?=number($cfg['receipt_energy'])?> энергии за каждые <?=number($cfg['receipt_rubles'])?> ₽. Разведка: <?=number($cfg['click_energy'])?> энергии за клик.</p><p>Биржа: <?=number($rate)?> золота за <?=number($cfg['beer_lot'])?> виртуального пива. Курс тестового контура пересчитывается каждые 10 минут в заданном диапазоне.</p><p class="muted">Черновиков наград: <?=count($offers)?>. Операции фиксируются в серверном журнале, повторное проведение тестового чека блокируется.</p><a href="?tab=rules"><button type="button">Настроить правила</button></a></div>
<div class="card"><h2>Подключение боевого контура</h2><p>Следующие интеграции ещё не включены: проверенный чек 1С с уникальным идентификатором, возвраты, надёжная привязка карты к аккаунту, серверное состояние карты и производства, подтверждённый каталог наград. Для реальных призов необходимы согласованные правила и проверка применимых ограничений.</p></div>
<?php elseif($tab==='rules'): ?>
<form method="post" class="card"><?php hidden('rules','rules',$csrf); ?><h2>Настройки тестовой экономики</h2><div class="fields"><?php foreach($fields as $key=>$f): ?><label><?=e($f[0])?><input type="number" name="<?=e($key)?>" value="<?=e($cfg[$key])?>" min="<?=$f[1]?>" max="<?=$f[2]?>" required><small><?=e($f[3])?></small></label><?php endforeach; ?></div><button>Сохранить настройки</button></form>
<?php elseif($tab==='offers'): ?>
<div class="card"><h2>Новый черновик награды</h2><form method="post"><?php hidden('offer','offers',$csrf); ?><div class="fields"><label>Название<input name="title" maxlength="160" required></label><label>Тип<select name="kind"><option value="promo">Промокод (черновик)</option><option value="favorite">Прибавка к скидке (черновик)</option><option value="virtual">Виртуальная награда</option></select></label><label>Цена в золоте<input name="price" type="number" min="1" value="10" required></label><label>Количество<input name="stock" type="number" min="0" value="20" required></label><label>Прибавка, п.п. (для скидки)<input name="percent" type="number" min="1" max="100" value="1"></label><label>Описание<input name="detail" maxlength="240" placeholder="Например, условия или категория"></label></div><p><label><input type="checkbox" name="active"> Доступен для тестового обмена</label></p><button>Создать черновик</button></form></div>
<div class="cards"><?php foreach($offers as $o): ?><form class="card" method="post"><?php hidden('offer','offers',$csrf); ?><input type="hidden" name="id" value="<?=e($o['id'])?>"><h3>#<?=e($o['id'])?> · <?=e($o['title'])?></h3><label>Название<input name="title" value="<?=e($o['title'])?>" required maxlength="160"></label><label>Тип<select name="kind"><?php foreach(['promo'=>'Промокод','favorite'=>'Прибавка к скидке','virtual'=>'Виртуальная'] as $k=>$label): ?><option value="<?=e($k)?>" <?=$o['kind']===$k?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select></label><div class="two"><label>Цена<input name="price" type="number" min="1" value="<?=e($o['price'])?>" required></label><label>Остаток<input name="stock" type="number" min="0" value="<?=e($o['stock'])?>" required></label></div><?php $p=1;$detail=$o['detail'];if($o['kind']==='favorite'&&preg_match('/^\+(\d+) п\.п\. · (.*)$/us',$detail,$m)){$p=(int)$m[1];$detail=$m[2];} ?><label>Прибавка, п.п.<input name="percent" type="number" min="1" max="100" value="<?=e($p)?>"></label><label>Описание<input name="detail" maxlength="240" value="<?=e($detail)?>"></label><p><label><input type="checkbox" name="active" <?=$o['active']?'checked':''?>> Доступен для теста</label></p><button>Сохранить</button></form><?php endforeach; ?></div>
<?php elseif($tab==='players'): ?>
<div class="card"><h2>Симулятор операций</h2><p class="muted">Используйте ID существующего пользователя сайта. Все действия ниже меняют только его отдельный тестовый кошелёк.</p><div class="cards">
<?php foreach(['start'=>'Стартовый пакет','receipt'=>'Тестовый чек','click'=>'Разведка','brew'=>'Тестовое производство','sell'=>'Продажа на бирже','redeem'=>'Обмен на черновик'] as $op=>$label): ?><form method="post" class="card"><?php hidden($op,'players',$csrf); ?><h3><?=e($label)?></h3><label>ID пользователя<input name="uid" type="number" min="1" required></label>
<?php if($op==='receipt'): ?><label>Уникальный номер чека<input name="receipt" maxlength="80" required placeholder="TEST-001"></label><label>Сумма в ₽<input name="amount" type="number" min="1" required></label>
<?php elseif($op==='click'): ?><label>Число кликов<input name="amount" type="number" min="1" value="1" required></label>
<?php elseif($op==='brew'||$op==='sell'): ?><label>Пиво, ед.<input name="amount" type="number" min="1" value="<?=e($cfg['beer_lot'])?>" required></label><?php if($op==='sell'): ?><input type="hidden" name="quote" value="<?=e($rate)?>"><p class="muted">Курс: <?=number($rate)?> зол. за <?=number($cfg['beer_lot'])?> ед.</p><?php endif; ?>
<?php elseif($op==='redeem'): ?><label>Награда<select name="offer" required><option value="">Выберите</option><?php foreach($offers as $o)if($o['active']&&$o['stock']>0): ?><option value="<?=e($o['id'])?>"><?=e($o['title'])?> · <?=number($o['price'])?> зол.</option><?php endif; ?></select></label><?php endif; ?>
<button>Провести тест</button></form><?php endforeach; ?></div></div>
<div class="card"><h2>Тестовые кошельки</h2><div class="scroll"><table><thead><tr><th>ID / логин</th><th>Энергия</th><th>Золото</th><th>Пиво</th><th>Обновлено</th></tr></thead><tbody><?php foreach($wallets as $w): ?><tr><td><?=e($w['user_id'])?> · <?=e($w['login']??'')?></td><td><?=number($w['energy'])?></td><td><?=number($w['gold'])?></td><td><?=number($w['beer'])?></td><td><?=e($w['updated_at'])?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php elseif($tab==='ledger'): ?>
<div class="card"><h2>Журнал · последние 200 операций</h2><div class="scroll"><table><thead><tr><th>Дата</th><th>Игрок</th><th>Админ</th><th>Действие</th><th>Энергия</th><th>Золото</th><th>Пиво</th><th>Комментарий</th></tr></thead><tbody><?php foreach($log as $l): ?><tr><td><?=e($l['created_at'])?></td><td><?=e($l['user_id'])?> · <?=e($l['login']??'')?></td><td><?=e($l['actor_id'])?></td><td><?=e($l['action'])?></td><?php foreach(['energy_delta','gold_delta','beer_delta'] as $k): ?><td class="<?=$l[$k]<0?'neg':'pos'?>"><?=$l[$k]>0?'+':''?><?=number($l[$k])?></td><?php endforeach; ?><td class="wrap"><?=e($l['note'])?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>
</main></div></body></html>