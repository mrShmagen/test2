<?php
// Shared customer-facing mobile navigation.
$page=basename($_SERVER['SCRIPT_NAME']??'');
$mobileTab=$_GET['tab']??'loyalty';
?>
<nav class="pv-mobile-nav" aria-label="Основное меню">
 <a href="index.php" data-section="home"><i class="fa-solid fa-house"></i><span>Главная</span></a>
 <a href="index.php#catalog-section" data-section="catalog"><i class="fa-solid fa-layer-group"></i><span>Каталог</span></a>
 <a href="cabinet.php?tab=loyalty" class="pv-mobile-card" data-section="loyalty"><i class="fa-solid fa-credit-card"></i><span>Моя карта</span></a>
 <a href="shops.php" data-section="shops"><i class="fa-solid fa-location-dot"></i><span>Магазины</span></a>
 <a href="cabinet.php?tab=profile" data-section="profile"><i class="fa-solid fa-user"></i><span>Кабинет</span></a>
</nav>
<div id="pv-card-overlay" class="pv-card-overlay" hidden>
 <section class="pv-card-dialog" role="dialog" aria-modal="true" aria-labelledby="pv-card-title">
 <button type="button" class="pv-card-close" aria-label="Закрыть">&times;</button>
 <h2 id="pv-card-title">Моя карта</h2><p id="pv-card-cashback"></p>
 <div id="pv-card-qr"></div><p id="pv-card-message" role="status"></p>
 <a id="pv-card-link" class="btn btn-primary" href="cabinet.php?tab=loyalty" hidden>Привязать карту</a>
 </section>
</div>
<script>
(function(){
 var page=<?= json_encode($page) ?>, tab=<?= json_encode(is_string($mobileTab)?$mobileTab:'loyalty',JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
 function mark(){var active=page==='cabinet.php'?(tab==='loyalty'?'loyalty':'profile'):page==='shops.php'?'shops':page==='product.php'?'catalog':location.hash==='#catalog-section'?'catalog':location.hash==='#shops-section'?'shops':'home';document.querySelectorAll('.pv-mobile-nav a').forEach(function(a){a.classList.toggle('active',a.dataset.section===active);});}
 mark();window.addEventListener('hashchange',mark);
 var trigger=document.querySelector('.pv-mobile-card'),overlay=document.getElementById('pv-card-overlay'),qr=document.getElementById('pv-card-qr'),msg=document.getElementById('pv-card-message'),cash=document.getElementById('pv-card-cashback'),link=document.getElementById('pv-card-link'),seq=0,previousOverflow='';
 function closeCard(){seq++;overlay.hidden=true;qr.textContent='';document.body.style.overflow=previousOverflow;trigger.focus();}
 function loadQR(){return new Promise(function(resolve,reject){if(window.QRCode){resolve();return;}var s=document.createElement('script');s.src='https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js';s.onload=resolve;s.onerror=reject;document.head.appendChild(s);});}
 function openCard(){
 var run=++seq;if(overlay.hidden)previousOverflow=document.body.style.overflow;overlay.hidden=false;document.body.style.overflow='hidden';qr.textContent='';cash.textContent='';msg.textContent='Загрузка карты…';link.hidden=true;overlay.querySelector('button').focus();
 fetch('mobile_card.php',{credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json();}).then(function(d){
 if(run!==seq)return;
 if(d.status==='auth'){closeCard();location.href='index.php?open_cabinet=card';return;}
 if(d.status==='unlinked'){msg.textContent='У вас пока нет привязанной карты.';link.hidden=false;return;}
 if(d.status==='inactive'){msg.textContent='Карта временно недоступна.';return;}
 if(d.status!=='ok')throw Error('card');
 cash.textContent=d.cashback==null?'':'Кешбэк '+Number(d.cashback).toLocaleString('ru-RU')+'%';
 return loadQR().then(function(){if(run!==seq)return;new QRCode(qr,{text:d.barcode,width:320,height:320,correctLevel:QRCode.CorrectLevel.M});msg.textContent='Покажите QR-код кассиру';});
 }).catch(function(){if(run===seq)msg.textContent='Не удалось загрузить карту. Попробуйте ещё раз.';});
 }
 trigger.addEventListener('click',function(e){e.preventDefault();openCard();});
 overlay.querySelector('button').addEventListener('click',closeCard);
 overlay.addEventListener('click',function(e){if(e.target===overlay)closeCard();});
 document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!overlay.hidden)closeCard();});
 if(page==='index.php'&&new URLSearchParams(location.search).get('show_card')==='1'){history.replaceState(null,'',location.pathname);openCard();}

 if(page==='index.php'){
 var dest=new URLSearchParams(location.search).get('open_cabinet');
 if(dest==='profile'||dest==='loyalty'||dest==='card'){
 document.addEventListener('DOMContentLoaded',function(){if(typeof openModal==='function')openModal('auth-modal');});
 }
 }
})();
</script>
