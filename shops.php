<?php
require_once __DIR__.'/pv_security.php';
pv_session_start();
require_once __DIR__.'/pass.php';
require_once __DIR__.'/gold_coins.php';
mysqli_report(MYSQLI_REPORT_OFF);
$shops=[];$failed=false;
$db=mysqli_init();
if($db)mysqli_options($db,MYSQLI_OPT_CONNECT_TIMEOUT,5);
if(!$db||!@mysqli_real_connect($db,DB_HOST,DB_USER,DB_PASS,DB_NAME,3306))$failed=true;
else{
 mysqli_set_charset($db,'utf8mb4');
 $result=mysqli_query($db,'SELECT * FROM shops ORDER BY id ASC');
 if($result)while($row=mysqli_fetch_assoc($result))$shops[]=$row;else $failed=true;
}
function shop_e($value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
?>
<!DOCTYPE html>
<html lang="ru"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Магазины — Пивляндия</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__.'/style.css') ?>">
</head><body class="pv-shops-page pv-tavern">
<?php include __DIR__.'/background_bubbles.php'; ?>
<header class="site-header"><div class="container"><div class="header-inner">
<a href="index.php" class="neon-logo"><span class="logo-icon"><i class="fa-solid fa-beer-mug-empty"></i></span><div><span class="brand-name">ПИВЛЯНДИЯ</span><div style="font-size:.7rem;color:var(--gold-light)">СИМФЕРОПОЛЬ • 7 ТОЧЕК</div></div></a>
<div class="header-actions">
                    <?php pv_gold_badge($failed ? null : $db); ?><?php if (($_SESSION['user']['role']??'')==='admin'): ?><a href="admin.php" class="btn btn-outline btn-sm"><i class="fa-solid fa-user-shield"></i> Админка</a><?php endif; ?><a class="header-phone" href="tel:+79180642817" aria-label="Позвонить"><i class="fa-solid fa-phone-volume"></i></a></div>
