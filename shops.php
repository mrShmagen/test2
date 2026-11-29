<?php
if(session_status()===PHP_SESSION_NONE)session_start();
require_once __DIR__.'/pass.php';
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
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>Магазины — Пивляндия</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__.'/style.css') ?>">
</head><body class="pv-shops-page">
<header class="site-header"><div class="container"><div class="header-inner">
<a href="index.php" class="neon-logo"><span class="logo-icon"><i class="fa-solid fa-beer-mug-empty"></i></span><div><span class="brand-name">ПИВЛЯНДИЯ</span><div style="font-size:.7rem;color:var(--gold-light)">СИМФЕРОПОЛЬ • 7 ТОЧЕК</div></div></a>
<div class="header-actions"><a class="header-phone" href="tel:+79180642817" aria-label="Позвонить"><i class="fa-solid fa-phone-volume"></i></a></div>
</div></div></header>
<main class="container pv-shops-main">
<div class="pv-shops-heading"><h1>Магазины <small><?= count($shops) ?></small></h1><a href="index.php#shops-section" class="btn btn-secondary btn-sm"><i class="fa-solid fa-map"></i> На карте</a></div>
<?php if($failed): ?><p>Список временно недоступен.</p><?php endif; ?>
<div class="pv-shops-list">
<?php foreach($shops as $s): $phone=preg_replace('/[^0-9+]/','',(string)($s['phone']??'')); ?>
<article class="shop-item pv-shop-row">
<div class="pv-shop-info"><h2 class="shop-item-title"><i class="fa-solid fa-location-dot"></i> <?= shop_e($s['name']) ?></h2>
<div class="shop-item-address"><?= shop_e($s['address']) ?></div>
<div class="shop-item-meta"><span><i class="fa-regular fa-clock"></i> <?= shop_e($s['working_hours']) ?></span><?php if($phone): ?><a href="tel:<?= shop_e($phone) ?>"><?= shop_e($s['phone']) ?></a><?php endif; ?></div></div>
<div class="pv-shop-actions"><?php if($phone): ?><a href="tel:<?= shop_e($phone) ?>" aria-label="Позвонить"><i class="fa-solid fa-phone"></i></a><?php endif; ?><a href="https://yandex.ru/maps/?text=<?= rawurlencode('Симферополь, '.$s['address']) ?>" target="_blank" rel="noopener noreferrer" aria-label="Открыть на карте"><i class="fa-solid fa-location-arrow"></i></a></div>
</article>
<?php endforeach; ?>
</div></main>
<?php include __DIR__.'/mobile_nav.php'; ?>
</body></html>
