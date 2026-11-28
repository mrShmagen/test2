<?php
// Shared customer-facing mobile navigation.
$page=basename($_SERVER['SCRIPT_NAME']??'');
$mobileTab=$_GET['tab']??'loyalty';
?>
<nav class="pv-mobile-nav" aria-label="Основное меню">
 <a href="index.php" data-section="home"><i class="fa-solid fa-house"></i><span>Главная</span></a>
 <a href="index.php#catalog-section" data-section="catalog"><i class="fa-solid fa-layer-group"></i><span>Каталог</span></a>
 <a href="cabinet.php?tab=loyalty" class="pv-mobile-card" data-section="loyalty"><i class="fa-solid fa-credit-card"></i><span>Моя карта</span></a>
 <a href="index.php#shops-section" data-section="shops"><i class="fa-solid fa-location-dot"></i><span>Магазины</span></a>
 <a href="cabinet.php?tab=profile" data-section="profile"><i class="fa-solid fa-user"></i><span>Кабинет</span></a>
</nav>
<script>
(function(){
 var page=<?= json_encode($page) ?>, tab=<?= json_encode(is_string($mobileTab)?$mobileTab:'loyalty',JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
 function mark(){var active=page==='cabinet.php'?(tab==='loyalty'?'loyalty':'profile'):page==='product.php'?'catalog':location.hash==='#catalog-section'?'catalog':location.hash==='#shops-section'?'shops':'home';document.querySelectorAll('.pv-mobile-nav a').forEach(function(a){a.classList.toggle('active',a.dataset.section===active);});}
 mark();window.addEventListener('hashchange',mark);
 if(page==='index.php'){
 var dest=new URLSearchParams(location.search).get('open_cabinet');
 if(dest==='profile'||dest==='loyalty'){
 document.addEventListener('DOMContentLoaded',function(){if(typeof openModal==='function')openModal('auth-modal');});
 }
 }
})();
</script>
