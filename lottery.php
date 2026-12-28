<?php
// Included only by authenticated cabinet/admin pages.
if (!defined('DB_NAME')) { http_response_code(403); exit; }
function lottery_db(): PDO {
    static $p;
    if (!$p) $p=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    return $p;
}
function lottery_e($s): string {return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function lottery_csrf(): string {
    if (empty($_SESSION['lottery_csrf'])) $_SESSION['lottery_csrf']=bin2hex(random_bytes(32));
    return $_SESSION['lottery_csrf'];
}
function lottery_check_csrf(): void {
    $v=$_POST['lottery_csrf']??'';
    if (!is_string($v)||!hash_equals(lottery_csrf(),$v)) throw new RuntimeException('Обновите страницу и повторите попытку.');
}
function lottery_timezone(): DateTimeZone {return new DateTimeZone('Europe/Simferopol');}
function lottery_today(): string {return (new DateTimeImmutable('now',lottery_timezone()))->format('Y-m-d');}
function lottery_play_day(): string {return lottery_today();}
// Receipt timestamps are local store calendar times. Use a half-open interval.
function lottery_receipt_bounds(string $day): array {
    $end=new DateTimeImmutable($day.' 00:00:00',lottery_timezone());
    return [$end->modify('-1 day')->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s')];
}
function lottery_one(PDO $p,string $sql,array $args=[]): ?array {
    $q=$p->prepare($sql);$q->execute($args);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function lottery_settings(PDO $p,bool $lock=false): array {
    $s=lottery_one($p,'SELECT * FROM lottery_settings WHERE id=1'.($lock?' FOR UPDATE':''));
    if (!$s) throw new RuntimeException('Розыгрыш ещё не настроен.');
    return $s;
}
// Allocation and the draw must commit together, across schemas on one server.
function lottery_promo_table(): string {return '`u1677858_1c`.`promo_codes`';}
function lottery_template_table(): string {return '`u1677858_1c`.`promo_templates`';}
function lottery_pool_config(PDO $p): array {
    $q=$p->query("SELECT setting_key,setting_value FROM settings WHERE setting_key IN ('lottery_prize_template_guid','lottery_prize_valid_days')");
    $v=$q->fetchAll(PDO::FETCH_KEY_PAIR);
    $guid=strtolower(trim((string)($v['lottery_prize_template_guid']??'')));
    $days=filter_var($v['lottery_prize_valid_days']??7,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>365]]);
    return ['guid'=>preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$guid)?$guid:'','days'=>$days===false?7:$days];
}
function lottery_pool_free_where(): string {
    return "pc.status='active' AND pc.user_id IS NULL AND pc.reservation_id IS NULL
      AND pc.promo_type IN ('gift','gift_group','discount') AND pc.site_managed=1
      AND pc.template_guid IS NOT NULL AND pc.template_version>0
      AND pc.valid_from IS NULL AND pc.valid_until IS NULL
      AND CHAR_LENGTH(pc.code)=10 AND OCTET_LENGTH(pc.code)=10
      AND pc.code REGEXP '^[A-Z0-9]{10}$'
      AND NOT EXISTS (SELECT 1 FROM lottery_spins ls WHERE BINARY ls.prize_code=BINARY pc.code)
      AND NOT EXISTS (SELECT 1 FROM loyalty_promocodes lp WHERE BINARY lp.code=BINARY pc.code)";
}
function lottery_template(PDO $p,string $guid,bool $lock=false): ?array {
    if ($guid==='') return null;
    return lottery_one($p,'SELECT template_guid,name,is_active,current_version,active_version,min_stock,target_stock,auto_replenish FROM '.lottery_template_table().' WHERE template_guid=?'.($lock?' LOCK IN SHARE MODE':''),[$guid]);
}
function lottery_pool_where(): string {
    return lottery_pool_free_where().' AND pc.template_guid=? AND pc.template_version=?';
}
function lottery_pool_options(PDO $p): array {
    $q=$p->query("SELECT t.template_guid,t.name,t.is_active,t.current_version,t.active_version,t.auto_replenish,t.min_stock,t.target_stock,
        (SELECT COUNT(*) FROM ".lottery_promo_table()." pc WHERE ".lottery_pool_free_where()." AND pc.template_guid=t.template_guid AND pc.template_version=t.active_version) AS available,
        (SELECT COUNT(*) FROM ".lottery_promo_table()." pc WHERE ".lottery_pool_free_where()." AND pc.template_guid=t.template_guid AND pc.template_version=t.current_version) AS current_free
        FROM ".lottery_template_table()." t ORDER BY t.is_active DESC,t.name,t.template_guid");
    return $q->fetchAll(PDO::FETCH_ASSOC);
}
function lottery_pool_count(PDO $p,array $cfg): int {
    $t=lottery_template($p,$cfg['guid']);
    if (!$t||!(int)$t['is_active']||(int)$t['active_version']<1) return 0;
    $r=lottery_one($p,'SELECT COUNT(*) AS n FROM '.lottery_promo_table().' pc WHERE '.lottery_pool_where(),[$cfg['guid'],(int)$t['active_version']]);
    return (int)$r['n'];
}
function lottery_pool_write_check(PDO $p): void {
    // Check column-level grants without updating any rows.
    $p->exec('UPDATE '.lottery_promo_table().' SET user_id=user_id,valid_from=valid_from,valid_until=valid_until WHERE 1=0');
}
function lottery_pool_candidate(PDO $p): array {
    if (!$p->inTransaction()) throw new LogicException('Promo allocation requires a transaction');
    $cfg=lottery_pool_config($p);
    // Shared lock serializes issuance against publication/activation in 1C.
    $t=lottery_template($p,$cfg['guid'],true);
    if (!$t||!(int)$t['is_active']||(int)$t['active_version']<1) throw new RuntimeException('Призы временно недоступны. Попытки сохранены.');
    lottery_pool_write_check($p);
    $r=lottery_one($p,'SELECT pc.code,pc.template_guid,pc.template_version FROM '.lottery_promo_table().' pc WHERE '.lottery_pool_where().' ORDER BY pc.queue_at ASC, pc.id ASC LIMIT 1 FOR UPDATE',[$cfg['guid'],(int)$t['active_version']]);
    if (!$r || !preg_match('/^[A-Z0-9]{10}$/D',(string)$r['code'])) throw new RuntimeException('Призы временно недоступны. Попытки сохранены.');
    $r['days']=$cfg['days'];
    return $r;
}
function lottery_pool_assign(PDO $p,array $candidate,int $uid,string $playDay): void {
    $days=(int)$candidate['days'];
    if (!$p->inTransaction()||$days<1||$days>365) throw new LogicException('Invalid promo allocation');
    $now=new DateTimeImmutable('now',lottery_timezone());
    $from=$now->format('Y-m-d');
    if ($from!==$playDay) throw new RuntimeException('Наступил новый день. Обновите страницу.');
    $until=$now->modify('+'.($days-1).' days')->format('Y-m-d');
    $q=$p->prepare('UPDATE '.lottery_promo_table()." SET user_id=?,valid_from=?,valid_until=? WHERE code=? AND template_guid=? AND template_version=? AND status='active' AND site_managed=1 AND user_id IS NULL AND reservation_id IS NULL AND valid_from IS NULL AND valid_until IS NULL");
    $q->execute([$uid,$from,$until,$candidate['code'],$candidate['template_guid'],$candidate['template_version']]);
    if ($q->rowCount()!==1) throw new RuntimeException('Не удалось выдать приз. Попытки сохранены.');
}
function lottery_pool_gate(PDO $p,array $state): array {
    if (empty($state['available'])) return $state;
    try {
        $cfg=lottery_pool_config($p);
        if (lottery_pool_count($p,$cfg)>0) return $state;
    } catch (Throwable $e) {error_log('Lottery promo pool: '.get_class($e));}
    $state['available']=false;$state['reason']='Призы временно недоступны. Попытки сохранены.';
    return $state;
}
function lottery_mode(PDO $p,int $uid): string {
    $r=lottery_one($p,'SELECT mode FROM lottery_user_settings WHERE user_id=?',[$uid]);
    return $r['mode']??'normal';
}
require_once __DIR__.'/loyalty_1c.php';
require_once __DIR__.'/registration_card.php';
function lottery_card(int $uid): ?array {
    $card=lottery_one(loyalty1c_db(),"SELECT user_id,card_guid,owner_guid,birth_date FROM loyalty_cards_1c WHERE user_id=? AND is_active=1",[$uid]);
    if (!$card||!pv_reg_guid($card['card_guid'])) return null;
    // Keep an existing 1C DOB authoritative; reserve cards have no 1C owner/DOB.
    if (empty($card['birth_date'])||$card['birth_date']==='0000-00-00')
        $card['birth_date']=lottery_one(lottery_db(),'SELECT birth_date FROM users WHERE id=?',[$uid])['birth_date']??null;
    return $card;
}
function lottery_identity(array $card): string {
    return strtolower(pv_reg_guid($card['owner_guid']??null)?$card['owner_guid']:$card['card_guid']);
}
function lottery_day_matches(array $card,array $day): bool {
    return $day['owner_guid']===lottery_identity($card)||$day['owner_guid']===strtolower($card['card_guid']);
}
function lottery_adult(?array $card): bool {
    if (!$card||empty($card['birth_date'])) return false;
    try {pv_reg_birth_date($card['birth_date']);return true;}catch(InvalidArgumentException $e){return false;}
}
function lottery_receipts(array $card,array $s,string $day): array {
    [$from,$to]=lottery_receipt_bounds($day);
    $r=lottery_one(loyalty1c_db(),"SELECT COALESCE(SUM(FLOOR(GREATEST(eligible_amount,0)/?)),0) AS units,COALESCE(SUM(GREATEST(eligible_amount,0)),0) AS amount FROM loyalty_receipts r JOIN loyalty_cards_1c c ON ".loyalty1c_receipt_join()." WHERE c.user_id=? AND c.card_guid=? AND c.is_active=1 AND r.is_cancelled=0 AND r.is_return=0 AND r.receipt_date>=? AND r.receipt_date<?",[$s['step_amount'],$card['user_id'],$card['card_guid'],$from,$to]);
    return ['units'=>(int)$r['units'],'amount'=>$r['amount']];
}
function lottery_boost_config(array $s): array {
    $codes=preg_split('/[\r\n,;]+/u',(string)($s['boost_codes']??''),-1,PREG_SPLIT_NO_EMPTY);
    $codes=array_values(array_unique(array_filter(array_map('trim',$codes?:[]),static function($v){return $v!=='';})));
    return ['enabled'=>!empty($s['boost_enabled'])&&count($codes)>0,'codes'=>$codes,'title'=>trim((string)($s['boost_title']??''))];
}
function lottery_boost_total(array $card,array $s,string $day,$stepAmount): int {
    $cfg=lottery_boost_config($s);
    if (!$cfg['enabled']) return 0;
    try {
        $p=loyalty1c_db();
        if (!$p->query("SHOW COLUMNS FROM loyalty_receipts LIKE 'lottery_items_json'")->fetch()) return 0;
        [$from,$to]=lottery_receipt_bounds($day);
        $q=$p->prepare('SELECT lottery_items_json FROM loyalty_receipts r JOIN loyalty_cards_1c c ON '.loyalty1c_receipt_join().' WHERE c.user_id=? AND c.card_guid=? AND c.is_active=1 AND r.is_return=0 AND r.is_cancelled=0 AND r.receipt_date>=? AND r.receipt_date<? AND r.eligible_amount>=? AND r.lottery_items_json IS NOT NULL');
        $q->execute([$card['user_id'],$card['card_guid'],$from,$to,$stepAmount]);
        $total=0;
        while($r=$q->fetch(PDO::FETCH_ASSOC)){
            $items=json_decode($r['lottery_items_json'],true);
            if(!is_array($items))continue;
            $byCode=[];
            foreach($items as $item){
                if(!is_array($item))continue;
                $code=(string)($item['code']??'');
                $qty=(float)($item['quantity']??0);
                if(in_array($code,$cfg['codes'],true)&&is_finite($qty)&&$qty>0) $byCode[$code]=($byCode[$code]??0)+$qty;
            }
            foreach($byCode as $qty) $total+=(int)floor($qty+0.000000001);
        }
        return $total;
    } catch(Throwable $e){error_log('Lottery boost check: '.get_class($e));}
    return 0;
}
function lottery_boost_left(PDO $p,array $card,array $s,string $day,$stepAmount,?int $dayId=null): int {
    if (!lottery_boost_config($s)['enabled']) return 0;
    // Without persisted consumption, never permit a boost.
    static $hasBoosted=null;
    if ($hasBoosted===null) $hasBoosted=(bool)$p->query("SHOW COLUMNS FROM lottery_spins LIKE 'boosted'")->fetch(PDO::FETCH_ASSOC);
    if (!$hasBoosted) return 0;
    $total=lottery_boost_total($card,$s,$day,$stepAmount);
    if ($total<1) return 0;
    $used=0;
    if ($dayId!==null) {
        $r=lottery_one($p,'SELECT COUNT(*) AS used FROM lottery_spins WHERE day_id=? AND boosted=1',[$dayId]);
        $used=(int)($r['used']??0);
    }
    return max(0,$total-$used);
}
function lottery_state(int $uid): array {
    $p=lottery_db();$s=lottery_settings($p);$mode=lottery_mode($p,$uid);
    $base=['settings'=>$s,'mode'=>$mode,'day'=>lottery_play_day(),'available'=>false,'reason'=>'','units'=>0,'left'=>0,'amount'=>0,'locked'=>'','step'=>(int)$s['step_chance'],'max'=>(int)$s['max_chance'],'prize'=>$s['prize_title'],'step_amount'=>$s['step_amount'],'boost_left'=>0];
    if (in_array($mode,['test_win','test_loss'],true)) return array_merge($base,['available'=>true,'units'=>1,'left'=>1,'test'=>true]);
    if ($mode==='excluded') return array_merge($base,['reason'=>'Участие в акции для вашей карты недоступно.']);
    if (!(int)$s['enabled']) return array_merge($base,['reason'=>'Розыгрыш пока не проводится.']);
    $card=lottery_card($uid);
    if (!lottery_adult($card)) return array_merge($base,['reason'=>'Для участия нужна привязанная карта с указанной датой рождения (18+).']);
    $d=lottery_one($p,'SELECT * FROM lottery_days WHERE user_id=? AND play_date=?',[$uid,$base['day']]);
    if ($d) {
        if (!lottery_day_matches($card,$d)) return array_merge($base,['reason'=>'Карта была изменена после начала игры.']);
        if (lottery_one($p,'SELECT id FROM lottery_days WHERE owner_guid IN (?,?) AND play_date=? AND id<>?',[lottery_identity($card),strtolower($card['card_guid']),$base['day'],$d['id']])) return array_merge($base,['reason'=>'Попытки этой карты уже зарегистрированы.']);
        // Refresh yesterday's receipts, including any late sync and cancellations.
        // Keep spent attempts and the original draw settings.
        $fresh=lottery_receipts($card,['step_amount'=>$d['step_amount']],$base['day']);
        $d['total_units']=max((int)$d['used_units'],$fresh['units']);
        $d['eligible_total']=$fresh['amount'];
        $left=(int)$d['total_units']-(int)$d['used_units'];
        return lottery_pool_gate($p,array_merge($base,['available'=>$left>0,'reason'=>$left?'':'Все попытки на сегодня использованы.','units'=>(int)$d['total_units'],'left'=>$left,'amount'=>$d['eligible_total'],'locked'=>'','step'=>(int)$d['step_chance'],'max'=>(int)$d['max_chance'],'prize'=>$d['prize_title'],'step_amount'=>$d['step_amount'],'boost_left'=>$mode==='normal'?lottery_boost_left($p,$card,$s,$base['day'],$d['step_amount'],(int)$d['id']):0]));
    }
    if (lottery_one($p,'SELECT id FROM lottery_days WHERE owner_guid IN (?,?) AND play_date=?',[lottery_identity($card),strtolower($card['card_guid']),$base['day']])) return array_merge($base,['reason'=>'Попытки этой карты уже зарегистрированы.']);
    $r=lottery_receipts($card,$s,$base['day']);
    return lottery_pool_gate($p,array_merge($base,['available'=>$r['units']>0,'units'=>$r['units'],'left'=>$r['units'],'amount'=>$r['amount'],'reason'=>$r['units']?'':'Нет подходящих покупок за вчера.','boost_left'=>$mode==='normal'?lottery_boost_left($p,$card,$s,$base['day'],$s['step_amount']):0]));
}
function lottery_result(array $r): array {return ['ok'=>true,'won'=>(bool)$r['won'],'chance'=>(int)$r['chance'],'code'=>$r['prize_code'],'prize'=>$r['prize_title'],'test'=>false];}
// Only public, user-specific display data is sent to the browser.
function lottery_has_spin_units(PDO $p): bool {
    static $has=null;
    if ($has===null) $has=(bool)$p->query("SHOW COLUMNS FROM lottery_spins LIKE 'used_units'")->fetch(PDO::FETCH_ASSOC);
    return $has;
}
function lottery_ui_state(array $ls): array {
    $left=max(0,(int)($ls['left']??0));
    $available=!empty($ls['available'])&&$left>0;
    $mode=$ls['mode']??'normal';
    $test=in_array($mode,['test_win','test_loss'],true);
    $gift=$mode==='gift';
    $step=max(0,min(100,(int)($ls['step']??0)));
    $max=max(0,min(100,(int)($ls['max']??100)));
    $split=$available?($test?($mode==='test_win'?100:0):($gift?100:min($max,$step))):0;
    $combined=$available?($test?$split:($gift?100:min($max,$left*$step))):0;
    $boost=lottery_boost_config($ls['settings']??[]);
    return ['step_amount'=>(float)($ls['step_amount']??$ls['settings']['step_amount']??500),'boost_enabled'=>$boost['enabled'],'boost_title'=>$boost['title'],'boost_left'=>max(0,(int)($ls['boost_left']??0)),'boost_eligible'=>$available&&!empty($ls['boost_left'])&&!$test&&!$gift,'available'=>$available,'reason'=>(string)($ls['reason']??''),
        'day'=>(string)($ls['day']??''),'left'=>$left,'units'=>(int)($ls['units']??0),
        'amount'=>(float)($ls['amount']??0),'prize'=>(string)($ls['prize']??''),
        'test'=>$test,'gift'=>$gift,'split'=>$split,'combined'=>$combined,'step'=>$step,'max'=>$max,'custom_units'=>lottery_has_spin_units(lottery_db()),
        'token'=>bin2hex(random_bytes(16))];
}
// The draw remains entirely server-side. Replays return the original result
// plus a fresh authoritative state, even when the previous response was lost.
function lottery_play(int $uid,string $choice,string $token,string $day): array {
    $result=lottery_play_transaction($uid,$choice,$token,$day);
    $result['state']=lottery_ui_state(lottery_state($uid));
    if (!empty($result['code'])) $result['promo_focus']=hash('sha256',(string)$result['code']);
    return $result;
}
function lottery_play_transaction(int $uid,string $choice,string $token,string $day): array {
    lottery_check_csrf();
    if (!in_array($choice,['combined','split'],true)||!preg_match('/\A[a-f0-9]{32}\z/',$token)) throw new RuntimeException('Некорректный запрос.');
    // A numeric count is accepted only with split (legacy combined still means all).
    $requested=null;
    if (array_key_exists('lottery_units',$_POST)) {
        $raw=$_POST['lottery_units'];
        if ($choice!=='split'||!is_string($raw)||!preg_match('/\A[1-9][0-9]{0,9}\z/',$raw)||!($requested=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4294967295]]))) throw new RuntimeException('Некорректное количество попыток.');
    }
    $p=lottery_db();$hasUnits=lottery_has_spin_units($p);$p->beginTransaction();
    try {
        $s=lottery_settings($p,true); // Serialize changes to settings and spins.
        $old=lottery_one($p,'SELECT * FROM lottery_spins WHERE user_id=? AND request_token=?',[$uid,$token]);
        if ($old) {$p->commit();return array_merge(lottery_result($old),['used'=>isset($old['used_units'])?(int)$old['used_units']:null]);}
        if ($day!==lottery_play_day()) throw new RuntimeException('Наступил новый день. Обновите страницу.');
        $mode=lottery_mode($p,$uid);
        if (in_array($mode,['test_win','test_loss'],true)) {
            if ($requested!==null&&$requested!==1) throw new RuntimeException('Доступна одна попытка.');
            $p->commit();return ['ok'=>true,'won'=>$mode==='test_win','chance'=>$mode==='test_win'?100:0,'code'=>null,'prize'=>$s['prize_title'],'test'=>true];
        }
        if (!(int)$s['enabled']||$mode==='excluded') throw new RuntimeException('Розыгрыш недоступен.');
        $card=lottery_card($uid);
        if (!lottery_adult($card)) throw new RuntimeException('Для участия необходима карта с указанной датой рождения (18+).');
        $owner=lottery_identity($card);
        $d=lottery_one($p,'SELECT * FROM lottery_days WHERE user_id=? AND play_date=? FOR UPDATE',[$uid,$day]);
        if (!$d) {
            if (lottery_one($p,'SELECT id FROM lottery_days WHERE owner_guid IN (?,?) AND play_date=?',[$owner,strtolower($card['card_guid']),$day])) throw new RuntimeException('Попытки карты уже зарегистрированы.');
            $r=lottery_receipts($card,$s,$day);
            if ($r['units']<1) throw new RuntimeException('Нет доступных попыток.');
            $q=$p->prepare('INSERT INTO lottery_days(user_id,owner_guid,play_date,play_mode,total_units,eligible_total,step_amount,step_chance,max_chance,prize_title) VALUES(?,?,?,?,?,?,?,?,?,?)');
            $q->execute([$uid,$owner,$day,$choice,$r['units'],$r['amount'],$s['step_amount'],$s['step_chance'],$s['max_chance'],$s['prize_title']]);
            $d=lottery_one($p,'SELECT * FROM lottery_days WHERE id=?',[$p->lastInsertId()]);
        }
        if (!lottery_day_matches($card,$d)) throw new RuntimeException('Карта была изменена после начала игры.');
        if (lottery_one($p,'SELECT id FROM lottery_days WHERE owner_guid IN (?,?) AND play_date=? AND id<>?',[$owner,strtolower($card['card_guid']),$day,$d['id']])) throw new RuntimeException('Попытки этой карты уже зарегистрированы.');
        $fresh=lottery_receipts($card,['step_amount'=>$d['step_amount']],$day);
        $d['total_units']=max((int)$d['used_units'],$fresh['units']);
        $d['eligible_total']=$fresh['amount'];
        $p->prepare('UPDATE lottery_days SET total_units=?,eligible_total=? WHERE id=?')->execute([$d['total_units'],$d['eligible_total'],$d['id']]);
        $left=(int)$d['total_units']-(int)$d['used_units'];
        if ($left<1) throw new RuntimeException('Все попытки использованы.');
        $use=$requested??($choice==='combined'?$left:1);
        if ($use<1||$use>$left) throw new RuntimeException('Недостаточно попыток. Обновите страницу.');
        if (!$hasUnits&&$use!==1&&$use!==$left) throw new RuntimeException('Выбор количества пока недоступен.');
        $gift=$mode==='gift';
        $boost=($_POST['lottery_boost']??'0')==='1';
        if ($boost&&($mode!=='normal'||lottery_boost_left($p,$card,$s,$day,$d['step_amount'],(int)$d['id'])<1)) throw new RuntimeException('Доступные усиления закончились или условие покупки не выполнено.');
        if ($boost&&$use*(int)$d['step_chance'] >= (int)$d['max_chance']) throw new RuntimeException('Шанс уже максимальный. Усиление не требуется.');
        $chance=$gift?100:min((int)$d['max_chance'],$use*(int)$d['step_chance']*($boost?2:1));
        // Lock an eligible real 1C code before drawing. An empty pool
        // or missing DB grants abort the whole transaction, even on a loss.
        $candidate=lottery_pool_candidate($p);
        $won=random_int(1,100)<=$chance;
        $code=null;
        if ($won) {
            $code=(string)$candidate['code'];
            lottery_pool_assign($p,$candidate,$uid,$day);
        }
        $args=[$d['id'],$uid,$token,$chance,(int)$won,(int)$gift,$code,$d['prize_title']];
        if ($hasUnits) {
            $q=$p->prepare('INSERT INTO lottery_spins(day_id,user_id,request_token,chance,won,special_gift,prize_code,prize_title,used_units) VALUES(?,?,?,?,?,?,?,?,?)');
            $args[]=$use;
        } else {
            $q=$p->prepare('INSERT INTO lottery_spins(day_id,user_id,request_token,chance,won,special_gift,prize_code,prize_title) VALUES(?,?,?,?,?,?,?,?)');
        }
        // Keep the original INSERT compatible with older installations.
        $q->execute($args);
        if ($boost) {
            $spinId=$p->lastInsertId();
            $mark=$p->prepare('UPDATE lottery_spins SET boosted=1 WHERE id=?');
            $mark->execute([$spinId]);
            if ($mark->rowCount()!==1) throw new RuntimeException('Не удалось сохранить расход усиления.');
        }
        $p->prepare('UPDATE lottery_days SET used_units=used_units+? WHERE id=?')->execute([$use,$d['id']]);
        if ($gift) $p->prepare("UPDATE lottery_user_settings SET mode='normal' WHERE user_id=? AND mode='gift'")->execute([$uid]);
        $p->commit();
        return array_merge(lottery_result(['won'=>$won,'chance'=>$chance,'prize_code'=>$code,'prize_title'=>$d['prize_title']]),['left'=>$left-$use,'used'=>$use]);
    } catch(Throwable $e) {if($p->inTransaction())$p->rollBack();throw $e;}
}
function lottery_promos(int $uid): array {
    $p=lottery_db();
    $q=$p->prepare("SELECT prize_code AS code,prize_title AS title,'Выигрыш в ежедневном розыгрыше.' AS description,'gift' AS reward_type,prize_title AS reward_value,created_at AS starts_at,NULL AS expires_at,'lottery_pending' AS status FROM lottery_spins WHERE user_id=? AND won=1 AND prize_code IS NOT NULL ORDER BY id DESC");
    $q->execute([$uid]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return $rows;
    try {
        $q=$p->prepare('SELECT status,valid_from,valid_until,site_managed,used_at FROM '.lottery_promo_table().' WHERE code=? AND user_id=?');
        $today=lottery_today();
        foreach ($rows as &$row) {
            $q->execute([$row['code'],$uid]);$promo=$q->fetch(PDO::FETCH_ASSOC);
            if (!$promo) {$row['description']='Ранее выигранный промокод ещё не связан с 1С.';continue;}
            if ($promo['status']!=='used' && !empty($promo['site_managed'])&&(!$promo['valid_from']||!$promo['valid_until'])) {
                $row['status']='lottery_unavailable';
                $row['description']='Срок действия промокода не назначен. Обратитесь к администратору.';
                continue;
            }
            $row['description']='Выигрыш в ежедневном розыгрыше. Предъявите QR-код на кассе.';
            $row['starts_at']=$promo['valid_from']?$promo['valid_from'].' 00:00:00':$row['starts_at'];
            $row['expires_at']=$promo['valid_until']?$promo['valid_until'].' 23:59:59':null;
            $row['used_at']=$promo['used_at'];
            $row['status']=$promo['status']==='used'?'redeemed':($promo['status']==='reserved'?'lottery_reserved':($promo['status']==='disabled'?'disabled':(($promo['valid_until']&&$promo['valid_until']<$today)?'lottery_expired':(($promo['valid_from']&&$promo['valid_from']>$today)?'lottery_future':'lottery_active'))));
        }
        unset($row);
    } catch(Throwable $e) {
        unset($row);
        error_log('Lottery promo status: '.get_class($e));
        foreach($rows as &$row){$row['status']='lottery_unavailable';$row['description']='Не удалось проверить статус промокода в 1С.';}
        unset($row);
    }
    return $rows;
}
