<?php include __DIR__.'/phone_info.php'; ?>
<?php
// Shared customer-facing mobile navigation.
$page=basename($_SERVER['SCRIPT_NAME']??'');
$mobileTab=$_GET['tab']??'loyalty';
require_once __DIR__.'/cabinet_access.php';
require_once __DIR__.'/cabinet_menu.php';
$navUser = $_SESSION['user'] ?? null;
$navDb = function_exists('get_db_connection') ? get_db_connection() : ($db ?? null);
$navCabinetAllowed = (int)($navUser['id'] ?? 0) > 0 && pv_cabinet_allowed($navDb, $navUser);
$navLogin = !$navCabinetAllowed && (!(int)($navUser['id'] ?? 0) ||
    (pv_cabinet_audience($navUser) === 'user_3' && empty($navUser['cabinet_password_verified'])));
$navShowCard = $navCabinetAllowed || $navLogin;
$navColumns = $navShowCard ? 5 : 3;
?>
<nav class="pv-mobile-nav" aria-label="Основное меню" style="grid-template-columns:repeat(<?= $navColumns ?>,minmax(0,1fr))">
 <a href="index.php" data-section="home"><i class="fa-solid fa-house"></i><span>Главная</span></a>
 <a href="catalog.php" data-section="catalog"><i class="fa-solid fa-layer-group"></i><span>Каталог</span></a>
 <?php if ($navShowCard): ?>
 <a href="<?= $navCabinetAllowed?'cabinet.php?tab=loyalty':'index.php?open_cabinet=card' ?>" class="pv-mobile-card" data-section="loyalty"><i class="fa-solid fa-credit-card"></i><span>Моя карта</span></a>
 <?php endif; ?>
 <a href="shops.php" data-section="shops"><i class="fa-solid fa-location-dot"></i><span>Магазины</span></a>
 <?php if ($navCabinetAllowed): ?>
 <div class="pv-cabinet-nav-slot">
 <button type="button" class="pv-cabinet-menu-toggle" data-section="profile" aria-label="Открыть меню личного кабинета" aria-expanded="false" aria-controls="pv-cabinet-menu"><i class="fa-solid fa-chevron-up pv-cabinet-chevron" aria-hidden="true"></i><i class="fa-solid fa-user" aria-hidden="true"></i><span>Кабинет</span></button>
 <div id="pv-cabinet-menu" class="pv-cabinet-menu" hidden>
 <?= pv_cabinet_menu_links($navDb) ?>
 <?php if(($_SESSION['user']['role']??'')==='admin'): ?><a href="admin.php"><i class="fa-solid fa-user-shield"></i> Админка</a><?php endif; ?>
 <a href="cabinet.php?action=logout"><i class="fa-solid fa-arrow-right-from-bracket"></i> Выйти</a>
 </div>
 </div>
 <?php elseif ($navLogin): ?>
 <a href="index.php?open_cabinet=login"><i class="fa-solid fa-right-to-bracket"></i><span>Войти</span></a>
 <?php endif; ?>
</nav>
<?php if ($navShowCard): ?>
<div id="pv-card-overlay" class="pv-card-overlay" hidden>
 <section class="pv-card-dialog" role="dialog" aria-modal="true" aria-labelledby="pv-card-title">
 <button type="button" class="pv-card-close" aria-label="Закрыть">&times;</button>
 <h2 id="pv-card-title">Моя карта</h2>
 <div id="pv-card-qr"></div><p id="pv-card-message" role="status"></p>
 <a id="pv-card-conditions" href="cabinet.php?tab=loyalty#cashback-conditions" hidden>Условия кешбэка</a>
 <a id="pv-card-link" class="btn btn-primary" href="cabinet.php?tab=loyalty#cabinet-card" hidden>Привязать карту</a>
 <div id="pv-card-auth" class="pv-card-auth" hidden>
 <a class="btn btn-primary" href="index.php?open_cabinet=login"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i> Войти</a>
 <a class="btn btn-outline" href="index.php?auth=register"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Зарегистрироваться</a>
 </div>
 </section>