</div></div></header>
<main class="container pv-shops-main">
<div class="pv-shops-heading"><h1>Магазины <small><?= count($shops) ?></small></h1><button id="pv-map-toggle" type="button" class="btn btn-secondary btn-sm" aria-controls="pv-shop-map" aria-expanded="false"><i class="fa-solid fa-map"></i> <span>На карте</span></button></div>
<?php if($failed): ?><p>Список временно недоступен.</p><?php endif; ?>
<div class="pv-shops-list" id="pv-shop-list">
<?php foreach($shops as $s): $phone=preg_replace('/[^0-9+]/','',(string)($s['phone']??'')); ?>
<article class="shop-item pv-shop-row">
<div class="pv-shop-info"><h2 class="shop-item-title"><i class="fa-solid fa-location-dot"></i> <?= shop_e($s['name']) ?></h2>
<div class="shop-item-address"><?= shop_e($s['address']) ?></div>
<div class="shop-item-meta"><span><i class="fa-regular fa-clock"></i> <?= shop_e($s['working_hours']) ?></span><?php if($phone): ?><a href="tel:<?= shop_e($phone) ?>" data-phone-shop="<?= shop_e($s['name']) ?>" data-phone-number="<?= shop_e($s['phone']) ?>" data-phone-address="<?= shop_e($s['address']) ?>" data-phone-hours="<?= shop_e($s['working_hours']) ?>"><?= shop_e($s['phone']) ?></a><?php endif; ?></div></div>
<div class="pv-shop-actions"><?php if($phone): ?><a href="tel:<?= shop_e($phone) ?>" data-phone-shop="<?= shop_e($s['name']) ?>" data-phone-number="<?= shop_e($s['phone']) ?>" data-phone-address="<?= shop_e($s['address']) ?>" data-phone-hours="<?= shop_e($s['working_hours']) ?>" aria-label="Позвонить"><i class="fa-solid fa-phone"></i></a><?php endif; ?><a href="https://yandex.ru/maps/?text=<?= rawurlencode('Симферополь, '.$s['address']) ?>" target="_blank" rel="noopener noreferrer" aria-label="Открыть на карте"><i class="fa-solid fa-location-arrow"></i></a></div>
</article>
<?php endforeach; ?>
</div>
<section id="pv-shop-map" class="pv-shop-map" hidden aria-label="Карта магазинов"><div id="pv-map-canvas"></div><p id="pv-map-message" role="status">Загрузка карты…</p></section>
</main>
<script>
(function(){
var points=<?= json_encode(array_values(array_map(function($s){return ['name'=>$s['name'],'address'=>$s['address'],'hours'=>$s['working_hours'],'phone'=>$s['phone'],'lat'=>$s['lat']??null,'lng'=>$s['lng']??null];},$shops)),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE) ?>;
var button=document.getElementById('pv-map-toggle'),list=document.getElementById('pv-shop-list'),panel=document.getElementById('pv-shop-map'),message=document.getElementById('pv-map-message'),map=null,loading=null,shown=false,busy=false;
function esc(s){return String(s||'').replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
function fit(){if(map&&!panel.hidden){map.container.fitToViewport();}}
function size(){panel.style.height=Math.max(200,window.innerHeight-panel.getBoundingClientRect().top-(document.querySelector('.pv-mobile-nav')?.offsetHeight||0)-8)+'px';fit();}
function init(){
 if(map){size();return Promise.resolve();}
 if(loading)return loading;
 loading=new Promise(function(resolve,reject){
 function ready(){ymaps.ready(function(){try{
 map=new ymaps.Map('pv-map-canvas',{center:[44.952117,34.102417],zoom:10,controls:['zoomControl','geolocationControl']});
 points.forEach(function(p){if(p.lat===null||p.lng===null||p.lat===''||p.lng==='')return;var lat=Number(p.lat),lng=Number(p.lng);if(!Number.isFinite(lat)||!Number.isFinite(lng)||Math.abs(lat)>90||Math.abs(lng)>180)return;
 map.geoObjects.add(new ymaps.Placemark([lat,lng],{balloonContentHeader:esc(p.name),balloonContentBody:esc(p.address)+'<br>'+esc(p.hours)+'<br>'+esc(p.phone)+'<br><a target="_blank" rel="noopener noreferrer" href="https://yandex.ru/maps/?rtext=~'+lat+','+lng+'&amp;rtt=auto">Построить маршрут</a>'},{preset:'islands#darkGreenDotIcon'}));
 });
 size();var bounds=map.geoObjects.getBounds();if(bounds)map.setBounds(bounds,{checkZoomRange:true,zoomMargin:35});message.hidden=true;resolve();
 }catch(e){reject(e);}});}
 if(window.ymaps){ready();return;}var s=document.createElement('script');s.src='https://api-maps.yandex.ru/2.1/?lang=ru_RU';s.onload=ready;s.onerror=reject;document.head.appendChild(s);
 }).catch(function(){loading=null;message.hidden=false;message.textContent='Не удалось загрузить карту. Вернитесь к списку и попробуйте снова.';});
 return loading;
}
function fadeOut(el){el.classList.add('pv-view-fade');return new Promise(function(resolve){setTimeout(resolve,180);});}
button.addEventListener('click',async function(){if(busy)return;busy=true;button.disabled=true;var outgoing=shown?panel:list,incoming=shown?list:panel;await fadeOut(outgoing);outgoing.hidden=true;outgoing.classList.remove('pv-view-fade');incoming.classList.add('pv-view-fade');incoming.hidden=false;shown=!shown;button.setAttribute('aria-expanded',String(shown));button.querySelector('span').textContent=shown?'Списком':'На карте';button.querySelector('i').className=shown?'fa-solid fa-list':'fa-solid fa-map';if(shown){window.scrollTo(0,0);size();init();}requestAnimationFrame(function(){requestAnimationFrame(function(){incoming.classList.remove('pv-view-fade');});});setTimeout(function(){busy=false;button.disabled=false;},190);});
window.addEventListener('resize',function(){if(shown)size();});
})();
</script>
<?php include __DIR__.'/mobile_nav.php'; ?>
</body></html>
