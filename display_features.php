<?php
// Customer display: feature switches only. No checkout or prize processing.
const DF_SHOPS = ['00П1'=>'Гурзуфская 1','00П2'=>'Киевская 101','00П3'=>'Астраханская 51','00ПБ'=>'Богдановка','00PG'=>'Грэс','00P5'=>'Заречное','00P7'=>'Никанорова 1'];
const DF_MODULES = [
    'recommendations'=>['Рекомендуемые товары','Подбор сопутствующих товаров к текущему чеку.'],
    'thresholds'=>['Акции и пороги покупки','Информация о выполнении условий действующих акций.'],
    'purchase_info'=>['Информация во время покупки','Карточки о личном кабинете и программе лояльности.'],
    'wheel'=>['Беспроигрышная рулетка','Розыгрыш скидки перед оплатой. Настройки действуют на РМК и дисплей покупателя.']
];
function df_h($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function df_path(): string {return __DIR__.'/display_storage/features-v1.json';}
function df_defaults(): array {
    $out=[]; foreach(DF_MODULES as $k=>$label) $out[$k]=['enabled'=>false,'shops'=>array_keys(DF_SHOPS),'start'=>null,'end'=>null,'priority'=>100];
    $out['wheel']['threshold']=700;
    return $out;
}
function df_read(): array {
    if (!is_file(df_path())) return df_defaults();
    $raw=file_get_contents(df_path()); if ($raw===false) throw new RuntimeException('Не удалось прочитать настройки.');
    $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('Повреждены настройки.');
    $out=df_defaults();
    foreach($out as $key=>$v) {
        if (!isset($data[$key]) || !is_array($data[$key])) continue;
        $x=$data[$key];
        if (!is_bool($x['enabled']??null) || !is_array($x['shops']??null) || array_filter($x['shops'],static fn($s)=>!is_string($s)||!array_key_exists($s,DF_SHOPS))
            || !is_int($x['priority']??null) || $x['priority']<0 || $x['priority']>1000
            || !array_key_exists('start',$x) || !array_key_exists('end',$x) || ($x['start']!==null&&!is_int($x['start'])) || ($x['end']!==null&&!is_int($x['end']))
            || ($x['start']!==null&&$x['end']!==null&&$x['start'] >= $x['end'])) throw new RuntimeException('Неверные сохранённые настройки модуля.');
        if ($key==='wheel' && array_key_exists('threshold',$x) && (!is_int($x['threshold']) || $x['threshold']<1 || $x['threshold']>1000000)) throw new RuntimeException('Неверный порог рулетки.');
        $out[$key]=array_intersect_key($x,$v)+$v;
    }
    return $out;
}
function df_revision(array $data): string {return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));}
function df_date($v): ?int {
    if ($v==='') return null;
    if (!is_string($v)) throw new RuntimeException('Неверная дата.');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$v,new DateTimeZone('Europe/Moscow'));
    if (!$d || $d->format('Y-m-d\TH:i')!==$v) throw new RuntimeException('Неверная дата.');
    return $d->getTimestamp();
}
function df_date_input(?int $v): string {return $v===null?'':(new DateTimeImmutable('@'.$v))->setTimezone(new DateTimeZone('Europe/Moscow'))->format('Y-m-d\TH:i');}
function df_parse($form): array {
    if (!is_array($form)) throw new RuntimeException('Некорректная форма.');
    $data=[];
    foreach(DF_MODULES as $key=>$label) {
        $x=$form[$key]??null;
        if (!is_array($x)) throw new RuntimeException('Неполная форма.');
        $shops=$x['shops']??[];
        if (!is_array($shops) || array_filter($shops,static fn($s)=>!is_string($s)||!array_key_exists($s,DF_SHOPS))) throw new RuntimeException('Неизвестный магазин.');
        $shops=array_values(array_intersect(array_keys(DF_SHOPS),$shops));
        $enabled=($x['enabled']??null)==='1';
        if ($enabled&&!$shops) throw new RuntimeException('Выберите магазин для модуля «'.$label[0].'».');
        $priority=filter_var($x['priority']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000]]);
        if ($priority===false) throw new RuntimeException('Приоритет от 0 до 1000.');
        $start=df_date($x['start']??'');$end=df_date($x['end']??'');
        if ($start!==null&&$end!==null&&$start >= $end) throw new RuntimeException('Окончание должно быть позже начала.');
        $data[$key]=['enabled'=>$enabled,'shops'=>$shops,'start'=>$start,'end'=>$end,'priority'=>$priority];
        if ($key==='wheel') {
            $threshold=filter_var($x['threshold']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);
            if ($threshold===false) throw new RuntimeException('Порог рулетки от 1 до 1000000 рублей.');
            $data[$key]['threshold']=$threshold;
        }
    }
    return $data;
}
function df_save(array $data,string $revision): void {
    $dir=dirname(df_path());
    if (!is_dir($dir) || !is_writable($dir)) throw new RuntimeException('Хранилище display_storage недоступно. Сначала настройте раздел рекламы.');
    $lock=fopen($dir.'/features-v1.lock','c');if (!$lock) throw new RuntimeException('Не удалось открыть блокировку.');
    $tmp=null;
    try {
        if (!flock($lock,LOCK_EX)) throw new RuntimeException('Не удалось заблокировать настройки.');
        if (!hash_equals(df_revision(df_read()),$revision)) throw new RuntimeException('Настройки изменились в другой вкладке. Обновите страницу.');
        $tmp=tempnam($dir,'df-');if ($tmp===false) throw new RuntimeException('Не удалось создать временный файл.');
        $bytes=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
        if (file_put_contents($tmp,$bytes)!==strlen($bytes)||!rename($tmp,df_path())) throw new RuntimeException('Не удалось сохранить настройки.');
        $tmp=null;
    } finally {if (is_string($tmp)&&is_file($tmp)) @unlink($tmp);flock($lock,LOCK_UN);fclose($lock);}
}
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (isset($_GET['feed'])) {
    header('Content-Type: application/json; charset=utf-8');
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {header('Allow: GET');http_response_code(405);echo '{"error":"method"}';exit;}
    $shop=$_GET['shop']??null;
    if (!is_string($shop)||!array_key_exists($shop,DF_SHOPS)) {http_response_code(400);echo '{"error":"shop"}';exit;}
    try {
        $data=df_read();$out=[];
        foreach($data as $key=>$x) $out[$key]=['enabled'=>$x['enabled']&&in_array($shop,$x['shops'],true),'start'=>$x['start'],'end'=>$x['end'],'priority'=>$x['priority']];
        $out['wheel']['threshold']=$data['wheel']['threshold'];
        $recommendations=['rules'=>[],'mapped'=>false];
        $rec=$out['recommendations'];$now=time();
        if($rec['enabled']&&($rec['start']===null||$rec['start']<=$now)&&($rec['end']===null||$rec['end']>$now)){
            try{define('DR_LIBRARY_ONLY',true);require_once __DIR__.'/display_recommendations.php';$recommendations=dr_feed($shop);}
            catch(Throwable $e){error_log('Display recommendations feed: '.$e->getMessage());}
        }
        echo json_encode(['version'=>1,'shop'=>$shop,'features'=>$out,'recommendations'=>$recommendations],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    } catch(Throwable $e) {error_log('Display features: '.$e->getMessage());http_response_code(503);echo '{"error":"unavailable"}';}
    exit;
}
require_once __DIR__.'/pv_security.php';
pv_session_start();
if (($_SESSION['user']['role']??null)!=='admin') {header('Location: admin.php');exit;}
if (empty($_SESSION['df_csrf'])) $_SESSION['df_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['df_csrf'];$error='';
try {
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
        if (!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])) throw new RuntimeException('Запрос отклонён. Обновите страницу.');
        if (!is_string($_POST['revision']??null)) throw new RuntimeException('Обновите страницу.');
        df_save(df_parse($_POST['feature']??null),$_POST['revision']);
        header('Location: display_features.php?saved=1');exit;
    }
    $data=df_read();$canSave=true;
} catch(Throwable $e) {
    $error=$e instanceof RuntimeException?$e->getMessage():'Ошибка настроек. Проверьте журнал PHP.';
    error_log('Display features admin: '.$e->getMessage());
    try {$data=df_read();$canSave=true;} catch(Throwable $ignored){$data=df_defaults();$canSave=false;}
}
?>
<!doctype html><html lang="ru"><head><link rel="icon" type="image/png" sizes="48x48" href="brand/favicon.png"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Пивляндия — Экраны покупателей</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#090909;color:#f8fafc;font:16px/1.5 system-ui,sans-serif}main{max-width:1220px;margin:auto;padding:28px 18px 110px}a{color:#fbbf24}h1{font-size:clamp(25px,4vw,36px);color:#fbbf24;margin:14px 0 6px}h2{font-size:20px;margin:0}.sub{color:#a1a1aa;margin:8px 0 16px}.tabs{display:flex;flex-wrap:wrap;gap:12px;margin:20px 0}.tabs a,.tabs span{padding:10px 15px;border:1px solid #553916;border-radius:12px;text-decoration:none}.tabs span{background:#33230c;color:#fbbf24}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,440px),1fr));gap:16px}.card{background:#141414;border:1px solid #3a2a14;border-radius:18px;padding:20px}.head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px}.fields label{display:flex;flex-direction:column;gap:6px;color:#d4d4d8;font-size:14px}input:not([type=checkbox]){width:100%;border:1px solid #46403a;background:#090909;color:white;border-radius:9px;padding:10px;font:inherit;color-scheme:dark}input[type=checkbox]{accent-color:#f59e0b;width:18px;height:18px;vertical-align:middle}.stores{display:flex;flex-wrap:wrap;gap:10px 16px}.stores label{font-size:14px}fieldset{border:1px solid #333;border-radius:12px;margin:16px 0;padding:12px}legend{color:#a1a1aa}.switch{white-space:nowrap;display:flex;gap:8px;align-items:center}.savebar{position:sticky;bottom:0;background:#101010ee;border:1px solid #493314;border-radius:12px;padding:14px;margin-top:20px;display:flex;gap:16px;flex-wrap:wrap;align-items:center;justify-content:space-between}button{background:#f59e0b;border:0;border-radius:10px;padding:13px 22px;color:#111;font-weight:bold;cursor:pointer}button:disabled{opacity:.5}.ok{color:#34d399}.err{color:#fca5a5}.note{border-left:3px solid #8a641c;padding-left:12px;color:#d4d4d8}
</style></head><body><main>
<a href="admin.php">← Панель управления</a><h1>Экраны покупателей</h1>
<nav class="tabs"><a href="display_admin.php">Реклама в ожидании</a><span aria-current="page">Функции во время покупки</span><a href="display_recommendations.php">Рекомендуемые товары</a></nav>
<p class="note">Рулетка включается для выбранных магазинов. Укажите минимальную сумму допустимых товаров после действующих скидок, без табака. Настройки получает обновлённый дисплей покупателя. Реклама работает отдельно.</p>
<?php if($error!==''):?><p class="err"><?=df_h($error)?></p><?php elseif(isset($_GET['saved'])):?><p class="ok">Настройки сохранены.</p><?php endif;?>
<form method="post"><input type="hidden" name="csrf" value="<?=df_h($csrf)?>"><input type="hidden" name="revision" value="<?=df_h(df_revision($data))?>">
<div class="cards">
<?php foreach(DF_MODULES as $key=>$label):$x=$data[$key];$name='feature['.$key.']';?>
<section class="card"><div class="head"><h2><?=df_h($label[0])?></h2><label class="switch"><input type="checkbox" name="<?=df_h($name)?>[enabled]" value="1" <?=$x['enabled']?'checked':''?>> Включено</label></div><p class="sub"><?=df_h($label[1])?></p>
<fieldset><legend>Магазины</legend><div class="stores"><?php foreach(DF_SHOPS as $id=>$shop):?><label><input type="checkbox" name="<?=df_h($name)?>[shops][]" value="<?=df_h($id)?>" <?=in_array($id,$x['shops'],true)?'checked':''?>> <?=df_h($shop)?></label><?php endforeach;?></div></fieldset>
<div class="fields"><?php if($key==='wheel'):?><label>Порог рулетки, ₽<input type="number" min="1" max="1000000" step="1" required name="<?=df_h($name)?>[threshold]" value="<?=df_h($x['threshold'])?>"></label><?php endif;?><label>Начало (МСК)<input type="datetime-local" name="<?=df_h($name)?>[start]" value="<?=df_h(df_date_input($x['start']))?>"></label><label>Окончание (МСК)<input type="datetime-local" name="<?=df_h($name)?>[end]" value="<?=df_h(df_date_input($x['end']))?>"></label><label>Приоритет (0–1000)<input type="number" min="0" max="1000" required name="<?=df_h($name)?>[priority]" value="<?=df_h($x['priority'])?>"></label></div></section>
<?php endforeach;?>
</div><div class="savebar"><span class="sub" style="margin:0">Пустые даты — без ограничения. Чем больше приоритет, тем выше приоритет показа.</span><button <?=$canSave?'':'disabled'?>>Сохранить настройки</button></div></form></main></body></html>