</div>
<style>
.pv-card-dialog.pv-card-guest{background:#171e29;color:#f5f6fa;border:1px solid rgba(251,191,36,.4);padding:36px 22px 24px}
.pv-card-dialog.pv-card-guest .pv-card-close{background:#262e3b;color:#f5f6fa}
.pv-card-dialog.pv-card-guest #pv-card-qr{display:none}
#pv-card-conditions:not([hidden]){display:inline-block;margin:4px 0 8px;color:inherit;text-decoration:underline;text-underline-offset:3px;font-size:.88rem}
.pv-card-dialog.pv-card-guest #pv-card-title::before{content:"";display:block;width:52px;height:36px;margin:6px auto 16px;border:2px solid #fbbf24;border-radius:8px;background:linear-gradient(to bottom,transparent 9px,#fbbf24 9px 15px,transparent 15px)}
.pv-card-dialog.pv-card-guest #pv-card-message{color:#d5dbe4;line-height:1.55;margin:12px 0 20px}
.pv-card-auth{display:grid;gap:10px}
.pv-card-auth .btn{width:100%;justify-content:center;text-decoration:none}
</style>
<?php endif; ?>
<script>
(function(){
 var page=<?= json_encode($page) ?>, tab=<?= json_encode(isset($active_tab)&&is_string($active_tab)?$active_tab:(is_string($mobileTab)?$mobileTab:'loyalty'),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
 function mark(){var active=page==='cabinet.php'?'profile':page==='shops.php'?'shops':(page==='product.php'||page==='catalog.php')?'catalog':location.hash==='#catalog-section'?'catalog':location.hash==='#shops-section'?'shops':'home';document.querySelectorAll('.pv-mobile-nav [data-section]').forEach(function(a){a.classList.toggle('active',a.dataset.section===active);});}
 mark();window.addEventListener('hashchange',mark);
 var menuToggle=document.querySelector('.pv-cabinet-menu-toggle'),menu=document.getElementById('pv-cabinet-menu');
 if(menuToggle&&menu){
 function closeMenu(){menu.hidden=true;menuToggle.setAttribute('aria-expanded','false');}
 menuToggle.addEventListener('click',function(e){e.stopPropagation();menu.hidden=!menu.hidden;menuToggle.setAttribute('aria-expanded',String(!menu.hidden));});
 document.addEventListener('click',function(e){if(!menu.contains(e.target)&&!menuToggle.contains(e.target))closeMenu();});
 document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!menu.hidden){closeMenu();menuToggle.focus();}});
 menu.addEventListener('click',function(e){if(e.target.closest('a'))closeMenu();});
 menu.querySelectorAll('a').forEach(function(a){var t=new URL(a.href).searchParams.get('tab');if(page==='cabinet.php'&&t===tab){a.classList.add('current');a.setAttribute('aria-current','page');}});
 }

 var trigger=document.querySelector('.pv-mobile-card'),overlay=document.getElementById('pv-card-overlay'),qr=document.getElementById('pv-card-qr'),msg=document.getElementById('pv-card-message'),conditions=document.getElementById('pv-card-conditions'),link=document.getElementById('pv-card-link'),seq=0,previousOverflow='',cardKeyboard=false;
 if(trigger&&overlay){
 var guest=<?= $navCabinetAllowed?'false':'true' ?>,auth=document.getElementById('pv-card-auth'),dialog=overlay.querySelector('.pv-card-dialog');
 function showGuestCard(){guest=true;dialog.classList.add('pv-card-guest');qr.textContent='';conditions.hidden=true;link.hidden=true;msg.textContent='Для получения карты необходимо войти или зарегистрироваться.';auth.hidden=false;}
 function closeCard(){if(overlay.hidden)return;seq++;overlay.hidden=true;qr.textContent='';document.body.style.overflow=previousOverflow;if(cardKeyboard){trigger.focus({preventScroll:true});}else{if(document.activeElement&&overlay.contains(document.activeElement))document.activeElement.blur();trigger.blur();}cardKeyboard=false;}
 function loadQR(){return new Promise(function(resolve,reject){if(window.QRCode){resolve();return;}var s=document.createElement('script');s.src='https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js';s.onload=resolve;s.onerror=reject;document.head.appendChild(s);});}
 function openCard(){
 if(menuToggle&&menu){menu.hidden=true;menuToggle.setAttribute('aria-expanded','false');}
 var run=++seq;if(overlay.hidden)previousOverflow=document.body.style.overflow;overlay.hidden=false;document.body.style.overflow='hidden';qr.textContent='';conditions.hidden=true;msg.textContent='Загрузка карты…';link.hidden=true;auth.hidden=true;dialog.classList.remove('pv-card-guest');overlay.querySelector('button').focus();
 if(guest){showGuestCard();return;}
 fetch('mobile_card.php',{credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json();}).then(function(d){
 if(run!==seq)return;
 if(d.status==='auth'){showGuestCard();return;}
 if(d.status==='unlinked'){msg.textContent='У вас пока нет привязанной карты.';link.hidden=false;return;}
 if(d.status==='disabled'){msg.textContent='Личный кабинет отключён.';return;}
 if(d.status==='inactive'){msg.textContent='Карта временно недоступна.';return;}
 if(d.status!=='ok')throw Error('card');
 conditions.hidden=false;
 return loadQR().then(function(){if(run!==seq)return;new QRCode(qr,{text:d.barcode,width:320,height:320,correctLevel:QRCode.CorrectLevel.M});msg.textContent='Покажите QR-код кассиру';});
 }).catch(function(){if(run===seq)msg.textContent='Не удалось загрузить карту. Попробуйте ещё раз.';});
 }
 trigger.addEventListener('click',function(e){e.preventDefault();cardKeyboard=e.detail===0;openCard();});
 overlay.querySelector('button').addEventListener('click',closeCard);
 conditions.addEventListener('click',closeCard);
 overlay.addEventListener('click',function(e){if(e.target===overlay)closeCard();});
 document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!overlay.hidden)closeCard();});
 if(page==='index.php'&&new URLSearchParams(location.search).get('show_card')==='1'){history.replaceState(null,'',location.pathname);openCard();}

 }

 if(page==='index.php'){
 var dest=new URLSearchParams(location.search).get('open_cabinet');
 if(dest==='profile'||dest==='loyalty'||dest==='card'||dest==='login'){
 document.addEventListener('DOMContentLoaded',function(){
 var age=document.getElementById('age-modal');
 function showLogin(){if(age&&age.classList.contains('active'))return false;if(typeof showAuthTab==='function')showAuthTab('login');if(typeof openModal==='function')openModal('auth-modal');return true;}
 if(!showLogin()&&age){var observer=new MutationObserver(function(){if(showLogin())observer.disconnect();});observer.observe(age,{attributes:true,attributeFilter:['class']});}
 });
 }
 }
})();
</script>
