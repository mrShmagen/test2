<?php
require_once __DIR__.'/pv_security.php';
pv_session_start();

include 'pass.php';
require_once __DIR__.'/cabinet_access.php';
require_once __DIR__.'/gold_coins.php';
mysqli_report(MYSQLI_REPORT_OFF);

function get_db_connection() {
    static $conn = null;
    if ($conn === null) {
        $conn = mysqli_init();
        if (!$conn) { http_response_code(500); die('mysqli_init failed'); }
        mysqli_options($conn, MYSQLI_OPT_CONNECT_TIMEOUT, 5);
        mysqli_options($conn, MYSQLI_OPT_READ_TIMEOUT, 10);
        if (!@mysqli_real_connect($conn, DB_HOST, DB_USER, DB_PASS, DB_NAME, 3306)) {
            http_response_code(500);
            error_log('Pivland: database connection failed'); die('Сервис временно недоступен.');
        }
        mysqli_set_charset($conn, 'utf8mb4');
        $tbl = mysqli_query($conn, "SHOW TABLES LIKE 'users'");
        if ($tbl && mysqli_num_rows($tbl) > 0) {
            $c1 = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'name'");
            if ($c1 && mysqli_num_rows($c1) === 0) {
                mysqli_query($conn, 'ALTER TABLE users ADD COLUMN name VARCHAR(100) NULL DEFAULT NULL');
            }
            $c2 = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'birth_date'");
            if ($c2 && mysqli_num_rows($c2) === 0) {
                mysqli_query($conn, 'ALTER TABLE users ADD COLUMN birth_date DATE NULL DEFAULT NULL');
            }
        }
    }
    return $conn;
}

function get_setting($key, $default = null) {
    $db = get_db_connection();
    $stmt = mysqli_prepare($db, "SELECT setting_value FROM settings WHERE setting_key = ?");
    if (!$stmt) return $default;
    mysqli_stmt_bind_param($stmt, "s", $key);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return $row ? $row['setting_value'] : $default;
}

require_once __DIR__.'/stock_availability.php';

function logout_user() { pv_logout(); }
function is_logged_in() { return isset($_SESSION['user']); }

if (isset($_GET['action']) && $_GET['action'] === 'logout') { logout_user(); header('Location: index.php'); exit; }
header('Cache-Control: private, no-store');
$native_v3=($_GET['api']??'')==='native_v3';
if ($_SERVER['REQUEST_METHOD']==='POST' && !$native_v3 && !pv_same_origin()) {http_response_code(403);exit('Запрос отклонён.');}
if ($_SERVER['REQUEST_METHOD']==='POST' && !$native_v3 && (isset($_POST['choose_favorite_drink'])||isset($_POST['update_credentials'])||isset($_POST['choose_favorite_shop'])||isset($_POST['profile_save_birth'])||isset($_POST['submit_profile_request'])) && !pv_csrf_valid()) {http_response_code(403);exit('Обновите страницу.');}
function pv_native_reply(int $status,array $payload): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;
}
if ($native_v3 && !in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true)) pv_native_reply(405,['success'=>false,'message'=>'Метод недоступен.']);
$sessionUser = $_SESSION['user'] ?? null;
if (!is_logged_in() || !(int)($sessionUser['id'] ?? 0)) {
    if($native_v3) pv_native_reply(401,['success'=>false,'message'=>'Войдите в личный кабинет.']);
    header('Location: index.php?open_cabinet='.(($_GET['tab']??'')==='profile'?'profile':'loyalty'));
    exit;
}

// Allow old alpha clients only for the already password-protected test/admin accounts.
if ($native_v3 && empty($sessionUser['native_password_verified']) &&
    !( !empty($sessionUser['cabinet_password_verified']) && ((int)$sessionUser['id']===3 || ($sessionUser['role']??'')==='admin') )) {
    pv_native_reply(403,['success'=>false,'message'=>'Для нативного приложения войдите с паролем. Обновите приложение.']);
}
require_once __DIR__.'/cabinet_menu.php';
require_once __DIR__.'/tavern_ui.php';
$db = get_db_connection();
if (!pv_cabinet_allowed($db, $sessionUser)) {
    if($native_v3) pv_native_reply(403,['success'=>false,'message'=>'Личный кабинет недоступен.']);
    header('Location: index.php');
    exit;
}
$giftColumn = mysqli_query($db, "SHOW COLUMNS FROM loyalty_levels LIKE 'reward_description'");
if ($giftColumn && mysqli_num_rows($giftColumn) === 0) mysqli_query($db, "ALTER TABLE loyalty_levels ADD COLUMN reward_description VARCHAR(500) NULL DEFAULT NULL");
$giftProductColumn = mysqli_query($db, "SHOW COLUMNS FROM loyalty_levels LIKE 'gift_product_id'");
if ($giftProductColumn && mysqli_num_rows($giftProductColumn) === 0) mysqli_query($db, "ALTER TABLE loyalty_levels ADD COLUMN gift_product_id INT NULL DEFAULT NULL");
$giftQuantityColumn = mysqli_query($db, "SHOW COLUMNS FROM loyalty_levels LIKE 'gift_quantity'");
if ($giftQuantityColumn && mysqli_num_rows($giftQuantityColumn) === 0) mysqli_query($db, "ALTER TABLE loyalty_levels ADD COLUMN gift_quantity DECIMAL(10,3) NOT NULL DEFAULT 1.000");
$user_id = (int)($_SESSION['user']['id'] ?? 0);
$message = '';
$error = '';
$minAge = 18;
$progress_enabled = pv_site_feature_enabled($db, 'cabinet_progress_enabled');
$drink_enabled = pv_site_feature_enabled($db, 'cabinet_drink_enabled');
$lottery_enabled = pv_site_feature_enabled($db, 'cabinet_lottery_enabled');
$receipts_enabled = pv_site_feature_enabled($db, 'cabinet_receipts_enabled');
$active_tab = $_GET['tab'] ?? 'loyalty';
if ($native_v3) {
    $_SESSION['native_v3_csrf']??=bin2hex(random_bytes(32));
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $csrf=$_POST['native_csrf']??null;
        if(!is_string($csrf)||!hash_equals($_SESSION['native_v3_csrf'],$csrf)) pv_native_reply(403,['success'=>false,'message'=>'Обновите данные.']);
        $actions=['lottery'=>'lottery_play','loyalty'=>'link_1c_card','drink'=>'choose_favorite_drink','profile'=>'submit_profile_request','security'=>'update_credentials'];
        if(!is_string($active_tab)||!isset($actions[$active_tab])||!isset($_POST[$actions[$active_tab]])||!array_key_exists($active_tab,pv_cabinet_sections($db))) pv_native_reply(400,['success'=>false,'message'=>'Действие недоступно.']);
        foreach($actions as $tab=>$key) if($tab!==$active_tab && isset($_POST[$key])) pv_native_reply(400,['success'=>false,'message'=>'Некорректный запрос.']);
    }
}
if (isset($_POST['lottery_play']) && !$lottery_enabled) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(403);
    echo json_encode(['ok'=>false,'error'=>'Розыгрыш временно недоступен.'], JSON_UNESCAPED_UNICODE); exit;
}
if (isset($_POST['choose_favorite_drink']) && !$drink_enabled) {
    http_response_code(403); exit('Раздел временно недоступен.');
}
if (!is_string($active_tab)||!array_key_exists($active_tab,pv_cabinet_sections($db, !$native_v3))) $active_tab = 'loyalty';
if ($active_tab==='loyalty' && isset($_GET['prize_focus'])) $active_tab='promos';

