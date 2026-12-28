<?php
// Recommendation settings and public, shop-scoped catalog feed. Never receives a receipt.
const DR_SHOPS=['00П1'=>'Гурзуфская 1','00П2'=>'Киевская 101','00П3'=>'Астраханская 51','00ПБ'=>'Богдановка','00PG'=>'Грэс','00P5'=>'Заречное','00P7'=>'Никанорова 1'];
function dr_h($x):string{return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function dr_path():string{return __DIR__.'/display_storage/recommendations-v1.json';}
function dr_read():array{
 if(!is_file(dr_path()))return ['shops'=>[],'rules'=>[]];
 $raw=file_get_contents(dr_path());if($raw===false)throw new RuntimeException('Не удалось прочитать рекомендации.');
 $x=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
 if(!is_array($x)||!is_array($x['shops']??null)||!is_array($x['rules']??null)||count($x['rules'])>100)throw new RuntimeException('Повреждены настройки рекомендаций.');
 return $x;
}
function dr_db():mysqli{
 require_once __DIR__.'/pass.php';
 mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
 $db=mysqli_init();$db->options(MYSQLI_OPT_CONNECT_TIMEOUT,4);
 $db->real_connect(DB_HOST,DB_USER,DB_PASS,DB_NAME,3306);$db->set_charset('utf8mb4');return $db;
}
function dr_rows(mysqli $db,string $sql):array{return $db->query($sql)->fetch_all(MYSQLI_ASSOC);}
function dr_update(callable $fn):void{
 $dir=dirname(dr_path());if(!is_dir($dir)||!is_writable($dir))throw new RuntimeException('Хранилище недоступно.');
 $lock=fopen($dir.'/recommendations-v1.lock','c');if(!$lock)throw new RuntimeException('Не удалось открыть блокировку.');
 $tmp=null;
 try{
  if(!flock($lock,LOCK_EX))throw new RuntimeException('Не удалось заблокировать настройки.');
  $data=$fn(dr_read());$bytes=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
  $tmp=tempnam($dir,'dr-');if($tmp===false||file_put_contents($tmp,$bytes)!==strlen($bytes)||!rename($tmp,dr_path()))throw new RuntimeException('Не удалось сохранить.');
  $tmp=null;
 }finally{if(is_string($tmp)&&is_file($tmp))@unlink($tmp);flock($lock,LOCK_UN);fclose($lock);}
}
function dr_id($v):int{
 $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
 if($n===false)throw new RuntimeException('Выберите позицию из каталога.');return $n;
}
function dr_sku($s):bool{return is_string($s)&&preg_match('/\A[\p{L}\p{N}_.-]{1,64}\z/u',$s)===1;}
function dr_feed(string $shop):array{
 $cfg=dr_read();$empty=['rules'=>[],'mapped'=>false,'reason'=>'shop_not_mapped'];
 $sid=(int)($cfg['shops'][$shop]??0);if($sid<=0)return $empty;
 $empty['mapped']=true;$empty['reason']='no_enabled_rules';
 if(!$cfg['rules'])return $empty;
 $db=dr_db();
 try{
  // Resolve only the configured targets, and require a unique SKU and stock in this store.
  $ids=[];$sources=[];$cats=[];
  foreach($cfg['rules'] as $r){
   if(empty($r['enabled']))continue;
   $ids[]=(int)$r['target'];
   if($r['type']==='product')$sources[]=(int)$r['source'];
   elseif($r['type']==='category')$cats[]=(int)$r['source'];
  }
  $ids=array_values(array_unique(array_filter($ids)));if(!$ids)return $empty;
  $price=dr_rows($db,"SELECT setting_value FROM settings WHERE setting_key='prices_enabled' LIMIT 1");
  $showPrice=!$price||(string)$price[0]['setting_value']==='1';
  $targets=[];
  foreach(dr_rows($db,"SELECT p.id,p.sku,p.name,p.volume,MIN(ss.price) price FROM products p JOIN categories c ON c.id=p.category_id AND c.is_visible=1 JOIN shop_stock ss ON ss.product_id=p.id AND ss.shop_id=".$sid." AND ss.quantity>0 AND ss.price>0 WHERE p.id IN (".implode(',',$ids).") AND p.sku IS NOT NULL AND p.sku<>'' AND (SELECT COUNT(*) FROM products p2 WHERE p2.sku=p.sku)=1 GROUP BY p.id,p.sku,p.name,p.volume HAVING MIN(ss.price)=MAX(ss.price)") as $p){
   $sku=trim((string)$p['sku']);if(!dr_sku($sku))continue;
   $targets[(int)$p['id']]=['sku'=>$sku,'name'=>(string)$p['name'],'volume'=>(string)$p['volume'],'price'=>$showPrice?(float)$p['price']:null];
  }
  if(!$targets){$empty['reason']='no_targets_with_stock_price_and_unique_sku';return $empty;}
  $cond=[];if($sources)$cond[]='p.id IN ('.implode(',',array_unique($sources)).')';if($cats)$cond[]='p.category_id IN ('.implode(',',array_unique($cats)).')';
  if(!$cond){$empty['reason']='no_conditions';return $empty;}
  $matches=dr_rows($db,"SELECT p.id,p.category_id,p.sku FROM products p WHERE (".implode(' OR ',$cond).") AND p.sku IS NOT NULL AND p.sku<>'' ORDER BY p.id LIMIT 5001");
  if(count($matches)>5000)throw new RuntimeException('Слишком много товаров-условий.');
  $byProduct=[];$byCategory=[];
  foreach($matches as $p){$sku=trim((string)$p['sku']);if(!dr_sku($sku))continue;$byProduct[(int)$p['id']]=[$sku];$byCategory[(int)$p['category_id']][]=$sku;}
  $out=[];
  foreach($cfg['rules'] as $r){
   if(empty($r['enabled'])||!isset($targets[(int)$r['target']]))continue;
   $triggers=$r['type']==='product'?($byProduct[(int)$r['source']]??[]):($byCategory[(int)$r['source']]??[]);
   if(!$triggers)continue;
   $out[]=['id'=>$r['id'],'priority'=>(int)$r['priority'],'triggers'=>array_values(array_unique($triggers)),'product'=>$targets[(int)$r['target']]];
  }
  usort($out,static fn($a,$b)=>($b['priority']<=>$a['priority'])?:strcmp($a['id'],$b['id']));
  $result=['rules'=>$out,'mapped'=>true,'reason'=>$out?'ready':'no_matching_catalog_skus'];
  if(strlen(json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))>450000)throw new RuntimeException('Слишком большой набор рекомендаций.');
  return $result;
 }finally{$db->close();}
}
if(defined('DR_LIBRARY_ONLY'))return;
header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
require_once __DIR__.'/pv_security.php';
pv_session_start();
if(($_SESSION['user']['role']??null)!=='admin'){header('Location: admin.php');exit;}
if(empty($_SESSION['dr_csrf']))$_SESSION['dr_csrf']=bin2hex(random_bytes(32));
$error='';$shops=[];$products=[];$cats=[];$data=['shops'=>[],'rules'=>[]];$ready=false;
try{
 $db=dr_db();
 try{
  $shops=dr_rows($db,'SELECT id,name,address FROM shops ORDER BY id');
  $cats=dr_rows($db,'SELECT id,name FROM categories ORDER BY sort_order,id');
  $products=dr_rows($db,"SELECT p.id,p.name,p.sku,p.volume,p.category_id,c.name category_name FROM products p JOIN categories c ON c.id=p.category_id WHERE p.sku IS NOT NULL AND p.sku<>'' ORDER BY c.sort_order,p.name,p.id");
 }finally{$db->close();}
 $pmap=array_column($products,null,'id');$cmap=array_column($cats,null,'id');$smap=array_column($shops,null,'id');
 $data=dr_read();$ready=true;
 if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
  if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['dr_csrf'],$_POST['csrf']))throw new RuntimeException('Запрос отклонён. Обновите страницу.');
  $action=$_POST['action']??'';
  if($action==='shops'){
   $mapping=[];$used=[];
   foreach(DR_SHOPS as $code=>$name){
    $v=$_POST['shop'][$code]??'0';if($v==='0')continue;$id=dr_id($v);
    if(!isset($smap[$id])||isset($used[$id]))throw new RuntimeException('Выберите разные существующие магазины.');
    $mapping[$code]=$id;$used[$id]=true;
   }
   dr_update(function($d)use($mapping){$d['shops']=$mapping;return $d;});
  }elseif($action==='add'){
   $type=$_POST['type']??'';if(!in_array($type,['product','category'],true))throw new RuntimeException('Неверный тип условия.');
   $source=dr_id($_POST[$type==='product'?'source_product':'source_category']??null);$target=dr_id($_POST['target']??null);
   if(!isset($pmap[$target])||($type==='product'&&(!isset($pmap[$source])||$source===$target))||($type==='category'&&!isset($cmap[$source])))throw new RuntimeException('Неверное условие или рекомендуемый товар.');
   $priority=filter_var($_POST['priority']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000]]);
   if($priority===false)throw new RuntimeException('Приоритет от 0 до 1000.');
   $r=['id'=>bin2hex(random_bytes(12)),'type'=>$type,'source'=>$source,'target'=>$target,'priority'=>$priority,'enabled'=>true];
   dr_update(function($d)use($r){
    if(count($d['rules'])>=100)throw new RuntimeException('Лимит 100 правил.');
    foreach($d['rules'] as $old)if($old['type']===$r['type']&&(int)$old['source']===$r['source']&&(int)$old['target']===$r['target'])throw new RuntimeException('Такое правило уже есть.');
    $d['rules'][]=$r;return $d;
   });
  }elseif(in_array($action,['toggle','delete','priority'],true)){
   $id=$_POST['id']??'';if(!is_string($id)||!preg_match('/\A[a-f0-9]{24}\z/D',$id))throw new RuntimeException('Неверное правило.');
   $priority=$action==='priority'?filter_var($_POST['priority']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000]]):0;
   if($priority===false)throw new RuntimeException('Приоритет от 0 до 1000.');
   dr_update(function($d)use($id,$action,$priority){foreach($d['rules'] as $i=>$r){if($r['id']!==$id)continue;if($action==='delete')array_splice($d['rules'],$i,1);elseif($action==='priority')$d['rules'][$i]['priority']=$priority;else $d['rules'][$i]['enabled']=!$r['enabled'];return $d;}throw new RuntimeException('Правило не найдено.');});
  }else throw new RuntimeException('Неизвестное действие.');
  header('Location: display_recommendations.php?saved=1');exit;
 }
}catch(Throwable $e){error_log('Display recommendations admin: '.$e->getMessage());$error=$e instanceof RuntimeException&&!($e instanceof mysqli_sql_exception)?$e->getMessage():'Ошибка доступа к каталогу или настройкам.';}
function dr_token():void{echo '<input type="hidden" name="csrf" value="'.dr_h($_SESSION['dr_csrf']).'">';}
function dr_product_options(array $products):void{echo '<option value="">Выберите товар</option>';foreach($products as $p)echo '<option value="'.(int)$p['id'].'">'.dr_h($p['category_name'].' — '.$p['name'].' · '.$p['volume'].' · '.$p['sku']).'</option>';}
?>
<!doctype html><html lang="ru"><head><link rel="icon" type="image/png" sizes="48x48" href="brand/favicon.png"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Пивляндия — Рекомендации</title><style>
*{box-sizing:border-box}body{margin:0;background:#090909;color:#f8fafc;font:16px/1.5 system-ui,sans-serif}main{max-width:1220px;margin:auto;padding:28px 18px 70px}a{color:#fbbf24}h1{color:#fbbf24;font-size:clamp(25px,4vw,36px)}h2{font-size:21px;margin:0 0 14px}.tabs{display:flex;flex-wrap:wrap;gap:12px;margin:20px 0}.tabs>*{padding:10px 15px;border:1px solid #553916;border-radius:12px;text-decoration:none}.tabs span{background:#33230c;color:#fbbf24}.card{background:#141414;border:1px solid #3a2a14;border-radius:18px;padding:20px;margin:16px 0}.fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:12px}label{display:flex;flex-direction:column;gap:6px;color:#d4d4d8;font-size:14px}select,input{width:100%;min-width:0;background:#090909;color:#fff;border:1px solid #46403a;border-radius:9px;padding:10px;font:inherit;color-scheme:dark}button{background:#f59e0b;color:#111;border:0;border-radius:10px;padding:11px 16px;font-weight:bold;cursor:pointer}.secondary{background:#292929;color:#f8fafc}.danger{background:#382020;color:#fca5a5}.sub{color:#a1a1aa}.ok{color:#34d399}.err{color:#fca5a5}.row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.row form{display:flex;gap:8px;align-items:center}.row input{width:90px}.rule{border-top:1px solid #373027;padding:15px 0}.rule:first-of-type{border:0}.search{margin-bottom:5px}
</style></head><body><main><a href="admin.php">← Панель управления</a><h1>Экраны покупателей</h1><nav class="tabs"><a href="display_admin.php">Реклама в ожидании</a><a href="display_features.php">Функции во время покупки</a><span>Рекомендуемые товары</span></nav>
<p class="sub">Назначайте товары для рекомендации по конкретному товару или категории. Показываются до трёх позиций с остатком и ценой из выбранного магазина; если цены сайта скрыты, рекомендации показываются без цен. Действует общий переключатель модуля.</p>
<?php if($error):?><p class="err"><?=dr_h($error)?></p><?php elseif(isset($_GET['saved'])):?><p class="ok">Сохранено.</p><?php endif;?>
<?php if($ready):?>
<section class="card"><h2>Проверка рекомендаций</h2><p class="sub">Проверяет фактические данные каталога и остатки выбранного магазина, не изменяя настройки.</p>
<form method="get" class="row"><label>Магазин<select name="check_shop" required><option value="">Выберите магазин</option><?php foreach(DR_SHOPS as $code=>$name):?><option value="<?=dr_h($code)?>" <?=($_GET['check_shop']??null)===$code?'selected':''?>><?=dr_h($name.' · '.$code)?></option><?php endforeach;?></select></label><button>Проверить</button></form>
<?php
$check=$_GET['check_shop']??null;
if(is_string($check)&&array_key_exists($check,DR_SHOPS)):
try{
 $f=dr_feed($check);$reasons=['shop_not_mapped'=>'Магазин не сопоставлен.','no_enabled_rules'=>'Нет включённых правил.','no_targets_with_stock_price_and_unique_sku'=>'Нет рекомендуемых товаров, прошедших проверку остатка, цены, видимости категории и уникальности SKU.','no_conditions'=>'Нет условий.','no_matching_catalog_skus'=>'Не найдены коды товаров-условий.','ready'=>'Правила готовы к передаче.'];
 echo '<p class="'.($f['rules']?'ok':'sub').'">'.dr_h($reasons[$f['reason']]??$f['reason']).' Правил: '.count($f['rules']).'</p>';
 foreach($f['rules'] as $rule)echo '<p>'.dr_h($rule['product']['name'].' · '.$rule['product']['sku']).' — кодов условий: '.count($rule['triggers']).'</p><details><summary>Коды товаров-условий</summary><p style="overflow-wrap:anywhere">'.dr_h(implode(', ',$rule['triggers'])).'</p></details>';
 $sid=(int)($data['shops'][$check]??0);
 if($sid>0){
  $ids=[];foreach($data['rules'] as $rule)if(!empty($rule['enabled']))$ids[]=(int)$rule['target'];$ids=array_unique(array_filter($ids));
  if($ids){
   $db=dr_db();try{$rows=dr_rows($db,"SELECT p.name,p.sku,c.is_visible,ss.quantity,ss.price,(SELECT COUNT(*) FROM products p2 WHERE p2.sku=p.sku) sku_count FROM products p LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN shop_stock ss ON ss.product_id=p.id AND ss.shop_id=".$sid." WHERE p.id IN (".implode(',',$ids).")");}finally{$db->close();}
   echo '<h3>Остатки и цены рекомендуемых товаров</h3>';
   foreach($rows as $row)echo '<p>'.dr_h($row['name'].' · '.$row['sku'].' | Остаток: '.($row['quantity']??'нет записи').' | Цена: '.($row['price']??'нет записи').' | Категория видима: '.($row['is_visible']?'да':'нет').' | Совпадений SKU: '.$row['sku_count']).'</p>';
  }
 }
}catch(Throwable $e){error_log('Display recommendation diagnostic: '.$e->getMessage());echo '<p class="err">Ошибка проверки каталога. Подробности записаны в журнал PHP.</p>';}
endif;?>
</section>

<section class="card"><h2>Сопоставление магазинов (один раз)</h2><p class="sub">Код из ad-config.json → магазин из базы сайта. Без сопоставления рекомендации не показываются.</p><form method="post"><?php dr_token();?><input type="hidden" name="action" value="shops"><div class="fields"><?php foreach(DR_SHOPS as $code=>$name):?><label><?=dr_h($name.' · '.$code)?><select name="shop[<?=dr_h($code)?>]"><option value="0">Не сопоставлен</option><?php foreach($shops as $s):?><option value="<?=(int)$s['id']?>" <?=((int)($data['shops'][$code]??0)===(int)$s['id'])?'selected':''?>><?=dr_h($s['name'].' — '.$s['address'])?></option><?php endforeach;?></select></label><?php endforeach;?></div><p><button>Сохранить магазины</button></p></form></section>
<section class="card"><h2>Добавить правило</h2><form method="post"><?php dr_token();?><input type="hidden" name="action" value="add"><div class="fields"><label>Если в чеке<select name="type" id="rule-type"><option value="product">Конкретный товар</option><option value="category">Любой товар категории</option></select></label><div id="source-product"><label>Товар-условие<input class="search" data-for="sp" placeholder="Поиск по названию или коду"><select name="source_product" id="sp"><?php dr_product_options($products);?></select></label></div><div id="source-category" hidden><label>Категория<select name="source_category" id="sc"><option value="">Выберите категорию</option><?php foreach($cats as $c):?><option value="<?=(int)$c['id']?>"><?=dr_h($c['name'])?></option><?php endforeach;?></select></label></div><label>Рекомендуемый товар<input class="search" data-for="tp" placeholder="Поиск по названию или коду"><select name="target" id="tp" required><?php dr_product_options($products);?></select></label><label>Приоритет<input name="priority" type="number" min="0" max="1000" value="100" required></label></div><p><button>Добавить правило</button></p></form></section>
<section class="card"><h2>Правила · <?=count($data['rules'])?> / 100</h2><?php if(!$data['rules']):?><p class="sub">Пока нет правил.</p><?php endif;?>
<?php foreach($data['rules'] as $r):$source=$r['type']==='product'?($pmap[$r['source']]['name']??'Удалённый товар'):($cmap[$r['source']]['name']??'Удалённая категория');$target=$pmap[$r['target']]['name']??'Удалённый товар';?>
<div class="rule"><strong><?=dr_h($source)?> → <?=dr_h($target)?></strong> <span class="<?=$r['enabled']?'ok':'sub'?>"><?=$r['enabled']?'Включено':'Выключено'?></span><p class="sub"><?=$r['type']==='category'?'Категория':'Товар'?> · Приоритет <?=dr_h($r['priority'])?></p><div class="row"><form method="post"><?php dr_token();?><input type="hidden" name="id" value="<?=dr_h($r['id'])?>"><input type="hidden" name="action" value="toggle"><button class="secondary"><?=$r['enabled']?'Отключить':'Включить'?></button></form><form method="post"><?php dr_token();?><input type="hidden" name="id" value="<?=dr_h($r['id'])?>"><input type="hidden" name="action" value="priority"><input type="number" name="priority" min="0" max="1000" value="<?=dr_h($r['priority'])?>" aria-label="Приоритет" required><button class="secondary">Сохранить</button></form><form method="post" onsubmit="return confirm('Удалить правило?')"><?php dr_token();?><input type="hidden" name="id" value="<?=dr_h($r['id'])?>"><input type="hidden" name="action" value="delete"><button class="danger">Удалить</button></form></div></div>
<?php endforeach;?></section>
<?php endif;?>
</main><script>
const type=document.getElementById('rule-type');if(type){const refresh=()=>{const p=type.value==='product';document.getElementById('source-product').hidden=!p;document.getElementById('source-category').hidden=p;document.getElementById('sp').required=p;document.getElementById('sc').required=!p};type.addEventListener('change',refresh);refresh();}
document.querySelectorAll('.search').forEach(input=>{const select=document.getElementById(input.dataset.for);const original=Array.from(select.options).map(o=>o.cloneNode(true));input.addEventListener('input',()=>{const q=input.value.trim().toLocaleLowerCase('ru');const val=select.value;select.replaceChildren(...original.filter(o=>!o.value||o.value===val||o.text.toLocaleLowerCase('ru').includes(q)).map(o=>o.cloneNode(true)));if(Array.from(select.options).some(o=>o.value===val))select.value=val;})});
</script></body></html>