$stmt = mysqli_prepare($db, 'SELECT id, login, role, name, birth_date, registration_phone, created_at FROM users WHERE id = ?');
mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$user) { logout_user(); if($native_v3) pv_native_reply(401,['success'=>false,'message'=>'Войдите снова.']); header('Location: index.php'); exit; }
// Existing users keep NULL registration_shop_id; only favorite_shop_id is editable.
require_once __DIR__.'/registration_card.php';
$customer_shops=[];$customer_shop_profile=null;
try {
    $customer_shop_profile=pv_reg_row($db,'SELECT registration_shop_id,favorite_shop_id FROM users WHERE id=?',[$user_id]);
    $rows=$db->query('SELECT id,name FROM shops ORDER BY name');
    if ($rows) while ($row=$rows->fetch_assoc()) $customer_shops[]=$row;
    if (isset($_POST['choose_favorite_shop'])) {
        if ($native_v3 || !pv_csrf_valid()) {http_response_code(403);exit('Обновите страницу.');}
        $selected=filter_var($_POST['favorite_shop_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$selected || !pv_reg_row($db,'SELECT id FROM shops WHERE id=?',[$selected])) throw new InvalidArgumentException('Выберите магазин из списка.');
        pv_reg_write($db,'UPDATE users SET favorite_shop_id=? WHERE id=?',[$selected,$user_id]);
        $_SESSION['pv_favorite_shop_saved']=true;header('Location: cabinet.php?tab=profile');exit;
    }
    if (!empty($_SESSION['pv_favorite_shop_saved'])) {unset($_SESSION['pv_favorite_shop_saved']);$message='Любимый магазин сохранён.';}
} catch (Throwable $e) {
    if (isset($_POST['choose_favorite_shop'])) $error='Не удалось сохранить магазин. Повторите позже.';
}

// Recipe purchases are web-only and handled before other cabinet actions or output.
if (in_array($active_tab, ['gold','brewery'], true)) require_once __DIR__.'/brewery_market.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['buy_brewery_recipe'])) {
    if (!pv_site_feature_enabled($db, 'cabinet_economy_enabled') || $native_v3 || $active_tab !== 'gold' || !pv_csrf_valid()) {
        http_response_code(403); exit('Обновите страницу.');
    }
    $recipeId = filter_var($_POST['recipe_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>4294967295]]);
    $price = filter_var($_POST['expected_price'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>4294967295]]);
    $token = $_POST['purchase_token'] ?? null;
    try {
        if ($recipeId === false || $price === false || !is_string($token)) {
            throw new PvBreweryPurchaseRejected('Некорректный запрос. Обновите страницу.');
        }
        $purchase = pv_brewery_purchase($db, $user_id, $recipeId, $price, $token);
        $_SESSION['brewery_market_flash'] = ['user_id'=>$user_id,'message'=>$purchase === 'replayed'
            ? 'Эта покупка уже выполнена. Повторного списания нет.'
            : 'Рецепт куплен и отправлен на склад Пивзавода.'];
    } catch (PvBreweryPurchaseRejected $e) {
        $_SESSION['brewery_market_flash'] = ['user_id'=>$user_id,'error'=>$e->getMessage()];
    } catch (Throwable $e) {
        error_log('Pivland: recipe purchase failed; type='.get_class($e).'; code='.$e->getCode());
        $_SESSION['brewery_market_flash'] = ['user_id'=>$user_id,'error'=>'Не удалось подтвердить покупку. Проверьте склад и историю перед повторной попыткой.'];
    }
    header('Location: cabinet.php?tab=gold&view=buy&category=recipes', true, 303);
    exit;
}
if (!$native_v3 && $active_tab === 'gold' && isset($_SESSION['brewery_market_flash'])) {
    $flash = $_SESSION['brewery_market_flash'];
    unset($_SESSION['brewery_market_flash']);
    if (($flash['user_id'] ?? null) === $user_id) {
        $message = $flash['message'] ?? '';
        $error = $flash['error'] ?? '';
    }
}
require_once __DIR__.'/loyalty_1c.php';
require_once __DIR__.'/lottery.php';
if (isset($_POST['referral_join'])) {
    if ($native_v3 || $active_tab!=='team' || !pv_csrf_valid() || ($_SESSION['user']['role']??'')!=='user') {http_response_code(403);exit('Программа недоступна.');}
    try {require_once __DIR__.'/referral.php';pv_ref_join(pv_ref_db(),$user_id);header('Location: cabinet.php?tab=team',true,303);exit;}
    catch(Throwable $e){error_log('Referral enrollment failed: '.get_class($e));$error='Не удалось вступить в программу. Попробуйте позже.';}
}

if ($active_tab==='lottery' && isset($_POST['lottery_play'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $lr=lottery_play($user_id,(string)($_POST['lottery_choice']??''),(string)($_POST['lottery_token']??''),(string)($_POST['lottery_day']??''));
    } catch(Throwable $e) {
        error_log('Lottery play: '.$e->getMessage());
        http_response_code(400);
        $lr=['ok'=>false,'error'=>$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Не удалось выполнить вращение. Повторите попытку.'];
    }
    echo json_encode($lr,JSON_UNESCAPED_UNICODE);exit;
}

// Любимый напиток: доступен только из категории разливного пива.
$favorite_drink = null;
$favorite_drink_products = [];
$favorite_drink_rewards = [];
$fdTable = $drink_enabled ? mysqli_query($db, "SHOW TABLES LIKE 'favorite_drinks'") : false;
if ($fdTable && mysqli_num_rows($fdTable) > 0) {
    $fdq = mysqli_prepare($db, "SELECT fd.*, p.name AS product_name FROM favorite_drinks fd LEFT JOIN products p ON p.id=fd.product_id WHERE fd.user_id=?");
    mysqli_stmt_bind_param($fdq, 'i', $user_id);
    mysqli_stmt_execute($fdq);
    $favorite_drink = mysqli_fetch_assoc(mysqli_stmt_get_result($fdq)) ?: null;
    $fdp = mysqli_query($db, "SELECT p.id,p.name,p.volume,c.name AS category_name FROM products p INNER JOIN categories c ON c.id=p.category_id WHERE LOWER(c.name) LIKE '%разлив%' ORDER BY p.name ASC, p.id ASC");
    if ($fdp) while ($row=mysqli_fetch_assoc($fdp)) { $row['image']=''; foreach(['webp','jpg','jpeg','png'] as $ext){$img='images/image-'.(int)$row['id'].'.'.$ext;if(file_exists(__DIR__.'/'.$img)){$row['image']=$img;break;}} if($row['image']==='')$row['image']=get_no_photo_url($row['category_name']??null); $favorite_drink_products[]=$row; }
    $fdr = mysqli_prepare($db, "SELECT percent_added,reason,created_at FROM favorite_drink_rewards WHERE user_id=? ORDER BY created_at DESC LIMIT 10");
    if ($fdr) {
        mysqli_stmt_bind_param($fdr, 'i', $user_id);
        mysqli_stmt_execute($fdr);
        $fdrs = mysqli_stmt_get_result($fdr);
        while ($reward = mysqli_fetch_assoc($fdrs)) $favorite_drink_rewards[] = $reward;
    }
}

require_once __DIR__.'/loyalty_1c.php';
require_once __DIR__.'/loyalty_welcome.php';
$welcome_template=(string)get_setting('welcome_promo_template_name','2л по спец. цене при регистрации');
$welcome_days=(int)get_setting('welcome_promo_valid_days',7);
$welcome_status='ineligible';
$real_card = null;
$loyalty_unavailable = false;
if (empty($_SESSION['loyalty_csrf'])) $_SESSION['loyalty_csrf'] = bin2hex(random_bytes(32));
try {
    if (isset($_POST['link_1c_card'])) {
        $active_tab='loyalty';
        $csrf=$_POST['loyalty_csrf']??'';
        $code=$_POST['link_code']??'';
        if (!is_string($csrf)||!hash_equals($_SESSION['loyalty_csrf'],$csrf)||!is_string($code)) {
            $error='Некорректный запрос. Обновите страницу.';
        } elseif (loyalty1c_link($user_id,trim($code))) {
            $_SESSION['loyalty_link_success']=true;
            try {loyalty_welcome_allocate($user_id,$welcome_template,$welcome_days);} catch(Throwable $e){error_log('Welcome promo allocation: '.get_class($e));}
            if($native_v3) pv_native_reply(200,['success'=>true,'message'=>'Карта привязана.']);
            header('Location: cabinet.php?tab=loyalty');exit;
        } else {
            $error='Не удалось получить или привязать карту. Проверьте код или запросите новый у кассира.';
        }
    }
    $real_card=loyalty1c_card($user_id);
    if (!empty($_SESSION['loyalty_link_success'])) {
        unset($_SESSION['loyalty_link_success']);
        $message='Дисконтная карта успешно добавлена.';
    }
} catch (Throwable $e) {
    $loyalty_unavailable=true;
    if (isset($_POST['link_1c_card'])) $error='Сервис карт временно недоступен. Попробуйте позднее.';
    error_log('Cabinet loyalty service unavailable: '.get_class($e));
}
$receipt_rows = [];
$receipt_error = false;
$receipt_more = false;
$receipt_page = max(1,min(1000,(int)($_GET['receipt_page']??1)));
if ($active_tab === 'receipts' && !$loyalty_unavailable && $real_card && (int)$real_card['is_active']===1) {
    try {
        $offset=($receipt_page-1)*20;
        // Never trust a card identifier supplied by the browser. Match the owner
        // as well, so a reassigned card cannot expose its previous owner's receipts.
        $rq=loyalty1c_db()->prepare("SELECT r.receipt_number,r.receipt_date,r.store_name,r.total_amount,r.bonus_accrued,r.bonus_spent,r.is_return
          FROM loyalty_receipts r INNER JOIN loyalty_cards_1c c ON ".loyalty1c_receipt_join()."
          WHERE c.user_id=? AND c.is_active=1 AND r.is_cancelled=0
          ORDER BY r.receipt_date DESC,r.id DESC LIMIT 21 OFFSET ".$offset);
        $rq->execute([$user_id]);
        $receipt_rows=$rq->fetchAll(PDO::FETCH_ASSOC);
        $receipt_more=count($receipt_rows)>20;
        if ($receipt_more) array_pop($receipt_rows);
    } catch (Throwable $e) {
        $receipt_error=true;
        error_log('Receipt history unavailable: '.get_class($e).' '.$e->getMessage());
    }
}
require_once __DIR__.'/loyalty_progress.php';
$rewardReady=[]; $rewardFlight=$_SESSION['reward_flight']??null; unset($_SESSION['reward_flight']);
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['claim_reward'])) {
    if (!$progress_enabled || !is_string($_POST['loyalty_csrf']??null) || !hash_equals($_SESSION['loyalty_csrf'],$_POST['loyalty_csrf'])) {http_response_code(403);exit('Обновите страницу.');}
    $cid=max(0,(int)$_POST['claim_reward']);
    try { $codes=$cid ? loyalty_progress_sync(lottery_db(),loyalty1c_db(),$user_id,$cid) : [];
        $_SESSION['reward_flight']=['category'=>$cid,'ids'=>array_map(fn($code)=>hash('sha256',$code),$codes)];
    } catch(Throwable $e){error_log('Reward claim failed: '.get_class($e));$_SESSION['reward_flight']=['category'=>$cid,'ids'=>[]];}
    header('Location: cabinet.php?tab=loyalty');exit;
}
if ($progress_enabled && $user_id > 0) {
    try {
        loyalty_progress_sync(lottery_db(), loyalty1c_db(), $user_id);
        if (!$loyalty_unavailable && $real_card && (int)$real_card['is_active']===1 && lottery_db()->query("SELECT setting_value FROM settings WHERE setting_key='purchase_rewards_enabled'")->fetchColumn()==='1') $rewardReady=loyalty_rewards_ready(lottery_db(),$user_id);
    } catch (Throwable $e) {
        error_log('Purchase progress sync failed: '.get_class($e));
    }
}
$loyalty_categories = [];
$lcRes = $progress_enabled ? mysqli_query($db, "SELECT c.id,c.name,COALESCE(SUM(lp.quantity),0) purchased FROM categories c LEFT JOIN loyalty_purchases lp ON lp.category_id=c.id AND lp.user_id=" . (int)$user_id . " WHERE COALESCE(c.is_visible,1)=1 GROUP BY c.id,c.name ORDER BY c.sort_order,c.id") : false;
if ($lcRes) {
    while ($lc = mysqli_fetch_assoc($lcRes)) {
        $lc['levels'] = [];
        $lq = mysqli_prepare($db, "SELECT ll.level_name,ll.threshold,ll.unit_label,ll.gift_template_guid FROM loyalty_levels ll WHERE ll.category_id=? AND ll.is_active=1 ORDER BY ll.threshold,ll.sort_order,ll.id");
        mysqli_stmt_bind_param($lq, 'i', $lc['id']);
        mysqli_stmt_execute($lq);
        $lr = mysqli_stmt_get_result($lq);
        while ($lv = mysqli_fetch_assoc($lr)) {
            if (!empty($lv['gift_template_guid'])) {
                try {
                    $p=lottery_db();
                    $t=lottery_template($p,$lv['gift_template_guid']);
                    if ($t && (int)$t['is_active'] && (int)$t['active_version']>0) {
                        $gift=lottery_one($p,"SELECT pc.gift_quantity,pc.promo_type,pr.id AS gift_product_joined_id,pr.name AS gift_product_name,cat.name AS gift_category_name FROM ".lottery_promo_table()." pc LEFT JOIN products pr ON pc.promo_type='gift' AND pr.sku=pc.product_sku LEFT JOIN categories cat ON cat.id=pr.category_id WHERE pc.template_guid=? AND pc.template_version=? AND pc.promo_type IN ('gift','gift_group') ORDER BY pc.id LIMIT 1",[$lv['gift_template_guid'],(int)$t['active_version']]);
                        if ($gift) { $lv=array_merge($lv,$gift); $lv['gift_template_name']=$t['name']; }
                    }
                } catch (Throwable $e) { error_log('Level gift lookup failed: '.get_class($e)); }
            }
            $lc['levels'][] = $lv;
        }
        if ($lc['levels']) $loyalty_categories[] = $lc;
    }
}
$loyalty_promos = [];
// Read optional historical usage timestamps without assuming the old manual
// promo table has been migrated. These rows are never sent raw to the browser.
$pq = mysqli_prepare($db, "SELECT * FROM loyalty_promocodes WHERE user_id=? ORDER BY created_at DESC");
mysqli_stmt_bind_param($pq, 'i', $user_id);
mysqli_stmt_execute($pq);
$pr = mysqli_stmt_get_result($pq);
while ($promo = mysqli_fetch_assoc($pr)) $loyalty_promos[] = $promo;
require_once __DIR__.'/loyalty_manual_promo.php';
$loyalty_promos=pv_manual_promo_sync($loyalty_promos,$user_id);
try {$loyalty_promos=array_merge(loyalty_rewards_promos(lottery_db(),$user_id),$loyalty_promos);}catch(Throwable $e){error_log('Reward history unavailable: '.get_class($e));}
try {$loyalty_promos=array_merge(lottery_promos($user_id),$loyalty_promos);}catch(Throwable $e){error_log('Lottery prizes unavailable: '.get_class($e));}
if (!$loyalty_unavailable && $real_card && (int)$real_card['is_active']===1) {
    try {
        // Retry deferred allocation and include reserve cards issued before this update.
        $welcome_status=loyalty_welcome_allocate($user_id,$welcome_template,$welcome_days);
        if ($welcome_status==='card_conflict') error_log('Welcome promo card ledger conflict; uid='.(int)$user_id);
    } catch(Throwable $e){
        $welcome_status='error';
        error_log('Welcome promo allocation failed; uid='.(int)$user_id.'; type='.get_class($e).'; code='.$e->getCode());
    }
    try {
        $loyalty_promos=array_merge(loyalty_welcome_promos($user_id),$loyalty_promos);
    } catch(Throwable $e){
        $welcome_status='error';
        error_log('Welcome promo history failed; uid='.(int)$user_id.'; type='.get_class($e).'; code='.$e->getCode());
    }
}

try {$loyalty_promos=loyalty_gift_products(lottery_db(),$loyalty_promos,$user_id);}catch(Throwable $e){error_log('Gift product lookup failed: '.get_class($e));}

// Calendar month retention, with month-end clamping (31 January -> last
// day of February), in the same timezone as the lottery and store dates.
function cabinet_promo_date($value): ?DateTimeImmutable {
    if (!is_string($value)||trim($value)===''||strpos($value,'0000-00-00')===0) return null;
    try {return new DateTimeImmutable($value,lottery_timezone());} catch(Throwable $e){return null;}
}
function cabinet_promo_archive_until(DateTimeImmutable $ended): DateTimeImmutable {
    $next=$ended->modify('first day of next month');
    return $next->setDate((int)$next->format('Y'),(int)$next->format('n'),min((int)$ended->format('j'),(int)$next->format('t')));
}
$promo_now=new DateTimeImmutable('now',lottery_timezone());
$loyalty_active_promos=[];$loyalty_archived_promos=[];
foreach($loyalty_promos as $promo) {
    $state=(string)($promo['status']??'');
    $expires=cabinet_promo_date($promo['expires_at']??null);
    $starts=cabinet_promo_date($promo['starts_at']??null);
    $used=in_array($state,['redeemed','used'],true);
    $expired=in_array($state,['expired','lottery_expired'],true)||($expires!==null&&$expires<$promo_now);
    if ($used||$expired) {
        $ended=$used?(cabinet_promo_date($promo['used_at']??null)??cabinet_promo_date($promo['redeemed_at']??null)):$expires;
        if ($ended!==null&&$promo_now>=cabinet_promo_archive_until($ended)) continue;
        $promo['archive_date']=$ended;
        $promo['archive_label']=$used?'Использован':'Истёк';
        $loyalty_archived_promos[]=$promo;
        continue;
    }
    $statuses=['lottery_pending'=>'Требуется замена старого кода','lottery_reserved'=>'Зарезервирован на кассе','reserved'=>'Зарезервирован на кассе','lottery_unavailable'=>'Статус временно недоступен','lottery_active'=>'Действует','lottery_future'=>'Ещё не действует','disabled'=>'Отключён'];
    $promo['display_status']=$statuses[$state]??($starts!==null&&$starts>$promo_now?'Ещё не действует':'Действует');
    $promo['show_qr']=!in_array($state,['disabled','lottery_pending','lottery_unavailable'],true);
    $loyalty_active_promos[]=$promo;
}
usort($loyalty_archived_promos,static function($a,$b){
    return ($b['archive_date']?$b['archive_date']->getTimestamp():PHP_INT_MIN)<=>($a['archive_date']?$a['archive_date']->getTimestamp():PHP_INT_MIN);
});

$is_admin_view = ($user['role'] ?? '') === 'admin';
$prices_enabled = $is_admin_view || get_setting('prices_enabled', '1') === '1';
$combos_enabled = $is_admin_view || get_setting('combos_enabled', '1') === '1';

$form_name  = $user['name'] ?? '';
$form_birth = $user['birth_date'] ?? '';

/* ---------- Изображения-заглушки по категории ---------- */
function get_no_photo_url($category_name = null) {
    if ($category_name) {
        // Сначала ищем заглушку с названием конкретной категории.
        $translit = strtr(mb_strtolower(trim($category_name)), [
            'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh',
            'з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o',
            'п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'h','ц'=>'ts',
            'ч'=>'ch','ш'=>'sh','щ'=>'shch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya'
        ]);
        $slug = trim(preg_replace('/[^a-z0-9]+/i', '-', $translit), '-');
        if ($slug !== '') {
            foreach (['webp', 'jpg', 'jpeg', 'png'] as $ext) {
                $candidate = 'images/no-photo-' . $slug . '.' . $ext;
                if (file_exists(__DIR__ . '/' . $candidate)) return $candidate;
            }
        }

        // Совместимость с уже используемой заглушкой для рыбной категории.
        if (mb_stripos($category_name, 'рыб') !== false) {
            $fish = 'images/no-photo-fish.webp';
            if (file_exists(__DIR__ . '/' . $fish)) return $fish;
        }
    }
    return 'images/no-photo.webp';
}

/* ---------- Избранное: таблица и данные ---------- */
function ensure_favorites_table($db) {
    static $done = false;
    if ($done) return;
    mysqli_query($db, "CREATE TABLE IF NOT EXISTS favorites (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        product_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_fav (user_id, product_id),
        KEY idx_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

$favorites_list = [];
ensure_favorites_table($db);
if ($user_id > 0) {
    $fstmt = mysqli_prepare($db, "SELECT p.id, p.name, p.price, p.volume, c.name AS category_name
                                  FROM favorites f
                                  JOIN products p ON p.id = f.product_id
                                  LEFT JOIN categories c ON p.category_id = c.id
                                  WHERE f.user_id = ?
                                  ORDER BY f.created_at DESC");
    if ($fstmt) {
        mysqli_stmt_bind_param($fstmt, 'i', $user_id);
        mysqli_stmt_execute($fstmt);
        $fres = mysqli_stmt_get_result($fstmt);
        while ($frow = mysqli_fetch_assoc($fres)) {
            $fav_img = null;
            foreach (['webp', 'jpg', 'jpeg', 'png'] as $ext) {
                $path = 'images/image-' . (int)$frow['id'] . '.' . $ext;
                if (file_exists(__DIR__ . '/' . $path)) { $fav_img = $path; break; }
            }
            $frow['fallback'] = get_no_photo_url($frow['category_name'] ?? null);
            $frow['image'] = $fav_img ?: $frow['fallback'];
            $favorites_list[] = $frow;
        }
    }
}

$favorites_product_ids = array_values(array_unique(array_map('intval', array_column($favorites_list, 'id'))));
$favorites_stock_summary = pv_stock_summary($db, $favorites_product_ids);

if (isset($_POST['choose_favorite_drink'])) {
    $active_tab = 'drink';
    $product_id = (int)($_POST['favorite_drink_product_id'] ?? 0);
    $currentQ = mysqli_prepare($db, "SELECT change_available_at FROM favorite_drinks WHERE user_id=?");
    mysqli_stmt_bind_param($currentQ, 'i', $user_id);
    mysqli_stmt_execute($currentQ);
    $currentFavorite = mysqli_fetch_assoc(mysqli_stmt_get_result($currentQ));
    if ($currentFavorite && !empty($currentFavorite['change_available_at']) && strtotime($currentFavorite['change_available_at']) > time()) {
        $error = 'Любимый напиток можно будет изменить после ' . date('d.m.Y', strtotime($currentFavorite['change_available_at'])) . '.';
    } else {
        $validQ = mysqli_prepare($db, "SELECT p.id FROM products p INNER JOIN categories c ON c.id=p.category_id WHERE p.id=? AND LOWER(c.name) LIKE '%разлив%'");
        mysqli_stmt_bind_param($validQ, 'i', $product_id);
        mysqli_stmt_execute($validQ);
        $validProduct = mysqli_fetch_assoc(mysqli_stmt_get_result($validQ));
        if (!$validProduct) {
            $error = 'Выберите сорт из категории разливного пива.';
        } else {
            $saveFavorite = mysqli_prepare($db, "INSERT INTO favorite_drinks(user_id,product_id,selected_at,change_available_at,discount_percent) VALUES(?,?,NOW(),DATE_ADD(NOW(), INTERVAL 1 MONTH),1.00) ON DUPLICATE KEY UPDATE product_id=VALUES(product_id),selected_at=NOW(),change_available_at=DATE_ADD(NOW(), INTERVAL 1 MONTH)");
            mysqli_stmt_bind_param($saveFavorite, 'ii', $user_id, $product_id);
            if (mysqli_stmt_execute($saveFavorite)) $message = 'Любимый напиток сохранён. Следующая смена будет доступна через месяц.';
            else $error = 'Не удалось сохранить любимый напиток.';
        }
    }
}

require_once __DIR__.'/profile_requests.php';
$profile_request=null;
$profile_available=false;
$profile_display=$real_card?profile_values($real_card):[];
if ($real_card) {if (!empty($user['birth_date'])&&$user['birth_date']!=='0000-00-00') $profile_display['birth_date']=$user['birth_date'];if (!$profile_display['phone']) $profile_display['phone']=(string)($user['registration_phone']??'');}
try {
    if (isset($_POST['profile_save_birth']) && !$native_v3) {
        try {profile_save_missing_birth($user_id);header('Location: cabinet.php?tab=profile',true,303);exit;}
        catch (InvalidArgumentException|RuntimeException $e) {$error=$e instanceof PDOException?'Не удалось сохранить дату рождения.':$e->getMessage();}
    }
    if ($real_card && (int)$real_card['is_active']===1) $profile_display=profile_display($user_id,$real_card,$user);
    if(isset($_POST['submit_profile_request'])) {
        $active_tab='profile';
        try {profile_submit($user_id);$_SESSION['profile_sent']=true;if($native_v3) pv_native_reply(200,['success'=>true,'message'=>'Заявка отправлена.']);header('Location: cabinet.php?tab=profile');exit;}
        catch(InvalidArgumentException|RuntimeException $e){$error=$e instanceof PDOException?'Не удалось отправить заявку.':$e->getMessage();}
    }
    $profile_request=profile_latest($user_id);
    $profile_available=true;
    if(!empty($_SESSION['profile_sent'])) {unset($_SESSION['profile_sent']);$message='Заявка отправлена администратору.';}
} catch(Throwable $e){error_log('Profile requests unavailable: '.get_class($e));}
if (isset($_POST['update_credentials'])) {
    $active_tab = 'security';
    $current  = $_POST['current_password'] ?? '';
    $new_pass  = $_POST['new_password'] ?? '';
    $new_pass2 = $_POST['confirm_password'] ?? '';

    $stmt = mysqli_prepare($db, 'SELECT password_hash FROM users WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $user_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$row || !password_verify($current, $row['password_hash'])) {
        $error = 'Текущий пароль неверен';
    }
    if (!$error && $new_pass !== $new_pass2) { $error = 'Пароли не совпадают'; }
    if (!$error && strlen($new_pass) < 6) { $error = 'Пароль минимум 6 символов'; }

    if (!$error) {
        $fields = []; $types = ''; $params = [];
        if ($new_pass !== '') { $fields[] = 'password_hash = ?'; $types .= 's'; $params[] = password_hash($new_pass, PASSWORD_DEFAULT); }
        if (!empty($fields)) {
            $types .= 'i'; $params[] = $user_id;
            $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?';
            $stmt = mysqli_prepare($db, $sql);
            mysqli_stmt_bind_param($stmt, $types, ...$params);
            if (mysqli_stmt_execute($stmt)) {
                pv_remember_password_changed($db,$user_id,(string)$params[0]);
                $message = 'Пароль обновлён';
            } else {$error='Не удалось обновить пароль';}
        } else {
            $message = 'Изменений нет';
        }
    }
}

$maxBirthDate = new DateTime('today');
$maxBirthDate->modify('-' . $minAge . ' years');
$maxBirthDateStr = $maxBirthDate->format('Y-m-d');

$birth_display = '';
if ($form_birth !== '') {
    $bts = strtotime($form_birth);
    if ($bts !== false) $birth_display = date('d.m.Y', $bts);
}

// Актуальные данные любимого напитка после обработки формы.
$favorite_drink = null;
if ($fdTable && mysqli_num_rows($fdTable) > 0) {
    $fdq = mysqli_prepare($db, "SELECT fd.*,p.name AS product_name,p.volume,p.id AS joined_product_id,c.name AS category_name FROM favorite_drinks fd LEFT JOIN products p ON p.id=fd.product_id LEFT JOIN categories c ON c.id=p.category_id WHERE fd.user_id=?");
    mysqli_stmt_bind_param($fdq, 'i', $user_id);
    mysqli_stmt_execute($fdq);
    $favorite_drink = mysqli_fetch_assoc(mysqli_stmt_get_result($fdq)) ?: null;
    if ($favorite_drink && !empty($favorite_drink['joined_product_id'])) {
        foreach (['webp','jpg','jpeg','png'] as $ext) { $candidate='images/image-'.(int)$favorite_drink['joined_product_id'].'.'.$ext; if (file_exists(__DIR__.'/'.$candidate)) { $favorite_drink['image']=$candidate; break; } }
        if (empty($favorite_drink['image'])) $favorite_drink['image']=get_no_photo_url($favorite_drink['category_name'] ?? null);
    }
}

if ($native_v3) {
    require __DIR__.'/native_v3_payload.php';
    exit;
}
$display_name = $user['name'] ?: $user['login'];
$initial = mb_strtoupper(mb_substr($display_name !== '' ? $display_name : 'U', 0, 1));
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Личный кабинет — Пивляндия</title>
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link rel="preconnect" href="https://cdnjs.cloudflare.com">
    <link rel="stylesheet" href="https://fonts.bunny.net/css2?family=Montserrat:wght@400;500;600;700;800;900&family=Playfair+Display:wght@700;900&display=swap" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://fonts.bunny.net/css2?family=Montserrat:wght@400;500;600;700;800;900&family=Playfair+Display:wght@700;900&display=swap"></noscript>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"></noscript>
    <link rel="stylesheet" href="style.css?v=<?= @filemtime('style.css') ?: time() ?>">
    <link rel="stylesheet" href="loyalty-card.css?v=<?= @filemtime(__DIR__ . '/loyalty-card.css') ?: time() ?>">
    <style>
        html { scrollbar-gutter: stable; }

        /* ---------- USER MENU ---------- */
        .user-menu-wrap { position: relative; display: inline-block; }
        .user-menu-wrap .user-menu-toggle { display: inline-flex; align-items: center; gap: 6px; }
        .user-menu-dropdown { display: none; position: absolute; right: 0; top: calc(100% + 8px); min-width: 220px; background: #1a1f2e; border: 1px solid var(--border-color, rgba(255,255,255,.12)); border-radius: 12px; box-shadow: 0 12px 32px rgba(0,0,0,.45); padding: 6px; z-index: 1000; }
        .user-menu-wrap.open .user-menu-dropdown { display: block; }
        .user-menu-item { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 8px; color: var(--text-primary, #fff); text-decoration: none; font-size: .9rem; }
        .user-menu-item:hover { background: rgba(245,158,11,.12); color: var(--gold-light, #fbbf24); }
        .user-menu-item i { width: 16px; text-align: center; }
        .user-menu-item.cabinet-logout { color: #ef4444; }
        .user-menu-item.cabinet-logout:hover { background: rgba(239,68,68,.1); color: #fca5a5; }
        .user-menu-divider { height: 1px; background: var(--border-color, rgba(255,255,255,.08)); margin: 6px 8px; }
        @media (max-width: 600px) { .user-menu-name { display: none; } }

        /* ---------- LAYOUT ---------- */
        .cabinet-layout {
            display: grid;
            grid-template-columns: 280px minmax(0, 1fr);
            gap: 24px;
            max-width: 1240px;
            margin: 0 auto;
            padding: 32px 20px 60px;
            align-items: start;
            position: relative;
            z-index: 2;
        }

        /* ---------- SIDEBAR ---------- */
        .cabinet-sidebar {
            position: sticky;
            top: 92px;
            background: rgba(255,255,255,.03);
            border: 1px solid var(--border-color, rgba(255,255,255,.1));
            border-radius: 18px;
            padding: 20px 16px;
            display: flex;
            flex-direction: column;
            gap: 18px;
            box-sizing: border-box;
        }

        .cabinet-user-card {
            display: flex; align-items: center; gap: 12px;
            padding: 14px 12px;
            border-radius: 14px;
            background: rgba(245,158,11,.08);
            border: 1px solid rgba(245,158,11,.2);
            min-width: 0;
        }
        .cabinet-avatar {
            width: 46px; height: 46px; border-radius: 50%;
            background: linear-gradient(135deg, #f59e0b, #b45309);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.15rem; color: #fff; font-weight: 800;
            flex-shrink: 0;
        }
        .cabinet-user-info { min-width: 0; flex: 1; }
        .cabinet-user-name {
            font-weight: 700; color: var(--text-primary, #fff);
            font-size: .95rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .cabinet-user-login {
            font-size: .78rem; color: var(--text-secondary, #b0b8c8);
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }

        .cabinet-nav { display: flex; flex-direction: column; gap: 4px; }
        .cabinet-nav-item {
            display: flex; align-items: center; gap: 12px;
            padding: 12px 14px;
            border-radius: 10px;
            color: var(--text-secondary, #b0b8c8);
            text-decoration: none;
            font-size: .92rem; font-weight: 500;
            border: 1px solid transparent;
            transition: background .18s, color .18s, border-color .18s;
        }
        .cabinet-nav-item i { width: 18px; text-align: center; font-size: .95rem; }
        .cabinet-nav-item:hover { background: rgba(245,158,11,.08); color: var(--gold-light, #fbbf24); }
        .cabinet-nav-item.active {
            background: rgba(245,158,11,.15);
            color: var(--gold-light, #fbbf24);
            border-color: rgba(245,158,11,.35);
            font-weight: 600;
        }
        .cabinet-nav-item.cabinet-logout { color: #ef4444; }
        .cabinet-nav-item.cabinet-logout:hover { background: rgba(239,68,68,.1); color: #fca5a5; }

        .cabinet-sidebar-footer {
            display: flex; flex-direction: column; gap: 4px;
            padding-top: 16px;
            border-top: 1px solid var(--border-color, rgba(255,255,255,.08));
            margin-top: auto;
        }

        /* ---------- MAIN ---------- */
        .cabinet-main {
            background: rgba(255,255,255,.03);
            border: 1px solid var(--border-color, rgba(255,255,255,.1));
            border-radius: 18px;
            padding: 32px;
            min-height: 500px;
            min-width: 0;
            box-sizing: border-box;
            width: 100%;
        }
        .loyalty-qr-open { border:0; padding:0; background:#fff; border-radius:8px; cursor:zoom-in; display:flex; align-items:center; justify-content:center; width:100px; height:100px; }
        .loyalty-qr-open img, .loyalty-qr-open canvas { display:block; max-width:100%; height:auto; }
        .qr-lightbox { position:fixed; inset:0; z-index:100000; display:none; align-items:center; justify-content:center; padding:20px; background:rgba(0,0,0,.88); backdrop-filter:blur(8px); }
        .qr-lightbox.active { display:flex; }
        .qr-lightbox-card { position:relative; width:min(92vw,440px); padding:28px 22px 24px; border-radius:20px; background:#fff; color:#171717; text-align:center; box-shadow:0 24px 80px rgba(0,0,0,.5); }
        .qr-lightbox-close { position:absolute; top:8px; right:10px; width:40px; height:40px; border:0; border-radius:50%; background:#f0f0f0; color:#222; font-size:28px; line-height:1; cursor:pointer; }
        .qr-lightbox-code { display:flex; align-items:center; justify-content:center; margin:18px auto 12px; }
        .qr-lightbox-code img, .qr-lightbox-code canvas { width:min(70vw,320px)!important; height:min(70vw,320px)!important; image-rendering:pixelated; }
        .qr-lightbox-hint { color:#555; font-size:.9rem; }
        .cabinet-panel { display: none; width: 100%; }
        .cabinet-panel.active { display: block; }
        .cabinet-panel form { width: 100%; }
        
        /* Section names are already present in cabinet navigation. */
        .cabinet-panel-header { display: none; margin: 0; }
        .cabinet-panel-header h2 {
            font-size: 1.55rem; font-weight: 800;
            margin: 0 0 6px; color: var(--text-primary, #fff);
        }
        .cabinet-panel-header p { margin: 0; color: var(--text-secondary, #b0b8c8); font-size: .9rem; }

        .cabinet-form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; width: 100%; }
        .cabinet-form-actions {
            margin-top: 24px; padding-top: 20px;
            border-top: 1px solid var(--border-color, rgba(255,255,255,.08));
            display: flex; justify-content: flex-end;
        }

        /* ---------- DATEPICKER ---------- */
        .datepick { position: relative; }
        .datepick-input { cursor: pointer; padding-right: 42px; background: rgba(255,255,255,.05); }
        .datepick-icon {
            position: absolute; right: 14px; top: 50%;
            transform: translateY(-50%);
            color: var(--gold-primary, #f59e0b);
            pointer-events: none; font-size: 1.05rem;
        }
        .datepick-hint { font-size: .75rem; color: var(--text-muted, #6b7280); margin-top: 6px; }
        .datepick-popup {
            display: none; position: absolute;
            top: calc(100% + 8px); left: 0; z-index: 100;
            width: 320px;
            background: #1a1f2e;
            border: 1px solid var(--border-color, rgba(255,255,255,.12));
            border-radius: 14px;
            padding: 16px;
            box-shadow: 0 16px 40px rgba(0,0,0,.55);
        }
        .datepick-popup.open { display: block; }
        .dp-header { display: flex; align-items: center; gap: 8px; margin-bottom: 14px; }
        .dp-nav {
            background: rgba(255,255,255,.05);
            border: 1px solid var(--border-color, rgba(255,255,255,.1));
            border-radius: 8px;
            color: var(--text-primary, #fff);
            width: 34px; height: 34px;
            display: flex; align-items: center; justify-content: center;
            cursor: pointer; transition: all .18s; flex-shrink: 0;
        }
        .dp-nav:hover { background: rgba(245,158,11,.15); color: var(--gold-light, #fbbf24); border-color: rgba(245,158,11,.3); }
        .dp-title { display: flex; gap: 6px; flex: 1; min-width: 0; }
        .dp-select {
            flex: 1; min-width: 0;
            background: rgba(255,255,255,.05);
            border: 1px solid var(--border-color, rgba(255,255,255,.1));
            border-radius: 8px;
            color: var(--text-primary, #fff);
            padding: 6px 8px;
            font-size: .88rem; font-family: inherit;
            cursor: pointer; outline: none;
        }
        .dp-select:focus { border-color: var(--gold-primary, #f59e0b); }
        .dp-select option { background: #1a1f2e; color: #fff; }
        .dp-weekdays { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; margin-bottom: 6px; }
        .dp-weekdays span {
            text-align: center; font-size: .7rem;
            color: var(--text-muted, #6b7280);
            font-weight: 700; padding: 4px 0;
            text-transform: uppercase; letter-spacing: .5px;
        }
        .dp-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; }
        .dp-cell {
            background: transparent;
            border: 1px solid transparent;
            border-radius: 8px;
            padding: 8px 0;
            color: var(--text-primary, #fff);
            font-size: .88rem; font-family: inherit;
            cursor: pointer; transition: all .15s; text-align: center;
        }
        .dp-cell.dp-empty { cursor: default; }
        .dp-cell:not(.dp-empty):not(.dp-disabled):hover { background: rgba(245,158,11,.15); color: var(--gold-light, #fbbf24); }
        .dp-cell.dp-today { border-color: rgba(245,158,11,.5); color: var(--gold-light, #fbbf24); font-weight: 700; }
        .dp-cell.dp-selected {
            background: linear-gradient(135deg, #f59e0b, #b45309);
            color: #fff; font-weight: 700;
            box-shadow: 0 4px 12px rgba(245,158,11,.4);
            border-color: transparent;
        }
        .dp-cell.dp-disabled { color: var(--text-muted, #6b7280); opacity: .3; cursor: not-allowed; }
        .dp-footer {
            display: flex; gap: 8px; margin-top: 14px; padding-top: 12px;
            border-top: 1px solid var(--border-color, rgba(255,255,255,.08));
        }
        .dp-footer .btn { flex: 1; padding: 8px 12px; font-size: .82rem; }

        /* ---------- EMPTY STATE ---------- */
        .cabinet-empty { text-align: center; padding: 60px 20px; color: var(--text-secondary, #b0b8c8); width: 100%; }
        .cabinet-empty i { font-size: 3rem; color: rgba(245,158,11,.4); margin-bottom: 18px; }
        .cabinet-empty h3 { font-size: 1.1rem; color: var(--text-primary, #fff); margin: 0 0 8px; }
        .cabinet-empty p { margin: 0; font-size: .9rem; }

        /* ---------- RESPONSIVE ---------- */
        @media (max-width: 900px) {
            .cabinet-layout { grid-template-columns: minmax(0, 1fr); padding: 16px 14px 40px; gap: 16px; }
            .cabinet-sidebar { position: static; padding: 16px; gap: 14px; }
            .cabinet-nav {
                flex-direction: row; overflow-x: auto; gap: 6px;
                padding-bottom: 4px; scrollbar-width: none;
            }
            .cabinet-nav::-webkit-scrollbar { display: none; }
            .cabinet-nav-item { flex-shrink: 0; padding: 9px 12px; font-size: .85rem; white-space: nowrap; }
            .cabinet-sidebar-footer {
                flex-direction: row; border-top: none;
                padding-top: 0; margin-top: 0; gap: 6px;
            }
            .cabinet-sidebar-footer .cabinet-nav-item { flex: 1; justify-content: center; padding: 9px 10px; }
            .cabinet-main { padding: 22px 18px; min-height: 400px; }
            .cabinet-panel-header h2 { font-size: 1.3rem; }
        }
        @media (max-width: 700px) {
            .cabinet-form-grid { grid-template-columns: 1fr; }
            .datepick-popup { width: calc(100vw - 40px); max-width: 320px; }
        }
        /* FIX: принудительная ширина — body flex/grid не должен сжимать .cabinet-layout */
        body { align-items: stretch !important; }
        body > .cabinet-layout,
        .cabinet-layout {
            width: 100% !important;
            max-width: 1240px !important;
            align-self: stretch !important;
            justify-self: stretch !important;
            margin-left: auto !important;
            margin-right: auto !important;
            flex: 1 1 auto !important;
            box-sizing: border-box;
        }
        .cabinet-main { width: 100% !important; min-width: 0 !important; flex: 1 1 auto !important; }
        .cabinet-panel.active { width: 100% !important; }
        .cabinet-panel form { width: 100% !important; }

        .loyalty-card{max-width:620px;background:linear-gradient(125deg,#263247,#111722 60%,#62400c);border:1px solid rgba(245,158,11,.5);border-radius:18px;padding:22px;margin:0 0 28px;color:#fff}
        .loyalty-card-top,.loyalty-card-bottom,.loyalty-progress-heading,.loyalty-progress-meta{display:flex;justify-content:space-between;gap:14px}
        .loyalty-card-top{color:#fbbf24;font-size:.8rem;letter-spacing:1px}.loyalty-card-bottom{align-items:center;margin-top:24px}
        .loyalty-discount{font-size:2.6rem;font-weight:900;color:#fbbf24}.loyalty-card-number{font-size:.78rem;color:#ddd;letter-spacing:1px;margin-top:12px}
        .loyalty-qr,.loyalty-promo-qr{background:#fff;padding:6px;border-radius:7px;min-width:104px;min-height:104px;display:flex;align-items:center;justify-content:center}
        .loyalty-section-title{font-size:1.12rem;font-weight:800;margin:24px 0 12px}.loyalty-progress-card,.loyalty-promo-card{padding:16px;margin-bottom:12px;border:1px solid var(--border-color);border-radius:12px;background:rgba(255,255,255,.03)}
        .loyalty-progress-heading span{color:var(--gold-light);font-weight:700}.loyalty-progress-track{height:10px;background:rgba(255,255,255,.1);border-radius:20px;overflow:hidden;margin:10px 0}
        .loyalty-progress-fill{height:100%;background:linear-gradient(90deg,#b45309,#fbbf24);border-radius:20px}.loyalty-progress-meta{font-size:.78rem;color:var(--text-secondary);flex-wrap:wrap}
        .loyalty-level-chips{display:flex;gap:7px;flex-wrap:wrap;margin-top:12px}.loyalty-level-chips span{font-size:.72rem;padding:5px 8px;border-radius:20px;background:rgba(255,255,255,.06);color:var(--text-secondary)}.loyalty-level-chips .reached{color:#6ee7b7;background:rgba(16,185,129,.13)}
        .loyalty-promo-product{display:flex;align-items:center;gap:8px;color:inherit;text-decoration:none}.loyalty-promo-product img{width:48px;height:48px;object-fit:cover;border-radius:8px;flex-shrink:0}.loyalty-promo-product strong{overflow-wrap:anywhere}.loyalty-promo-card{display:flex;justify-content:space-between;align-items:center;gap:15px;scroll-margin-block:110px}
        .loyalty-promo-archive{margin-top:24px;padding-top:4px;border-top:1px solid var(--border-color)}
        .loyalty-promo-archive .loyalty-section-title{color:var(--text-secondary)}
        .loyalty-promo-archived{padding:12px 16px;color:var(--text-secondary);background:transparent}
        .loyalty-promo-archived b{display:block;color:var(--text-secondary);font-weight:500;margin-top:5px}
        .loyalty-promo-archived small{margin:5px 0 0}
        .loyalty-promo-archive-icon{flex-shrink:0;font-size:1.35rem;color:var(--text-secondary)}
        .loyalty-promo-card.is-prize-focus{position:relative;z-index:2;animation:pvPrizePulse 1s ease-in-out 3}
        .loyalty-promo-card.is-prize-focus .loyalty-promo-qr{animation:pvPrizeQrPulse 1s ease-in-out 3}
        @keyframes pvPrizePulse{0%,100%{transform:scale(1);box-shadow:none}45%{transform:scale(1.025);border-color:#65e8a0;box-shadow:0 0 0 2px #38d68175,0 0 24px #22c55e88}}
        @keyframes pvPrizeQrPulse{0%,100%{transform:scale(1)}45%{transform:scale(1.09)}}
        @keyframes pvCabinetEnter{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}
        .pv-prize-arrival .cabinet-panel.active{animation:pvCabinetEnter .32s ease-out both}
        @media(prefers-reduced-motion:reduce){.pv-prize-arrival .cabinet-panel.active,.loyalty-promo-card.is-prize-focus,.loyalty-promo-card.is-prize-focus .loyalty-promo-qr{animation:none}.loyalty-promo-card.is-prize-focus{outline:2px solid #39d982;outline-offset:3px}}
        .favorite-drink-card{position:relative;overflow:hidden}.favorite-drink-photo{width:100%;height:190px;border-radius:12px;overflow:hidden;margin-bottom:14px;background:#10151e}.favorite-drink-photo img{width:100%;height:100%;object-fit:cover;display:block}
        .loyalty-progress-card{position:relative;padding-bottom:48px}.loyalty-gift-btn{position:absolute;right:14px;bottom:12px;border:0;background:transparent;color:#22c55e;font-size:1.55rem;cursor:pointer;filter:drop-shadow(0 0 8px rgba(34,197,94,.48));animation:giftOccasionalSpin 6.5s ease-in-out infinite}.loyalty-gift-btn:hover{transform:scale(1.18);filter:drop-shadow(0 0 11px rgba(34,197,94,.75))}@keyframes giftOccasionalSpin{0%,82%,100%{transform:rotate(0deg) scale(1)}86%{transform:rotate(-18deg) scale(1.08)}90%{transform:rotate(380deg) scale(1.12)}94%{transform:rotate(360deg) scale(1)} }
        .loyalty-gift-info{display:none;position:absolute;right:52px;bottom:10px;max-width:min(70%,360px);padding:10px 13px;border-radius:10px;background:#242b39;border:1px solid rgba(251,191,36,.4);color:#fff;font-size:.82rem;z-index:3;box-shadow:0 8px 24px rgba(0,0,0,.35)}.loyalty-gift-info.open{display:block}.loyalty-promo-qr{cursor:zoom-in;border:0;outline:0}.loyalty-promo-card code,.loyalty-promo-card small{display:block;margin:8px 0}.loyalty-promo-card code{color:var(--gold-light);font-size:1rem}.loyalty-promo-card p{color:var(--text-secondary)}.loyalty-promo-card b{color:#6ee7b7}.loyalty-empty{color:var(--text-secondary);padding:14px}
        @media(max-width:600px){.loyalty-card{padding:16px}.loyalty-discount{font-size:2.1rem}.loyalty-qr,.loyalty-promo-qr{min-width:88px;min-height:88px}.loyalty-progress-meta{display:block}}

        /* Purchase achievements only */
        .pv-achievements{display:grid;gap:14px;margin-bottom:24px}
        .pv-achievement.loyalty-progress-card{--ac:#ffd27a;--deep:#4b280c;--glow:#d88b22;min-width:0;margin:0;padding:16px;border:1px solid var(--glow);border-radius:16px;color:#fff4db;background:radial-gradient(ellipse at 0% 0%,var(--deep) 0%,transparent 66%),linear-gradient(145deg,#29251e,#121419 84%);box-shadow:inset 0 0 0 3px #ffffff08,0 6px 18px #0005}
        .pv-achievement[data-theme="fish"]{--ac:#9be5ff;--deep:#153d55;--glow:#4296b8}
        .pv-achievement[data-theme="snack"]{--ac:#f9c29b;--deep:#57301c;--glow:#c27949}
        .pv-achievement[data-theme="drink"]{--ac:#a2e9bb;--deep:#184735;--glow:#479d70}
        .pv-achievement[data-theme="food"]{--ac:#ffb6bd;--deep:#512333;--glow:#be6272}
        .pv-achievement[data-theme="other"]{--ac:#dcc0ff;--deep:#3c285a;--glow:#9866c4}
        .pv-ach-head{display:flex;align-items:center;gap:12px;min-width:0}
        .pv-ach-art{flex:none;display:inline-grid;place-items:center;width:76px;height:76px;border-radius:20px;color:var(--ac);font-size:38px;filter:drop-shadow(0 3px 4px #0007)}
        .pv-ach-art[data-art]{background-image:url('achievements-atlas.webp');background-size:300% 300%;background-repeat:no-repeat;mix-blend-mode:screen}
        .pv-ach-art[data-art] i{opacity:0}
        .pv-ach-art[data-art="beer"]{background-position:0 0}
        .pv-ach-art[data-art="fish"]{background-position:50% 0}
        .pv-ach-art[data-art="snack"]{background-position:100% 0}
        .pv-ach-art[data-art="drink"]{background-position:0 50%}
        .pv-ach-art[data-art="food"]{background-position:50% 50%}
        .pv-ach-art[data-art="other"]{background-position:100% 50%}
        .pv-ach-art[data-art="bronze"]{background-position:0 100%}
        .pv-ach-art[data-art="silver"]{background-position:50% 100%}
        .pv-ach-art[data-art="chest"]{background-position:100% 100%}
        .pv-ach-title{min-width:0;flex:1}
        .pv-ach-title strong{display:block;color:var(--ac);font-size:1.16rem;font-weight:800;line-height:1.22;overflow-wrap:anywhere}
        .pv-ach-title small{display:block;margin-top:5px;font-size:.81rem;color:#e3ddcf;overflow-wrap:anywhere}
        .pv-ach-progress-heading{display:flex;justify-content:space-between;align-items:baseline;gap:7px;flex-wrap:wrap;font-size:.76rem;color:#e0d9cd;margin-top:12px}
        .pv-ach-progress-heading b{color:var(--ac);font-size:.92rem;font-variant-numeric:tabular-nums}
        .pv-achievement .loyalty-progress-track{height:17px;padding:3px;border:1px solid #ffffff25;background:#080b10;box-shadow:inset 0 2px 6px #000b;border-radius:12px;margin:6px 0 8px}
        .pv-achievement .loyalty-progress-fill{position:relative;background:linear-gradient(90deg,var(--glow),var(--ac));box-shadow:0 0 10px var(--glow),inset 0 1px 2px #fff9;animation:pvAchFill .7s ease-out both}
        .pv-achievement .loyalty-progress-fill::after{content:'';position:absolute;inset:0;border-radius:inherit;background:linear-gradient(110deg,transparent 30%,#fff7 48%,transparent 66%);background-size:230% 100%;animation:pvAchShine 4s ease-in-out infinite}
        .pv-ach-next{font-size:.78rem;color:#e3ddcf;overflow-wrap:anywhere}
        .pv-ach-levels[hidden]{display:none}.pv-ach-levels{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(88px,100%),1fr));gap:7px;margin-top:14px}
        .pv-ach-level{position:relative;display:flex;flex-direction:column;align-items:center;gap:3px;min-width:0;padding:7px 3px 9px;border:1px solid #ffffff15;background:#0d101578;border-radius:11px;text-align:center;color:#c5c6ce}
        .pv-ach-level .pv-ach-art{width:52px;height:52px;border-radius:10px;font-size:26px}
        .pv-ach-level.is-locked .pv-ach-art{filter:grayscale(1) brightness(.65)}
        .pv-ach-level.is-next{border-color:var(--glow);background:linear-gradient(150deg,var(--deep),#16191e);color:var(--ac)}
        .pv-ach-level.is-reached{border-color:#54967166;color:#b1f0c3}
        .pv-ach-level-name{font-size:.68rem;line-height:1.25;overflow-wrap:anywhere}
        .pv-ach-level-target{font-weight:800;font-size:.78rem;line-height:1.3}
        .pv-ach-level-state{position:absolute;top:5px;right:5px;font-size:11px}
        .pv-achievement .loyalty-gift-btn{position:relative;inset:auto;display:flex;align-items:center;justify-content:center;gap:8px;width:100%;margin-top:12px;padding:5px 10px;border:1px solid #d5ab5966;border-radius:11px;color:#ffe0a2;background:linear-gradient(135deg,#3b2b17,#211a11);font-size:.86rem;font-weight:700;animation:none;filter:none}
        .pv-achievement .loyalty-gift-btn:hover{transform:none;filter:none;border-color:#ffe0a2;background:#47351e}
        .pv-achievement .loyalty-gift-btn:focus-visible{outline:2px solid #ffe0a2;outline-offset:3px}
        .pv-achievement .loyalty-gift-btn .pv-ach-art{width:43px;height:43px;border-radius:9px;font-size:26px;animation:pvAchGift 3s ease-in-out infinite}
        @keyframes pvAchFill{from{transform:scaleX(0);transform-origin:left}to{transform:scaleX(1);transform-origin:left}}
        @keyframes pvAchShine{0%,30%{background-position:100% 0}70%,100%{background-position:-100% 0}}
        @keyframes pvAchGift{0%,100%{filter:drop-shadow(0 0 3px #ffbd4250)}50%{filter:drop-shadow(0 0 9px #ffbd42aa)}}


        body .pv-achievement .pv-ach-medals{display:flex;align-items:center;justify-content:flex-start;flex-wrap:wrap;min-width:0;padding-left:8px}
        body .pv-achievement .pv-ach-medals .pv-ach-art{width:44px;height:44px;margin-left:-9px;position:relative}
        body .pv-achievement .pv-ach-chest{flex:none;width:auto;margin:0;padding:0;border:0;background:transparent;box-shadow:none}
        body .pv-achievement .pv-ach-chest .pv-ach-art{width:76px;height:76px}
        @media(max-width:480px){body .pv-achievement .pv-ach-medals .pv-ach-art{width:32px;height:32px;margin-left:-8px}body .pv-achievement .pv-ach-chest .pv-ach-art{width:58px;height:58px}body .pv-achievement .pv-ach-topline{flex-wrap:wrap}}
        body .pv-achievement .pv-ach-name-row{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:8px} body .pv-achievement .pv-ach-name-row strong{grid-column:1} body .pv-achievement .pv-ach-name-row .pv-ach-medals{grid-column:2;justify-content:center;padding-left:9px} @media(max-width:480px){body .pv-achievement .pv-ach-name-row{grid-template-columns:minmax(0,1fr) auto;gap:4px}}
        body .pv-achievement .pv-ach-chest{align-self:center;justify-self:center;display:flex;align-items:center;justify-content:center;transform:translateY(8px)!important}
        body .pv-achievement .pv-ach-chest .pv-ach-art{margin:0;display:block}
        body .pv-achievements{grid-template-columns:minmax(0,1fr)!important}
        body .pv-achievement .pv-ach-topline{display:flex;align-items:center;justify-content:space-between;gap:8px;min-width:0}
        body .pv-achievement .pv-ach-topline .loyalty-gift-btn{width:auto;flex:0 1 auto;margin:0;padding:3px 6px;gap:4px;font-size:.72rem;line-height:1.15;text-align:center}
        body .pv-achievement .pv-ach-topline .loyalty-gift-btn .pv-ach-art{width:34px;height:34px;flex:none}
        body .pv-achievement .pv-ach-topline .loyalty-gift-btn > i{display:none}
        body .pv-achievement .pv-ach-progress-heading{justify-content:flex-end;margin-top:6px}
        @media(max-width:480px){body .pv-achievement .pv-ach-topline .loyalty-gift-btn{flex-direction:column;max-width:76px;font-size:.65rem;padding:2px 4px}body .pv-achievement .pv-ach-topline .loyalty-gift-btn .pv-ach-art{width:28px;height:28px}}

        @media(max-width:390px){.pv-achievement.loyalty-progress-card{padding:12px}.pv-ach-head{gap:9px}.pv-ach-art{width:64px;height:64px}.pv-ach-levels{grid-template-columns:repeat(auto-fit,minmax(min(72px,100%),1fr))}}
        @media(prefers-reduced-motion:reduce){.pv-achievement .loyalty-progress-fill,.pv-achievement .loyalty-progress-fill::after,.pv-achievement .loyalty-gift-btn .pv-ach-art{animation:none}}
    
        body .pv-achievement button.loyalty-gift-btn.pv-ach-chest,body .pv-achievement button.loyalty-gift-btn.pv-ach-chest:hover{background:transparent!important;border:0!important;box-shadow:none!important;outline-offset:4px;padding:0!important;transform:none!important;filter:none!important;align-self:center;justify-self:center}
        body .pv-achievement button.pv-ach-chest .pv-ach-art{background-color:transparent!important;border:0!important;box-shadow:none!important;border-radius:0!important;mix-blend-mode:screen;animation:pvChestAlive 3.6s ease-in-out infinite!important;transform-origin:50% 80%}
        @keyframes pvChestAlive{0%,100%{transform:translateY(0) rotate(0);filter:drop-shadow(0 0 3px #ffbd4250)}45%{transform:translateY(-3px) rotate(-3deg);filter:drop-shadow(0 0 9px #ffbd4290)}65%{transform:translateY(0) rotate(3deg)}}
        @media(prefers-reduced-motion:reduce){body .pv-achievement button.pv-ach-chest .pv-ach-art{animation:none!important}}

body .pv-achievement button.loyalty-gift-btn.pv-ach-chest{mix-blend-mode:screen!important;isolation:auto!important;background:none!important;border:none!important;box-shadow:none!important;outline:none!important;transform:none!important;overflow:visible!important}
body .pv-achievement button.pv-ach-chest .pv-ach-art{mix-blend-mode:normal!important;background-color:transparent!important;box-shadow:none!important;border:none!important}
body .pv-achievement .loyalty-gift-modal:not(.open){display:none!important}
body .pv-achievement .loyalty-gift-modal.open{display:flex!important}

body .pv-achievement button.loyalty-gift-btn.pv-ach-chest{mix-blend-mode:normal!important}
body .pv-achievement button.pv-ach-chest .pv-ach-art[data-art="chest"]{background-image:url('achievement-chest.webp')!important;background-size:contain!important;background-position:center!important;background-repeat:no-repeat!important;mix-blend-mode:normal!important}
body .pv-achievement button.pv-ach-chest:not(.reward-ready) .pv-ach-art{animation:none!important;filter:none!important}
body .pv-achievement button.pv-ach-chest.reward-ready .pv-ach-art{animation:pvChestAlive 1.8s ease-in-out infinite!important}
.pv-reward-flash{animation:pvRewardFlash .65s alternate 8}
@keyframes pvRewardFlash{to{box-shadow:0 0 25px #ffc44d;border-color:#ffc44d}}
.pv-mystery-gift{display:grid;place-items:center;width:100px;height:100px;border-radius:20px;background:radial-gradient(ellipse,#61471f,#21180d);border:1px solid #d5ab59;color:#ffe0a2;font-size:76px;font-weight:900;text-shadow:0 0 15px #d5ab59}
body .pv-achievement .loyalty-gift-modal.open{position:absolute;inset:auto 0 0 auto;z-index:20;padding:0;background:none;transform:translateY(100%);width:min(250px,90%);}
body .pv-achievement .loyalty-gift-modal-card{width:100%;padding:14px;background:#302317;border:1px solid #d5ab59;box-shadow:0 8px 25px #0008}
body .pv-achievement .loyalty-gift-modal.open{position:fixed!important;inset:auto;transform:none!important;width:min(240px,calc(100vw - 24px));z-index:11000;overflow:visible}
body .pv-achievement .loyalty-gift-modal-card{box-sizing:border-box;border-radius:32px 32px 22px 22px;padding:17px 18px;background:radial-gradient(ellipse at 50% 0%,#67451f,#2a1c12 75%);border:1px solid #e3b76b;box-shadow:0 10px 32px #000a,inset 0 0 18px #e6b15b22;gap:8px;color:#ffe5b1}
body .pv-achievement .pv-mystery-gift{width:70px;height:70px;border-radius:50%;border:0;background:radial-gradient(circle,#b9874144,transparent 70%);font-size:60px;text-shadow:0 0 14px #e9b65b}
body .pv-achievement .loyalty-gift-modal.open{width:min(120px,calc(100vw - 24px))}
body .pv-achievement .loyalty-gift-modal-card{position:relative;border-radius:26px 30px 24px 28px;padding:8px 7px;gap:2px;min-height:0}
body .pv-achievement .loyalty-gift-modal-card::after{content:"";position:absolute;bottom:-7px;left:calc(50% - 6px);width:12px;height:12px;transform:rotate(45deg);background:#302014;border-right:1px solid #e3b76b;border-bottom:1px solid #e3b76b}
body .pv-achievement .loyalty-gift-modal-card strong{font-size:.72rem;line-height:1.2}
body .pv-achievement .pv-mystery-gift{width:32px;height:32px;font-size:30px}
.pv-favorite-guide{margin-top:18px;padding:14px 16px;border:1px solid #d5ab5966;border-radius:14px;background:linear-gradient(135deg,#d5ab5915,transparent);font-size:.86rem;line-height:1.55;color:var(--text-secondary)}
.pv-favorite-guide>strong{display:block;color:var(--gold-light);font-size:.92rem}
.pv-favorite-guide h3{margin:14px 0 6px;font-size:.95rem;color:var(--gold-light)}
.pv-favorite-guide p{margin:6px 0}.pv-favorite-guide b{color:var(--text-primary)}
</style>
<?php require __DIR__.'/push-ui.php'; ?>
</head>
<body class="pv-tavern" data-cabinet="<?= htmlspecialchars($active_tab) ?>">
    <?php include __DIR__.'/background_bubbles.php'; ?>

    <header class="site-header">
        <div class="container">
            <div class="header-inner">
                <a href="index.php" class="neon-logo">
                    <span class="logo-icon"><img src="brand/pivland-logo.webp" width="1198" height="1313" alt=""></span>
                    <div>
                        <span class="brand-name">ПИВЛЯНДИЯ</span>
                        <div style="font-size: 0.7rem; color: var(--gold-light); letter-spacing: 1px;">СИМФЕРОПОЛЬ • 7 ТОЧЕК</div>
                    </div>
                </a>

                <nav>
                    <ul class="nav-links">
                        <li><a href="catalog.php" class="nav-link">Каталог сортов</a></li>
                        <?php if ($combos_enabled): ?>
                        <li><a href="index.php#combos-section" class="nav-link">Комбо-наборы</a></li>
                        <?php endif; ?>
                        <li><a href="index.php#shops-section" class="nav-link">Магазины на карте</a></li>
                    </ul>
                </nav>

                <div class="header-actions">
                    <?php pv_gold_badge($db); ?>
                    <?php pv_push_render_bell((int)($_SESSION['user']['id'] ?? 0)>0); ?>
                    <a href="tel:+79180642817" class="header-phone" aria-label="Телефон офиса" title="Телефон офиса">
                        <i class="fa-solid fa-phone-volume"></i>
                    </a>
                    <div class="user-menu-wrap" id="user-menu">
                        <button type="button" class="btn btn-outline btn-sm user-menu-toggle" aria-label="Личный кабинет" title="Личный кабинет">
                            <i class="fa-solid fa-user-circle" style="font-size:1.2rem;"></i>
                            <i class="fa-solid fa-chevron-down" style="font-size:.7rem;opacity:.7;"></i>
                        </button>
                        <div class="user-menu-dropdown">
                            <?= pv_cabinet_menu_links($db, 'user-menu-item',$active_tab) ?>
                            <?php if (($user['role']??'')==='admin'): ?><a href="admin.php" class="user-menu-item"><i class="fa-solid fa-user-shield"></i> <span>Админка</span></a><?php endif; ?>
                            <div class="user-menu-divider"></div>
                            <a href="cabinet.php?action=logout" class="user-menu-item cabinet-logout"><i class="fa-solid fa-arrow-right-from-bracket"></i> Выйти</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <div class="cabinet-layout">
        <aside class="cabinet-sidebar">
            <div class="cabinet-user-card">
                <div class="cabinet-avatar"><?= htmlspecialchars($initial) ?></div>
                <div class="cabinet-user-info">
                    <div class="cabinet-user-name"><?= htmlspecialchars($display_name) ?></div>
                    <div class="cabinet-user-login">@<?= htmlspecialchars($user['login']) ?></div>
                </div>
            </div>

            <nav class="cabinet-nav" aria-label="Разделы личного кабинета">
                <?= pv_cabinet_menu_links($db, 'cabinet-nav-item',$active_tab) ?>
                            <?php if (($user['role']??'')==='admin'): ?><a href="admin.php" class="cabinet-nav-item"><i class="fa-solid fa-user-shield"></i> <span>Админка</span></a><?php endif; ?>
            </nav>

            <div class="cabinet-sidebar-footer">
                <a href="index.php" class="cabinet-nav-item">
                    <i class="fa-solid fa-arrow-left"></i> <span>На витрину</span>
                </a>
                <a href="cabinet.php?action=logout" class="cabinet-nav-item cabinet-logout">
                    <i class="fa-solid fa-arrow-right-from-bracket"></i> <span>Выйти</span>
                </a>
            </div>
        </aside>

        <main class="cabinet-main">
            <?php if ($active_tab !== 'gold') pv_gold_badge($db, true); ?>
            <?php if ($message && $active_tab !== 'gold'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($message) ?></div>
            <?php endif; ?>
            <?php if ($error && $active_tab !== 'gold'): ?>
                <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <?php if (in_array($active_tab, ['gold','brewery'], true)) require __DIR__.'/cabinet_economy_view.php'; ?>
            <?php if ($active_tab==='team') require __DIR__.'/referral_view.php'; ?>

            <div class="cabinet-panel <?= $active_tab === 'profile' ? 'active' : '' ?>">
                <div class="cabinet-panel-header">
                    <h2><i class="fa-solid fa-user" style="color: var(--gold-primary, #f59e0b); margin-right: 8px;"></i> Профиль</h2>
                    <p>Расскажите о себе — так мы сможем поздравлять вас с днём рождения и подбирать интересные сорта</p>
                </div>

                <?php if ($customer_shop_profile!==null): ?>
                    <div class="loyalty-progress-card">
                        <h3>Мои магазины</h3>
                        <?php $registeredName='Не указан'; foreach($customer_shops as $shop) if ((int)$shop['id']===(int)$customer_shop_profile['registration_shop_id']) $registeredName=$shop['name']; ?>
                        <p>Магазин регистрации: <strong><?= htmlspecialchars($registeredName,ENT_QUOTES) ?></strong></p>
                        <?php if ($customer_shops): ?>
                        <form method="post" action="cabinet.php?tab=profile">
                            <?= pv_csrf_input() ?>
                            <div class="form-group">
                                <label class="form-label" for="favorite-shop">Любимый магазин</label>
                                <select class="form-control" id="favorite-shop" name="favorite_shop_id" required>
                                    <option value="">Выберите магазин</option>
                                    <?php foreach($customer_shops as $shop): ?>
                                    <option value="<?= (int)$shop['id'] ?>" <?= (int)$customer_shop_profile['favorite_shop_id']===(int)$shop['id']?'selected':'' ?>><?= htmlspecialchars($shop['name'],ENT_QUOTES) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button class="btn btn-primary" type="submit" name="choose_favorite_shop">Сохранить</button>
                        </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($real_card && (int)$real_card['is_active']===1): ?>
                    <div class="loyalty-progress-card">
                        <?php foreach(profile_fields() as $field=>$label): ?>
                            <div style="margin:10px 0"><span style="color:var(--text-secondary)"><?= profile_e($label) ?>:</span> <strong><?= profile_e($field==='birth_date' && !empty($profile_display[$field]) ? date('d.m.Y',strtotime($profile_display[$field])) : ($profile_display[$field]?:'—')) ?></strong></div>
                        <?php endforeach; ?>
                    </div>
                    <?php if(empty($profile_display['birth_date'])||$profile_display['birth_date']==='0000-00-00'): ?>
                        <form class="loyalty-progress-card" method="POST" action="cabinet.php?tab=profile"><?= pv_csrf_input() ?>
                            <input type="hidden" name="profile_csrf" value="<?= profile_e(profile_csrf()) ?>">
                            <label class="form-label" for="profile-birth-date">Укажите дату рождения (18+)</label>
                            <input class="form-control" id="profile-birth-date" name="birth_date" type="date" min="1900-01-01" max="<?= profile_e(pv_reg_birth_max()) ?>" required autocomplete="bday">
                            <button class="btn btn-primary" type="submit" name="profile_save_birth">Сохранить</button>
                        </form>
                    <?php endif; ?>
                    <?php if($profile_request): ?>
                        <div class="loyalty-progress-card"><strong><?= profile_e(['pending'=>'На рассмотрении','approved'=>'Одобрено — ожидает обновления данных','rejected'=>'Заявка отклонена','applied'=>'Данные обновлены'][$profile_request['status']]??'') ?></strong></div>
                    <?php endif; ?>
                    <?php if($profile_available && (!$profile_request || !in_array($profile_request['status'],['pending','approved'],true))): ?>
                    <details class="loyalty-progress-card profile-edit"><summary class="btn btn-primary" style="cursor:pointer">Изменить данные</summary>
                        <form method="POST" action="cabinet.php?tab=profile" style="margin-top:16px"><?= pv_csrf_input() ?>
                            <input type="hidden" name="profile_csrf" value="<?= profile_e(profile_csrf()) ?>">
                            <?php foreach(profile_fields() as $field=>$label): ?>
                            <div class="form-group"><label class="form-label" for="edit-<?= profile_e($field) ?>"><?= profile_e($label) ?></label>
                            <input class="form-control" id="edit-<?= profile_e($field) ?>" name="<?= profile_e($field) ?>" type="<?= $field==='birth_date'?'date':($field==='phone'?'tel':'text') ?>" value="<?= profile_e($profile_display[$field]??'') ?>" <?= $field==='middle_name'?'':'required' ?> maxlength="100" <?= $field==='birth_date'?'max="'.profile_e(pv_reg_birth_max()).'"':'' ?>></div>
                            <?php endforeach; ?>
                            <p>Новые данные вступят в силу после одобрения. Дата рождения хранится только на сайте.</p>
                            <button class="btn btn-primary" name="submit_profile_request" type="submit">Отправить заявку</button>
                        </form>
                    </details>
                    <?php elseif(!$profile_available): ?><p>Изменение данных временно недоступно.</p><?php endif; ?>
                <?php else: ?><p>Для заполнения профиля <a href="cabinet.php?tab=loyalty">привяжите дисконтную карту</a>.</p><?php endif; ?>
            </div>

            <div class="cabinet-panel <?= $active_tab === 'loyalty' ? 'active' : '' ?>">
                <div class="cabinet-panel-header"><h2><i class="fa-solid fa-chart-line" style="color:var(--gold-primary);"></i> <?= $progress_enabled ? 'Карта и достижения' : 'Моя карта' ?></h2></div>
                <div class="pv-cabinet-card-section" id="cabinet-card">
                    <div class="loyalty-section-title">Моя дисконтная карта</div>
                <?php if ($loyalty_unavailable): ?>
                    <div class="loyalty-progress-card">Сервис дисконтных карт временно недоступен.</div>
                <?php elseif ($real_card && (int)$real_card['is_active']===1 && !empty($real_card['barcode'])): ?>
                    <?php
                    $walletCashback = is_numeric($real_card['cashback_percent'] ?? null) ? (float)$real_card['cashback_percent'] : null;
                    $walletBalance = is_numeric($real_card['bonus_balance'] ?? null) ? (float)$real_card['bonus_balance'] : null;
                    $walletNumber = trim((string)($real_card['card_number'] ?? ''));
                    $walletNumberLabel = $walletNumber !== '' ? 'Номер карты' : 'Код карты';
                    if ($walletNumber === '') $walletNumber = (string)$real_card['barcode'];
                    if (preg_match('/^[0-9]{8,20}$/D', $walletNumber)) $walletNumber = implode(' ', str_split($walletNumber, 4));
                    ?>
                    <div class="pv-wallet-card">
                        <div class="pv-wallet-info">
                            <div class="pv-wallet-brand">
                                <img src="brand/pivland-logo.webp" width="48" height="53" alt="">
                                <div><strong>ПИВЛЯНДИЯ</strong><small>Дисконтная карта</small></div>
                            </div>
                            <div class="pv-wallet-status">Карта активна</div>
                            <div class="pv-wallet-number-label"><?= $walletNumberLabel ?></div>
                            <div class="pv-wallet-number"><?= htmlspecialchars($walletNumber, ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="pv-wallet-stats">
                                <div class="pv-wallet-stat">
                                    <span class="pv-wallet-stat-label"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Бонусы</span>
                                    <strong class="pv-wallet-value<?= $walletBalance === null ? ' is-unknown' : '' ?>"<?= $walletBalance === null ? ' aria-label="Нет данных"' : '' ?>><?= $walletBalance === null ? '—' : number_format($walletBalance, 2, ',', ' ') ?></strong>
                                </div>
                                <div class="pv-wallet-stat">
                                    <span class="pv-wallet-stat-label"><i class="fa-solid fa-percent" aria-hidden="true"></i> Кешбэк</span>
                                    <strong class="pv-wallet-value<?= $walletCashback === null ? ' is-unknown' : '' ?>"<?= $walletCashback === null ? ' aria-label="Нет данных"' : '' ?>><?= $walletCashback === null ? '—' : rtrim(rtrim(number_format($walletCashback, 2, ',', ''), '0'), ',') . '%' ?></strong>
                                </div>
                            </div>
                        </div>
                        <div class="pv-wallet-scan">
                            <button type="button" class="loyalty-qr-open pv-wallet-qr" data-qr="<?= htmlspecialchars($real_card['barcode'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Увеличить QR-код дисконтной карты" title="Нажмите, чтобы увеличить QR-код"></button>
                            <div class="pv-wallet-scan-title">Покажите на кассе</div>
                            <div class="pv-wallet-scan-hint"><i class="fa-solid fa-expand" aria-hidden="true"></i> Нажмите для увеличения</div>
                        </div>
                    </div>
                    <?php if ($walletCashback === null || $walletBalance === null): ?>
                        <p class="pv-wallet-sync"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Данные о бонусах и кешбэке пока не получены.</p>
                    <?php endif; ?>
                <?php elseif ($real_card): ?>
                    <div class="loyalty-progress-card">Карта временно недоступна. Обратитесь к администратору магазина.</div>
                <?php else: ?>
                    <div class="loyalty-card">
                        <div class="loyalty-card-top"><strong>ПИВЛЯНДИЯ</strong><span>МОЯ КАРТА</span></div>
                        <div style="display:grid;gap:10px;margin:18px 0;">
                            <div style="padding:14px;border:1px solid #489e5d;border-radius:12px;background:linear-gradient(135deg,#164c2b,#23763d);color:#fff;"><strong style="display:block;font-size:1.05rem">Получить новую карту</strong><span>С кэшбэком от 1% <i class="fa-solid fa-arrow-trend-up" aria-hidden="true"></i></span><div style="font-size:.85rem;margin-top:7px">Попросите кассира выдать код новой карты.</div></div>
                            <div style="padding:14px;border:1px solid var(--gold-primary);border-radius:12px;"><strong style="display:block">Привязать существующую карту</strong><div style="font-size:.85rem;margin-top:7px">Предъявите карту кассиру и получите код привязки.</div></div>
                        </div>
                        <form method="POST" action="cabinet.php?tab=loyalty"><?= pv_csrf_input() ?>
                            <input type="hidden" name="loyalty_csrf" value="<?= htmlspecialchars($_SESSION['loyalty_csrf'],ENT_QUOTES) ?>">
                            <div class="form-group"><label class="form-label" for="link_code">Код от кассира</label><input class="form-control" id="link_code" name="link_code" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" required autocomplete="one-time-code"></div>
                            <button class="btn btn-primary" type="submit" name="link_1c_card">Подтвердить код</button>
                        </form>
                    </div>
                <?php endif; ?>
                </div>
                <?php if ($progress_enabled): ?>
                <div class="loyalty-section-title">Мои достижения</div>
                <div class="pv-achievements">
                <?php foreach ($loyalty_categories as $lc):
                    $bought=(float)$lc['purchased']; $next=null; $current=null;
                    foreach($lc['levels'] as $lv){if($bought >= (float)$lv['threshold']) $current=$lv; elseif($next===null) $next=$lv;}
                    $target=$next ? (float)$next['threshold'] : (float)end($lc['levels'])['threshold'];
                    $pct=$target>0 ? min(100,$bought/$target*100) : 0;
                    $theme=pv_tavern_art((string)$lc['name']);
                    $rank=0;
                    foreach ($lc['levels'] as $lv) { if($bought >= (float)$lv['threshold']) ++$rank; }
                    $awardArt=['bronze','bronze-star','silver','gold','emerald','amethyst','crown'][max(0,min(6,$rank-1))];
                    $progressValue=rtrim(rtrim(number_format($bought,3,'.',''),'0'),'.').' / '.rtrim(rtrim(number_format($target,3,'.',''),'0'),'.').' '.($next['unit_label'] ?? end($lc['levels'])['unit_label'] ?? '');
                ?>
                <div class="loyalty-progress-card pv-achievement" id="pv-achievement-<?= (int)$lc['id'] ?>" data-theme="<?= $theme ?>">
                    <div class="pv-ach-main">
                        <span class="pv-ach-art pv-ach-category-art" data-art="<?= $theme ?>" aria-hidden="true"></span>
                        <div class="pv-ach-main-content">
                            <div class="pv-ach-topline"><div class="pv-ach-title"><div class="pv-ach-name-row"><strong><?= htmlspecialchars($lc['name']) ?></strong><div class="pv-ach-medals" aria-label="Полученные медали"><?php for($mi=0;$mi<$rank;$mi++): ?><span class="pv-ach-art" data-art="<?= ['bronze','bronze-star','silver','gold','emerald','amethyst','crown'][min(6,$mi)] ?>" title="Уровень <?= $mi+1 ?>"></span><?php endfor; ?></div></div><small><?= $current ? 'Уровень: '.htmlspecialchars($current['level_name']) : 'Первый уровень впереди' ?></small></div></div>
                            <div class="pv-ach-progress-heading"><b><?= htmlspecialchars($progressValue) ?></b></div>
                            <div class="loyalty-progress-track" role="progressbar" aria-label="Прогресс: <?= htmlspecialchars($lc['name'],ENT_QUOTES) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= max(0,min(100,(int)round($pct))) ?>" aria-valuetext="<?= htmlspecialchars($progressValue,ENT_QUOTES) ?>"><div class="loyalty-progress-fill" style="width:<?= max(0,$pct) ?>%"></div></div>
                        </div>
                        <button type="button" data-category="<?= (int)$lc['id'] ?>" class="loyalty-gift-btn pv-ach-chest <?= in_array((int)$lc['id'],$rewardReady,true)?'reward-ready':'' ?>" aria-label="Посмотреть подарок за уровень" title="Посмотреть подарок"><span class="pv-ach-art" data-art="chest" aria-hidden="true"><i class="fa-solid fa-gift"></i></span></button>
                    </div>
                    <?php
                    $giftLevel=$next ?: (count($lc['levels']) ? end($lc['levels']) : null);
                    $giftQty=rtrim(rtrim(number_format((float)($giftLevel['gift_quantity']??1),3,'.',''),'0'),'.');
                    $giftCategory=mb_strtolower((string)($giftLevel['gift_category_name']??$giftLevel['gift_template_name']??$lc['name']),'UTF-8');
                    $giftLabel='Подарок за достижение уровня';
                    if (preg_match('/пив|разлив|напит/u',$giftCategory)) $giftLabel=$giftQty.' л пива в подарок';
                    elseif (preg_match('/рыб/u',$giftCategory)) $giftLabel=$giftQty.' шт. рыбы в подарок';
                    elseif (!empty($giftLevel['gift_template_name'])) $giftLabel='Подарок за достижение уровня · '.$giftQty.' шт.';
                    ?>
                    <div class="loyalty-gift-modal" aria-hidden="true"><div class="loyalty-gift-modal-card"><div class="pv-mystery-gift" aria-hidden="true">?</div><strong><?= htmlspecialchars(!empty($giftLevel['gift_template_name'])?$giftLabel:'Подарок для этого уровня пока не назначен.') ?></strong></div></div>
                </div>
                <?php endforeach; ?>
                </div>
                <?php if (!$loyalty_categories): ?><p class="loyalty-empty">Уровни покупок пока не настроены администратором.</p><?php endif; ?>
                <?php endif; ?>
                </div>
            <div id="cabinet-promos-panel" class="cabinet-panel <?= $active_tab === 'promos' ? 'active' : '' ?>">
                <div class="loyalty-section-title">Мои промокоды</div>
                <?php if ($welcome_status==='unavailable'): ?><p class="loyalty-empty">Приветственный промокод пока недоступен. Он появится после пополнения запаса.</p>
                <?php elseif (in_array($welcome_status,['error','card_conflict'],true)): ?><p class="loyalty-empty">Не удалось получить приветственный промокод. Обратитесь к администратору или попробуйте позднее.</p><?php endif; ?>
                <?php if ($loyalty_active_promos): foreach($loyalty_active_promos as $promo): ?>
                <div class="loyalty-promo-card" id="promo-<?= hash('sha256',(string)$promo['code']) ?>">
                    <div><?php if (!empty($promo['product_id'])):
                        $giftId=(int)$promo['product_id']; $giftImg='';
                        foreach(['webp','jpg','jpeg','png'] as $ext){$candidate='images/image-'.$giftId.'.'.$ext;if(is_file(__DIR__.'/'.$candidate)){$giftImg=$candidate;break;}}
                        if(!$giftImg)$giftImg=get_no_photo_url($promo['product_category']??null);
                        ?><a class="loyalty-promo-product" href="product.php?id=<?= $giftId ?>"><img src="<?= htmlspecialchars($giftImg,ENT_QUOTES) ?>" alt=""><strong><?= htmlspecialchars($promo['product_name']??$promo['title']) ?></strong></a><?php else: ?><strong><?= htmlspecialchars($promo['title']) ?></strong><?php endif; ?><p><?= htmlspecialchars($promo['description'] ?? '') ?></p><b><?= htmlspecialchars($promo['reward_value'] ?: $promo['reward_type']) ?></b><small>С: <?= $promo['starts_at'] ? date('d.m.Y',strtotime($promo['starts_at'])) : 'сразу' ?></small><small>До: <?= $promo['expires_at'] ? date('d.m.Y',strtotime($promo['expires_at'])) : 'без ограничения' ?></small><small><?= htmlspecialchars($promo['display_status']) ?></small></div>
                    <?php if ($promo['show_qr']): ?><button type="button" class="loyalty-promo-qr" data-qr="<?= htmlspecialchars($promo['code'], ENT_QUOTES) ?>" aria-label="Увеличить QR-код промокода"></button><?php endif; ?>
                </div>
                <?php endforeach; else: ?><p class="loyalty-empty">Действующих промокодов пока нет.</p><?php endif; ?>
                <?php if ($loyalty_archived_promos): ?>
                <section class="loyalty-promo-archive" aria-label="Архив промокодов">
                    <div class="loyalty-section-title"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Архив промокодов</div>
                    <?php foreach($loyalty_archived_promos as $promo): ?>
                    <div class="loyalty-promo-card loyalty-promo-archived">
                        <div>
                            <strong><?= htmlspecialchars($promo['title']) ?></strong>
                            <b><?= htmlspecialchars($promo['reward_value'] ?: $promo['reward_type']) ?></b>
                            <small><?= $promo['archive_label']==='Использован'?'Использован':'Истёк' ?><?= $promo['archive_date']?' '.htmlspecialchars($promo['archive_date']->format('d.m.Y')):' · дата не сохранена' ?></small>
                        </div>
                        <span class="loyalty-promo-archive-icon" aria-hidden="true"><i class="fa-solid <?= $promo['archive_label']==='Использован'?'fa-circle-check':'fa-clock' ?>"></i></span>
                    </div>
                    <?php endforeach; ?>
                </section>
                <?php endif; ?>
            </div>

            <?php if ($drink_enabled): ?>
            <div class="cabinet-panel <?= $active_tab === 'drink' ? 'active' : '' ?>">
                <div class="cabinet-panel-header"><h2><i class="fa-solid fa-beer-mug-empty" style="color:var(--gold-primary);margin-right:8px"></i>Любимый напиток</h2></div>
                <div class="loyalty-progress-card favorite-drink-card">
                    <?php
                    $hasSelectedFavorite = !empty($favorite_drink['product_id']);
                    $favoriteDiscount = (float)($favorite_drink['discount_percent'] ?? 1);
                    $favoriteDiscountFormatted = number_format($favoriteDiscount, 0, ',', '');
                    $showInitialFavoriteDiscount = !$hasSelectedFavorite && $favoriteDiscount <= 1;
                    ?>
                    <?php if ($hasSelectedFavorite): ?>
                        <div class="favorite-drink-photo"><img src="<?= htmlspecialchars($favorite_drink['image'] ?? get_no_photo_url($favorite_drink['category_name'] ?? null)) ?>" alt="<?= htmlspecialchars($favorite_drink['product_name'] ?? 'Любимый напиток') ?>"></div>
                        <div class="loyalty-progress-heading"><strong><?= htmlspecialchars($favorite_drink['product_name'] ?? 'Любимый напиток') ?></strong></div>
                        <p style="color:var(--text-secondary);margin:8px 0;">Выбранный сорт разливного пива. Сменить его можно после <?= !empty($favorite_drink['change_available_at']) ? date('d.m.Y',strtotime($favorite_drink['change_available_at'])) : 'одного месяца' ?>.</p>
                    <?php else: ?>
                        <p style="color:var(--text-secondary);margin:8px 0;">Выберите один сорт разливного пива.</p>
                    <?php endif; ?>
                    <p style="color:var(--text-secondary);margin:8px 0;">
                        <?php if ($showInitialFavoriteDiscount): ?>
                            <strong>Начальная скидка - 1%.</strong>
                        <?php else: ?>
                            <strong>Ваша текущая скидка - <?= $favoriteDiscountFormatted ?>%.</strong>
                        <?php endif; ?>
                        Повысить скидку можно, участвуя в акциях, выигрывая в розыгрышах или выполняя определённые условия покупок.
                    </p>
                    <?php if ($favorite_drink_rewards): ?>
                        <div style="margin-top:12px;">
                            <strong style="font-size:.9rem;">История наград</strong>
                            <?php foreach($favorite_drink_rewards as $reward): ?>
                                <div style="display:flex;justify-content:space-between;gap:12px;padding:7px 0;border-bottom:1px solid var(--border-color);font-size:.85rem;">
                                    <span><?= htmlspecialchars($reward['reason']) ?></span>
                                    <strong style="color:var(--gold-light);white-space:nowrap;">+<?= number_format((float)$reward['percent_added'],0,',',' ') ?>%</strong>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($favorite_drink_products): ?>
                        <?php $canChangeFavorite = !$favorite_drink || empty($favorite_drink['change_available_at']) || strtotime($favorite_drink['change_available_at']) <= time(); ?>
                        <?php if ($canChangeFavorite): ?>
                            <form method="POST" action="cabinet.php?tab=drink" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-top:12px;"><?= pv_csrf_input() ?>
                                <div class="form-group" style="flex:1;min-width:220px;margin:0;">
                                    <label class="form-label"><?= $favorite_drink && !empty($favorite_drink['product_id']) ? 'Выбрать новый сорт' : 'Выберите любимый напиток' ?></label>
                                    <?php $selectedFavorite=null; foreach($favorite_drink_products as $fp)if($favorite_drink&&(int)$favorite_drink['product_id']===(int)$fp['id']){$selectedFavorite=$fp;break;} ?>
                                    <div class="favorite-product-picker"><input type="hidden" name="favorite_drink_product_id" value="<?= (int)($selectedFavorite['id']??0) ?>"><button type="button" class="favorite-product-current"><img <?= $selectedFavorite ? 'src="'.htmlspecialchars($selectedFavorite['image'],ENT_QUOTES).'"' : 'hidden' ?> alt=""><span><?= htmlspecialchars($selectedFavorite['name']??'Выберите из списка') ?></span><i class="fa-solid fa-chevron-down"></i></button><div class="favorite-product-menu"><?php foreach($favorite_drink_products as $fp): ?><button type="button" class="favorite-product-option" data-id="<?= (int)$fp['id'] ?>" data-name="<?= htmlspecialchars($fp['name'],ENT_QUOTES) ?>" data-volume="<?= htmlspecialchars($fp['volume']??'',ENT_QUOTES) ?>"><img src="<?= htmlspecialchars($fp['image']) ?>" alt=""><span><?= htmlspecialchars($fp['name']) ?></span></button><?php endforeach; ?></div></div>
                                </div>
                                <button class="btn btn-primary" name="choose_favorite_drink" <?= $selectedFavorite ? '' : 'disabled' ?>><i class="fa-solid fa-beer-mug-empty"></i> Сохранить выбор</button>
                            </form>
                        <?php else: ?>
                            <p style="color:var(--text-muted);font-size:.85rem;margin-top:8px;">Повторный выбор станет доступен через месяц после последней смены.</p>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="loyalty-empty">Сорта для выбора пока не найдены. Для выбора категория товара должна содержать слово «Разлив».</p>
                    <?php endif; ?>
                    <div class="pv-favorite-guide">
                        <strong><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> Важно! Любимый напиток можно изменить только через месяц после выбора.</strong>
                        <h3>Как увеличить скидку?</h3>
                        <p>Участвуйте в акциях и розыгрышах, выполняйте условия покупок и получайте дополнительные проценты скидки на любимый напиток.</p>
                        <p><b>Постоянные проценты</b> - сохраняются без ограничения срока действия.</p>
                        <p><b>Временные проценты</b> - действуют один месяц. Их можно регулярно восстанавливать, повторно выполняя условия соответствующих акций.</p>
                    </div>
                </div>

            </div>

            <?php endif; ?>
            <?php if ($lottery_enabled): ?>
            <div class="cabinet-panel <?= $active_tab === 'lottery' ? 'active' : '' ?>">
                <?php if($active_tab==='lottery') require __DIR__.'/lottery_view.php'; ?>
            </div>
            <?php endif; ?>
            <?php if ($receipts_enabled): ?>
            <div class="cabinet-panel <?= $active_tab === 'receipts' ? 'active' : '' ?>">
                <div class="cabinet-panel-header"><h2><i class="fa-solid fa-receipt" style="color:var(--gold-primary);margin-right:8px"></i>Мои баллы</h2></div>
                <?php if ($receipt_error || $loyalty_unavailable): ?>
                    <p class="loyalty-empty">Сведения о баллах временно недоступны.</p>
                <?php elseif (!$real_card || (int)$real_card['is_active']!==1): ?>
                    <p class="loyalty-empty">Для просмотра покупок нужна активная привязанная карта.</p>
                    <a class="btn btn-primary" href="cabinet.php?tab=loyalty#cabinet-card">Моя карта</a>
                <?php elseif (!$receipt_rows): ?>
                    <p class="loyalty-empty">Покупок пока нет на этой странице.</p>
                <?php else: foreach ($receipt_rows as $receipt): ?>
                    <div class="loyalty-progress-card" style="padding:10px 12px;margin-bottom:8px;display:grid;gap:4px">
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;min-width:0;line-height:1.35">
                            <strong style="min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= htmlspecialchars($receipt['store_name'],ENT_QUOTES,'UTF-8') ?>"><?= htmlspecialchars($receipt['store_name'],ENT_QUOTES,'UTF-8') ?></strong>
                            <strong style="white-space:nowrap;flex-shrink:0"><?= (int)$receipt['is_return']===1?'−':'' ?><?= number_format(abs((float)$receipt['total_amount']),2,',',' ') ?> ₽</strong>
                        </div>
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;min-width:0;white-space:nowrap;font-size:clamp(.65rem,2.7vw,.85rem);line-height:1.35">
                            <span style="color:var(--text-secondary)"><?= htmlspecialchars(date('d.m.Y',strtotime($receipt['receipt_date']))) ?><?= (int)$receipt['is_return']===1?' · Возврат':'' ?></span>
                            <span style="display:flex;gap:clamp(4px,1vw,12px);min-width:0">
                                <span>Начисление: <strong style="color:#22a06b"><?= rtrim(rtrim(number_format((float)$receipt['bonus_accrued'],2,',',' '),'0'),',') ?></strong></span>
                                <span><?= (int)$receipt['is_return']===1?'По оплате':'Списано' ?>: <strong><?= rtrim(rtrim(number_format((float)$receipt['bonus_spent'],2,',',' '),'0'),',') ?></strong></span>
                            </span>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
                <?php if (!$receipt_error && ($receipt_page>1 || $receipt_more)): ?>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:16px">
                    <?php if ($receipt_page>1): ?><a class="btn btn-secondary" href="cabinet.php?tab=receipts&amp;receipt_page=<?= $receipt_page-1 ?>">Назад</a><?php else: ?><span></span><?php endif; ?>
                    <span>Страница <?= $receipt_page ?></span>
                    <?php if ($receipt_more && $receipt_page<1000): ?><a class="btn btn-secondary" href="cabinet.php?tab=receipts&amp;receipt_page=<?= $receipt_page+1 ?>">Далее</a><?php else: ?><span></span><?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <?php endif; ?>
            <div class="cabinet-panel <?= $active_tab === 'security' ? 'active' : '' ?>">
                <div class="cabinet-panel-header">
                    <h2><i class="fa-solid fa-key" style="color: var(--gold-primary, #f59e0b); margin-right: 8px;"></i> Изменение пароля</h2>
                    <p>Для изменения пароля подтвердите текущий пароль</p>
                </div>

                <form method="POST"><?= pv_csrf_input() ?>
                    <div class="form-group">
                        <label class="form-label" for="current_password">Текущий пароль <span style="color:#ef4444;">*</span></label>
                        <input type="password" name="current_password" id="current_password" class="form-control" required autocomplete="current-password" placeholder="Введите текущий пароль" />
                    </div>

                    <hr style="border:none;border-top:1px solid var(--border-color, rgba(255,255,255,.1));margin:24px 0;" />

                    <div class="cabinet-form-grid">
                        <div class="form-group">
                            <label class="form-label" for="new_password">Новый пароль</label>
                            <input type="password" name="new_password" id="new_password" class="form-control" required placeholder="Минимум 6 символов" autocomplete="new-password" />
                        </div>
                        <div class="form-group" style="grid-column: 1 / -1;">
                            <label class="form-label" for="confirm_password">Подтвердите новый пароль</label>
                            <input type="password" name="confirm_password" id="confirm_password" class="form-control" required placeholder="Повторите новый пароль" autocomplete="new-password" />
                        </div>
                    </div>

                    <div class="cabinet-form-actions">
                        <button type="submit" name="update_credentials" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Обновить</button>
                    </div>
                </form>
            </div>

            <div class="cabinet-panel <?= $active_tab === 'favorites' ? 'active' : '' ?>">
                <div class="cabinet-panel-header">
                    <h2><i class="fa-solid fa-heart" style="color: var(--gold-primary, #f59e0b); margin-right: 8px;"></i> Избранное</h2>
                    <p>Ваши любимые сорта и наборы</p>
                </div>

                <?php if (!empty($favorites_list)): ?>
                <div class="favorites-grid">
                    <?php foreach ($favorites_list as $fav): ?>
                        <?php $fav_fallback = $fav['fallback'] ?? get_no_photo_url($fav['category_name'] ?? null); ?>
                        <div class="favorite-card" data-product-id="<?= (int)$fav['id'] ?>">
                            <a href="product.php?id=<?= (int)$fav['id'] ?>" class="favorite-card-img">
                                <img src="<?= htmlspecialchars($fav['image']) ?>" alt="<?= htmlspecialchars($fav['name']) ?>" loading="lazy" onerror="this.src='<?= $fav_fallback ?>'">
                            </a>
                            <button type="button" class="fav-btn active" data-product-id="<?= (int)$fav['id'] ?>" aria-label="Убрать из избранного" title="Убрать из избранного" onclick="toggleFavorite(<?= (int)$fav['id'] ?>, event)">
                                <i class="fa-solid fa-heart"></i>
                            </button>
                            <div class="favorite-card-body">
                                <a href="product.php?id=<?= (int)$fav['id'] ?>" class="favorite-card-title"><?= htmlspecialchars($fav['name']) ?></a>
                                <div class="favorite-card-meta"><?= htmlspecialchars($fav['category_name'] ?? '') ?></div>
                                <?php if ($prices_enabled): ?>
                                <div class="favorite-card-price"><?= number_format($fav['price'], 0, '', ' ') ?> ₽</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="cabinet-empty">
                    <i class="fa-solid fa-heart"></i>
                    <h3>Пока пусто</h3>
                    <p>Нажимайте на сердечко <i class="fa-regular fa-heart" style="color: var(--gold-primary);"></i> в карточках товаров, чтобы добавлять их в избранное.</p>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <footer class="site-footer">
        <div class="container">
            <div class="legal-warning-banner">
                <i class="fa-solid fa-triangle-exclamation"></i> ЧРЕЗМЕРНОЕ УПОТРЕБЛЕНИЕ АЛКОГОЛЯ ВРЕДИТ ВАШЕМУ ЗДОРОВЬЮ. ПРОДАЖА ЛИЦАМ ДО 18 ЛЕТ ЗАПРЕЩЕНА.
            </div>
            <div class="footer-grid">
                <div class="footer-col">
                    <div class="neon-logo" style="margin-bottom: 14px;">
                        <span class="logo-icon"><img src="brand/pivland-logo.webp" width="1198" height="1313" alt=""></span>
                        <span class="brand-name">ПИВЛЯНДИЯ</span>
                    </div>
                    <p style="color: var(--text-secondary); font-size: 0.88rem; line-height: 1.6;">
                        Сеть специализированных магазинов разливного и крафтового пива в Симферополе. Только свежие поставки с лучших пивоварен России.
                    </p>
                </div>
                <div class="footer-col">
                    <h4>Навигация</h4>
                    <ul class="footer-links">
                        <li><a href="catalog.php">Каталог сортов</a></li>
                        <?php if ($combos_enabled): ?>
                        <li><a href="index.php#combos-section">Комбо-наборы</a></li>
                        <?php endif; ?>
                        <li><a href="index.php#shops-section">Магазины Симферополя</a></li>
                    </ul>
                </div>
                <div class="footer-col">
                    <h4>Категории</h4>
                    <ul class="footer-links">
                        <li><a href="catalog.php">Всё пиво</a></li>
                        <li><a href="catalog.php">Светлые сорта</a></li>
                        <li><a href="catalog.php">Тёмные сорта</a></li>
                        <li><a href="catalog.php">Сидр и медовуха</a></li>
                        <li><a href="catalog.php">Рыба и закуски</a></li>
                    </ul>
                </div>
                <div class="footer-col">
                    <h4>Контакты сети</h4>
                    <div style="font-size: 0.9rem; color: var(--text-secondary); display: flex; flex-direction: column; gap: 8px;">
                        <div><i class="fa-solid fa-phone" style="color: var(--gold-primary); width: 20px;"></i> <a href="tel:+79180642817">+7 (918) 064-28-17</a></div>
                        <div><a href="https://t.me/pivland" target="_blank" style="color: inherit; text-decoration: none;"><i class="fa-brands fa-telegram" style="color: var(--gold-primary); width: 20px;"></i> Telegram</a></div>
                        <div><a href="https://max.ru/pivland" target="_blank" style="color: inherit; text-decoration: none;"><i class="fa-solid fa-comment-dots" style="color: var(--gold-primary); width: 20px;"></i> MAX</a></div>
                        <div><i class="fa-solid fa-location-dot" style="color: var(--gold-primary); width: 20px;"></i> г. Симферополь, 7 филиалов</div>
                        <div><i class="fa-regular fa-clock" style="color: var(--gold-primary); width: 20px;"></i> Ежедневно с 10:00 до 23:00</div>
                    </div>
                </div>
            </div>
            <div class="footer-bottom">
                &copy; <?= date('Y') ?> Сеть магазинов разливного пива «Пивляндия» (г. Симферополь). Все права защищены.
            </div>
        </div>
    </footer>

    <script>
    (function(){
        var wrap = document.getElementById('user-menu');
        if (wrap) {
            var toggle = wrap.querySelector('.user-menu-toggle');
            if (toggle) {
                toggle.addEventListener('click', function(e){
                    e.stopPropagation();
                    wrap.classList.toggle('open');
                });
            }
            document.addEventListener('click', function(){
                wrap.classList.remove('open');
            });
        }
    })();

    (function(){
        var wrapEl   = document.getElementById('dp-wrap');
        if (!wrapEl) return;
        var input    = document.getElementById('birth-display');
        var hidden   = document.getElementById('birth_date');
        var popup    = document.getElementById('dp-popup');
        var grid     = document.getElementById('dp-grid');
        var monthSel = document.getElementById('dp-month');
        var yearSel  = document.getElementById('dp-year');
        var prevBtn  = document.getElementById('dp-prev');
        var nextBtn  = document.getElementById('dp-next');
        var clearBtn = document.getElementById('dp-clear');
        var maxBtn   = document.getElementById('dp-max');
        var icon     = wrapEl.querySelector('.datepick-icon');

        var maxDate = new Date("<?= $maxBirthDateStr ?>T00:00:00");
        var minDate = new Date(1920, 0, 1);

        var selected = null;
        if (hidden.value) {
            var parts = hidden.value.split('-');
            if (parts.length === 3) {
                selected = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
            }
        }

        var view = selected
            ? new Date(selected.getFullYear(), selected.getMonth(), 1)
            : new Date(maxDate.getFullYear(), maxDate.getMonth(), 1);

        var months = ['Январь','Февраль','Март','Апрель','Май','Июнь','Июль','Август','Сентябрь','Октябрь','Ноябрь','Декабрь'];

        months.forEach(function(m, i){
            var o = document.createElement('option');
            o.value = i; o.textContent = m;
            monthSel.appendChild(o);
        });
        var minYear = 1920, maxYear = maxDate.getFullYear();
        for (var y = maxYear; y >= minYear; y--) {
            var o = document.createElement('option');
            o.value = y; o.textContent = y;
            yearSel.appendChild(o);
        }

        function pad(n){ return n < 10 ? '0' + n : '' + n; }
        function fmtDisplay(d){ return pad(d.getDate()) + '.' + pad(d.getMonth() + 1) + '.' + d.getFullYear(); }
        function fmtValue(d){ return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
        function daysInMonth(y, m){ return new Date(y, m + 1, 0).getDate(); }

        function render() {
            monthSel.value = view.getMonth();
            yearSel.value  = view.getFullYear();
            grid.innerHTML = '';

            var first = new Date(view.getFullYear(), view.getMonth(), 1);
            var startDay = (first.getDay() + 6) % 7;
            var totalDays = daysInMonth(view.getFullYear(), view.getMonth());
            var today = new Date(); today.setHours(0,0,0,0);

            for (var i = 0; i < startDay; i++) {
                var empty = document.createElement('div');
                empty.className = 'dp-cell dp-empty';
                grid.appendChild(empty);
            }

            for (var d = 1; d <= totalDays; d++) {
                var cell = document.createElement('button');
                cell.type = 'button';
                cell.className = 'dp-cell';
                cell.textContent = d;

                var cellDate = new Date(view.getFullYear(), view.getMonth(), d);
                var disabled = cellDate > maxDate || cellDate < minDate;

                if (disabled) cell.classList.add('dp-disabled');
                if (!disabled && cellDate.getTime() === today.getTime()) cell.classList.add('dp-today');
                if (selected && cellDate.getTime() === selected.getTime()) cell.classList.add('dp-selected');

                if (disabled) {
                    cell.disabled = true;
                } else {
                    (function(cd){
                        cell.addEventListener('click', function(){
                            selected = cd;
                            hidden.value = fmtValue(cd);
                            input.value  = fmtDisplay(cd);
                            closePopup();
                        });
                    })(cellDate);
                }
                grid.appendChild(cell);
            }
        }

        function openPopup(){ popup.classList.add('open'); render(); }
        function closePopup(){ popup.classList.remove('open'); }

        input.addEventListener('click', function(e){
            e.stopPropagation();
            if (popup.classList.contains('open')) closePopup(); else openPopup();
        });
        icon.addEventListener('click', function(e){
            e.stopPropagation();
            if (popup.classList.contains('open')) closePopup(); else openPopup();
        });
        document.addEventListener('click', function(e){
            if (!wrapEl.contains(e.target) && !popup.contains(e.target)) closePopup();
        });

        prevBtn.addEventListener('click', function(){ view.setMonth(view.getMonth() - 1); render(); });
        nextBtn.addEventListener('click', function(){ view.setMonth(view.getMonth() + 1); render(); });
        monthSel.addEventListener('change', function(){ view.setMonth(parseInt(monthSel.value, 10)); render(); });
        yearSel.addEventListener('change', function(){ view.setFullYear(parseInt(yearSel.value, 10)); render(); });

        clearBtn.addEventListener('click', function(){
            selected = null;
            hidden.value = '';
            input.value = '';
            closePopup();
        });
        maxBtn.addEventListener('click', function(){
            selected = new Date(maxDate.getTime());
            hidden.value = fmtValue(selected);
            input.value  = fmtDisplay(selected);
            view = new Date(selected.getFullYear(), selected.getMonth(), 1);
            closePopup();
        });
    })();
    </script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <div class="qr-lightbox" id="qr-lightbox" aria-hidden="true">
        <div class="qr-lightbox-card" role="dialog" aria-modal="true" aria-label="QR-код">
            <button type="button" class="qr-lightbox-close" aria-label="Закрыть">&times;</button>
            <h3 id="qr-lightbox-title" style="margin:0;font-size:1.15rem;">QR-код</h3>
            <div class="qr-lightbox-code" id="qr-lightbox-code"></div>
            <div class="qr-lightbox-hint">Нажмите вне окна или на крестик, чтобы закрыть</div>
        </div>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded',function(){
      if(typeof QRCode==='undefined') return;
      document.querySelectorAll('[data-qr]').forEach(function(el){
        var qrSize=el.classList.contains('pv-wallet-qr')?160:100;
        new QRCode(el,{text:el.getAttribute('data-qr'),width:qrSize,height:qrSize,correctLevel:QRCode.CorrectLevel.M});
        if(el.classList.contains('loyalty-promo-qr'))el.removeAttribute('title');
      });
      var lightbox=document.getElementById('qr-lightbox');var target=document.getElementById('qr-lightbox-code');var modalTitle=document.getElementById('qr-lightbox-title');if(!lightbox||!target)return;function closeQr(){lightbox.classList.remove('active');lightbox.setAttribute('aria-hidden','true');target.innerHTML='';document.body.style.overflow='';}document.querySelectorAll('.loyalty-qr-open,.loyalty-promo-qr').forEach(function(trigger){trigger.addEventListener('click',function(){target.innerHTML='';new QRCode(target,{text:trigger.getAttribute('data-qr'),width:320,height:320,correctLevel:QRCode.CorrectLevel.H});target.removeAttribute('title');if(modalTitle)modalTitle.textContent=trigger.classList.contains('loyalty-promo-qr')?'Промокод':'QR-код';lightbox.classList.add('active');lightbox.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';});});
      lightbox.querySelector('.qr-lightbox-close').addEventListener('click',closeQr);
      lightbox.addEventListener('click',function(e){if(e.target===lightbox)closeQr();});
      document.addEventListener('keydown',function(e){if(e.key==='Escape'&&lightbox.classList.contains('active'))closeQr();});
    });
    </script>
    <script>
    (function(){
      const url=new URL(location.href),focus=url.searchParams.get('prize_focus');
      if(url.searchParams.get('tab')!=='loyalty'||!/^[a-f0-9]{64}$/.test(focus||''))return;
      const card=document.getElementById('promo-'+focus);
      // The target comes only from the current user's rendered promo list.
      if(!card)return;
      document.documentElement.classList.add('pv-prize-arrival');
      const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;
      url.searchParams.delete('prize_focus');
      try{history.replaceState(history.state,'',url.pathname+url.search+url.hash);}catch(e){}
      function start(){
        requestAnimationFrame(()=>requestAnimationFrame(()=>{
          card.scrollIntoView({behavior:reduced?'instant':'smooth',block:'center',inline:'nearest'});
          let done=false,timeout,frame;
          const beginPulse=()=>{
            if(done)return;done=true;clearTimeout(timeout);cancelAnimationFrame(frame);
            card.classList.add('is-prize-focus');
            const clean=()=>card.classList.remove('is-prize-focus');
            card.addEventListener('animationend',e=>{if(e.target===card&&e.animationName==='pvPrizePulse')clean();},{once:true});
            setTimeout(clean,3100);
          };
          if(reduced){beginPulse();return;}
          let last=card.getBoundingClientRect().top,stable=0,steps=0;
          function wait(){
            const r=card.getBoundingClientRect(),top=r.top;
            stable=Math.abs(top-last)<.5?stable+1:0;last=top;steps++;
            if(steps>8&&stable>=6&&r.bottom>0&&r.top<innerHeight){beginPulse();return;}
            frame=requestAnimationFrame(wait);
          }
          frame=requestAnimationFrame(wait);timeout=setTimeout(beginPulse,1600);
        }));
      }
      if(document.readyState==='complete')start();else window.addEventListener('load',start,{once:true});
    })();
    </script>
    <script src="script.js?v=<?= @filemtime('script.js') ?: time() ?>"></script>
    <script>
        window.pricesEnabled = <?= $prices_enabled ? 'true' : 'false' ?>;
        window.stockSummary = <?= json_encode($favorites_stock_summary, JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
    </script>
    <script src="stock-widget.js?v=<?= @filemtime('stock-widget.js') ?: time() ?>"></script>
<style>
.favorite-product-picker{position:relative;width:100%}.favorite-product-current{display:flex;align-items:center;gap:10px;width:100%;padding:8px 12px;border:1px solid var(--border-color);border-radius:9px;background:var(--card-bg,#202938);color:inherit;text-align:left;cursor:pointer}.favorite-product-current img{width:48px;height:48px;object-fit:cover;border-radius:7px}.favorite-product-current span{flex:1}.favorite-product-menu{display:none;position:absolute;z-index:10010;top:calc(100% + 4px);left:0;width:100%;max-height:300px;overflow:auto;padding:6px;border:1px solid var(--border-color);border-radius:10px;background:#202938;box-shadow:0 12px 28px rgba(0,0,0,.4)}.favorite-product-picker.open .favorite-product-menu{display:block}.favorite-product-option{display:flex;align-items:center;gap:10px;width:100%;padding:7px;border:0;border-radius:7px;background:transparent;color:#fff;text-align:left;cursor:pointer}.favorite-product-option:hover{background:rgba(255,255,255,.1)}.favorite-product-option img{width:48px;height:48px;object-fit:cover;border-radius:7px}
.loyalty-gift-modal{display:none;position:fixed;inset:0;z-index:10050;background:rgba(0,0,0,.72);align-items:center;justify-content:center;padding:18px}.loyalty-gift-modal.open{display:flex}.loyalty-gift-modal-card{position:relative;width:min(340px,92vw);padding:20px;border-radius:16px;background:#202938;border:1px solid rgba(255,255,255,.14);box-shadow:0 18px 50px rgba(0,0,0,.5);display:flex;flex-direction:column;align-items:center;gap:10px;text-align:center}.loyalty-gift-modal-card img{width:190px;height:190px;object-fit:cover;border-radius:12px}.loyalty-gift-modal-card strong{font-size:1.05rem}.loyalty-gift-close{position:absolute;right:9px;top:7px;border:0;background:transparent;color:#fff;font-size:28px;cursor:pointer}
</style>
<script>
document.addEventListener('DOMContentLoaded',function(){
 document.querySelectorAll('.favorite-product-picker').forEach(function(p){var hidden=p.querySelector('input[type=hidden]'),current=p.querySelector('.favorite-product-current'),label=current.querySelector('span'),image=current.querySelector('img');current.addEventListener('click',function(){p.classList.toggle('open')});p.querySelectorAll('.favorite-product-option').forEach(function(o){o.addEventListener('click',function(){hidden.value=o.dataset.id;label.textContent=o.dataset.name;image.src=o.querySelector('img').src;image.hidden=false;p.closest('form').querySelector('[name=choose_favorite_drink]').disabled=false;p.classList.remove('open')})});document.addEventListener('click',function(e){if(!p.contains(e.target))p.classList.remove('open')})});
 document.querySelectorAll('.loyalty-gift-btn').forEach(function(b){var modal=b.closest('.loyalty-progress-card').querySelector('.loyalty-gift-modal'),close=modal&&modal.querySelector('.loyalty-gift-close');b.addEventListener('click',function(){if(document.querySelector('.loyalty-gift-modal.open'))return;if(b.classList.contains('reward-ready')){if(b.disabled)return;b.disabled=true;var f=document.createElement('form');f.method='POST';f.action='cabinet.php?tab=loyalty';for(var pair of [['claim_reward',b.dataset.category],['loyalty_csrf',<?= json_encode($_SESSION['loyalty_csrf']) ?>]]){var input=document.createElement('input');input.type='hidden';input.name=pair[0];input.value=pair[1];f.appendChild(input)}document.body.appendChild(f);f.submit();return}if(modal){modal.classList.add('open');modal.setAttribute('aria-hidden','false');var rect=b.getBoundingClientRect();var w=Math.min(120,window.innerWidth-24);modal.style.left=Math.max(12,Math.min(window.innerWidth-w-12,rect.left+rect.width/2-w/2))+'px';modal.style.top=Math.max(12,Math.min(window.innerHeight-modal.offsetHeight-12,rect.top-modal.offsetHeight-12))+'px'}});if(close)close.addEventListener('click',function(){modal.classList.remove('open');modal.setAttribute('aria-hidden','true');document.body.style.overflow='' });if(modal)modal.addEventListener('click',function(e){if(e.target===modal){modal.classList.remove('open');modal.setAttribute('aria-hidden','true');document.body.style.overflow=''}})});
 document.addEventListener('click',function(e){var m=document.querySelector('.loyalty-gift-modal.open');if(!m)return;e.preventDefault();e.stopImmediatePropagation();m.classList.remove('open');m.setAttribute('aria-hidden','true');},true);
window.addEventListener('resize',function(){document.querySelectorAll('.loyalty-gift-modal.open').forEach(function(m){m.classList.remove('open');m.setAttribute('aria-hidden','true')})});
window.addEventListener('scroll',function(){document.querySelectorAll('.loyalty-gift-modal.open').forEach(function(m){m.classList.remove('open');m.setAttribute('aria-hidden','true')})},{passive:true,capture:true});
});
</script>

<style>
/* Выпадающие панели поверх карточек и таблиц */
.dropdown-portal-panel{position:fixed!important;z-index:2147483000!important;max-height:min(340px,calc(100vh - 24px))!important;overflow-y:auto!important;overscroll-behavior:contain;scrollbar-width:thin;scrollbar-color:#b7791f #171d29}
.dropdown-portal-panel::-webkit-scrollbar{width:8px}
.dropdown-portal-panel::-webkit-scrollbar-track{background:#171d29;border-radius:10px}
.dropdown-portal-panel::-webkit-scrollbar-thumb{background:linear-gradient(180deg,#fbbf24,#92400e);border:2px solid #171d29;border-radius:10px}
.dropdown-portal-panel::-webkit-scrollbar-thumb:hover{background:linear-gradient(180deg,#fcd34d,#b45309)}
</style>
<script>
document.addEventListener('DOMContentLoaded',function(){
 const configs=[
  {trigger:'.favorite-product-current',panel:'.favorite-product-menu',kind:'favorite'},
  {trigger:'#birth-display, #dp-wrap .datepick-icon',panel:'#dp-popup',kind:'date'}
 ];
 const records=[];
 configs.forEach(cfg=>document.querySelectorAll(cfg.trigger).forEach(trigger=>{
  const owner=trigger.closest('.favorite-product-picker,.datepick');
  const panel=owner&&owner.querySelector(cfg.panel);
  if(!panel)return;
  const placeholder=document.createComment('dropdown-position');
  panel.parentNode.insertBefore(placeholder,panel);
  panel.classList.add('dropdown-portal-panel');
  panel.style.display='none';
  document.body.appendChild(panel);
  const rec={cfg,trigger,owner,panel,placeholder,open:false};records.push(rec);
  function place(){
   const r=trigger.getBoundingClientRect(),vw=document.documentElement.clientWidth,vh=document.documentElement.clientHeight;
   const width=Math.min(Math.max(r.width,cfg.kind==='date'?320:260),vw-20);
   let left=Math.max(10,Math.min(r.left,vw-width));
   const below=vh-r.bottom-10,above=r.top-10;
   const maxH=Math.max(150,Math.min(340,Math.max(below,above)));
   const useAbove=below<Math.min(220,above);
   panel.style.width=width+'px';panel.style.left=left+'px';
   panel.style.maxHeight=maxH+'px';
   panel.style.top=(useAbove?Math.max(10,r.top-maxH-8):r.bottom+6)+'px';
  }
  function close(){rec.open=false;panel.style.display='none';if(cfg.kind==='favorite')owner.classList.remove('open');if(cfg.kind==='date')panel.classList.remove('open');}
  function open(){records.forEach(x=>{if(x!==rec)x.close()});rec.open=true;panel.style.display='block';if(cfg.kind==='date')panel.classList.add('open');place();}
  rec.close=close;rec.openPanel=open;rec.place=place;
  if(cfg.kind==='favorite'){trigger.addEventListener('click',function(e){e.preventDefault();e.stopImmediatePropagation();e.stopPropagation();rec.open?close():open();},{capture:true});}else{const observer=new MutationObserver(()=>{if(panel.classList.contains('open')){rec.open=true;panel.style.display='block';place()}else if(rec.open)close()});observer.observe(panel,{attributes:true,attributeFilter:['class']});}
  panel.addEventListener('click',function(e){
   if(cfg.kind==='favorite'){
    const option=e.target.closest('.favorite-product-option');
    if(option){const hidden=owner.querySelector('input[type=hidden]'),label=owner.querySelector('.favorite-product-current span'),image=owner.querySelector('.favorite-product-current img'),optionImage=option.querySelector('img');if(hidden)hidden.value=option.dataset.id;if(label)label.textContent=option.dataset.name;if(image&&optionImage){image.src=optionImage.src;image.hidden=false;}const save=owner.closest('form').querySelector('[name=choose_favorite_drink]');if(save)save.disabled=false;close();}
   }
  });
  if(cfg.kind==='date'){
   const observer=new MutationObserver(()=>{if(panel.classList.contains('open')){panel.style.display='block';place()}else if(rec.open)close()});
   observer.observe(panel,{attributes:true,attributeFilter:['class']});
  }
 }));
 document.addEventListener('click',function(e){records.forEach(r=>{if(r.open&&!r.panel.contains(e.target)&&!r.trigger.contains(e.target))r.close()})});
 document.addEventListener('keydown',e=>{if(e.key==='Escape')records.forEach(r=>r.close())});
 window.addEventListener('resize',()=>records.forEach(r=>{if(r.open)r.place()}));
 window.addEventListener('scroll',()=>records.forEach(r=>{if(r.open)r.place()}),true);
});
</script>

<style>
.loyalty-gift-product-link{display:flex;flex-direction:column;align-items:center;gap:10px;width:100%;color:inherit;text-decoration:none;cursor:pointer;border-radius:12px;padding:4px;transition:background .2s,transform .2s}
.loyalty-gift-product-link:hover{background:rgba(34,197,94,.08);transform:translateY(-2px)}
.loyalty-gift-product-link img{pointer-events:none}
.loyalty-gift-product-link strong{font-size:1.08rem;text-align:center}
.loyalty-gift-product-link span{color:var(--text-secondary);font-size:.9rem}
.loyalty-gift-product-link small{color:#4ade80;font-size:.78rem;margin-top:2px}
.loyalty-gift-product-link:focus-visible{outline:2px solid #22c55e;outline-offset:3px}
@media(prefers-reduced-motion:reduce){.loyalty-gift-btn{animation:none}}
</style>
<?php include __DIR__.'/mobile_nav.php'; ?>
<?php if($rewardFlight): ?>
<script>
window.addEventListener('load',function(){
const flight=<?= json_encode($rewardFlight,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
if(!flight.ids.length){alert('Подарок пока недоступен. Попробуйте позже.');return}
const chest=document.querySelector('#pv-achievement-'+flight.category+' .pv-ach-chest');
const origin=chest&&chest.getBoundingClientRect();
const panel=document.getElementById('cabinet-promos-panel');if(panel){document.querySelectorAll('.cabinet-panel.active').forEach(p=>p.classList.remove('active'));panel.classList.add('active');document.body.dataset.cabinet='promos';document.querySelectorAll('.cabinet-nav-item,.user-menu-item').forEach(a=>{if(a.href&&a.href.includes('cabinet.php?tab=')){const on=a.href.includes('tab=promos');a.classList.toggle('active',on);if(on)a.setAttribute('aria-current','page');else a.removeAttribute('aria-current')}});history.replaceState(null,'','cabinet.php?tab=promos');}
for(const id of flight.ids){const card=document.getElementById('promo-'+id);if(!card)continue;const qr=card.querySelector('.loyalty-promo-qr');if(chest&&qr&&typeof QRCode!=='undefined'&&!matchMedia('(prefers-reduced-motion: reduce)').matches){const a=origin,b=qr.getBoundingClientRect();const fly=document.createElement('div');Object.assign(fly.style,{position:'fixed',left:a.left+'px',top:a.top+'px',zIndex:11000,background:'white',padding:'5px',pointerEvents:'none'});document.body.appendChild(fly);new QRCode(fly,{text:qr.dataset.qr,width:80,height:80});const anim=fly.animate([{transform:'scale(.2)',opacity:0},{transform:'translate(0,-45px) scale(1)',opacity:1,offset:.3},{transform:'translate('+(b.left-a.left)+'px,'+(b.top-a.top)+'px) scale(1)',opacity:1}],{duration:1100,easing:'ease-in-out'});anim.onfinish=()=>{fly.remove();card.classList.add('is-prize-focus');card.scrollIntoView({behavior:'smooth',block:'center'})}}else{card.classList.add('is-prize-focus');card.scrollIntoView({block:'center'})}}
});
</script>
<?php endif; ?>
<?php if ($active_tab === 'gold' && ($error || $message)): ?>
<style>
.pv-market-notice{position:fixed;left:var(--pv-notice-x,50%);top:var(--pv-notice-y,50%);translate:-50% -50%;z-index:12000;width:min(380px,calc(100vw - 32px));box-sizing:border-box;display:flex;align-items:flex-start;gap:12px;padding:16px;border:1px solid #a47737;border-radius:16px;background:#282016;color:#f5e7cc;box-shadow:0 12px 40px #0008;animation:pvNoticeIn .25s ease-out}
.pv-market-notice.is-error{border-color:#a34e49}.pv-market-notice>i{font-size:23px;color:#75d69a;margin-top:3px}.pv-market-notice.is-error>i{color:#ff8980}.pv-market-notice-copy{flex:1;min-width:0}.pv-market-notice-copy strong{display:block;margin-bottom:5px;font-size:15px}.pv-market-notice-copy p{margin:0;font-size:13px;line-height:1.5}.pv-market-notice button{background:none;border:0;color:inherit;cursor:pointer;font-size:20px;padding:0 4px;line-height:1}.pv-market-notice button:focus-visible{outline:2px solid #e8bb67}
@keyframes pvNoticeIn{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}

@media(prefers-reduced-motion:reduce){.pv-market-notice{animation:none}}
</style>
<div id="pv-market-notice" class="pv-market-notice <?= $error ? 'is-error' : '' ?>" role="<?= $error ? 'alert' : 'status' ?>">
<i aria-hidden="true" class="fa-solid <?= $error ? 'fa-circle-exclamation' : 'fa-circle-check' ?>"></i>
<div class="pv-market-notice-copy"><strong><?= $error ? 'Покупка не выполнена' : 'Покупка' ?></strong><p><?= htmlspecialchars($error ?: $message, ENT_QUOTES, 'UTF-8') ?></p></div>
<button type="button" aria-label="Закрыть уведомление" id="pv-market-notice-close">&times;</button>
</div>
<script>
(function(){const n=document.getElementById('pv-market-notice');const close=document.getElementById('pv-market-notice-close');if(!n||!close)return;const panel=document.querySelector('.cabinet-main');const position=()=>{if(!panel)return;const r=panel.getBoundingClientRect();const top=Math.max(16,r.top),bottom=Math.min(window.innerHeight-16,r.bottom);n.style.setProperty('--pv-notice-x',(r.left+r.width/2)+'px');n.style.setProperty('--pv-notice-y',(bottom>top?(top+bottom)/2:window.innerHeight/2)+'px')};position();window.addEventListener('resize',position);window.addEventListener('scroll',position,{passive:true});let timer;const hide=()=>{clearTimeout(timer);window.removeEventListener('resize',position);window.removeEventListener('scroll',position);n.remove()};const start=()=>{clearTimeout(timer);timer=setTimeout(hide,6500)};close.addEventListener('click',hide);n.addEventListener('mouseenter',()=>clearTimeout(timer));n.addEventListener('mouseleave',start);n.addEventListener('focusin',()=>clearTimeout(timer));n.addEventListener('focusout',start);start()})();
</script>
<?php endif; ?>
</body>
</html>
