<?php
// Seasonal public-site decoration. Server time, not the visitor's device clock.
$pvNyPage = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
if (!in_array($pvNyPage, ['index.php', 'catalog.php', 'product.php', 'shops.php', 'cabinet.php'], true)) return false;
require_once __DIR__.'/seasonal_calendar.php';
$pvHolidayDb=function_exists('get_db_connection')?get_db_connection():($db??null);
$pvHoliday=pv_holiday_current($pvHolidayDb);
if(!$pvHoliday) return false;
if($pvHoliday['theme']!=='newyear') return include __DIR__.'/seasonal_other.php';
$pvNyGreeting=pv_holiday_greeting($pvHoliday,pv_holiday_today());
?>
<style>
body.pv-ny-season{background:radial-gradient(ellipse at 9% 0%,rgba(15,92,65,.24),transparent 40%),radial-gradient(ellipse at 91% 4%,rgba(137,26,38,.19),transparent 35%),#050807}
.pv-ny-season .site-header{background:linear-gradient(110deg,rgba(8,29,23,.97),rgba(12,14,18,.96) 52%,rgba(40,15,19,.96));border-bottom-color:rgba(244,205,127,.42)}
.pv-ny-season .site-header::after{content:"";position:absolute;left:0;right:0;bottom:-13px;height:24px;pointer-events:none;background-repeat:repeat-x;background-position:top center;background-size:180px 24px;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='180' height='24' viewBox='0 0 180 24'%3E%3Cpath d='M0 4 Q45 20 90 4 T180 4' fill='none' stroke='%23347755' stroke-width='2'/%3E%3Cpath d='M0 4l10-4m-5 6 8 6m6-4 9-7m-2 9 10 5m8-3 9-9m-3 9 10 5m9-7 9-6m-2 6 8 5m7-11 10 5m-2-3 9-5m8 3 10 6m-2-5 8-5m8 4 9 5m-1-5 9-5m6 0 10 5' stroke='%232b6649' stroke-width='1.5' stroke-linecap='round'/%3E%3Cg fill='%23f6d486'%3E%3Ccircle cx='16' cy='10' r='5' opacity='.18'/%3E%3Ccircle cx='16' cy='10' r='2.5'/%3E%3Ccircle cx='84' cy='8' r='5' opacity='.18'/%3E%3Ccircle cx='84' cy='8' r='2.5'/%3E%3Ccircle cx='152' cy='9' r='5' opacity='.18'/%3E%3Ccircle cx='152' cy='9' r='2.5'/%3E%3C/g%3E%3Cg fill='%23e86164'%3E%3Ccircle cx='49' cy='13' r='5' opacity='.18'/%3E%3Ccircle cx='49' cy='13' r='2.5'/%3E%3Ccircle cx='118' cy='5' r='5' opacity='.18'/%3E%3Ccircle cx='118' cy='5' r='2.5'/%3E%3C/g%3E%3C/svg%3E")}
.pv-ny-season .site-header .logo-icon{position:relative}
.pv-ny-season .site-header .logo-icon::after{content:"";position:absolute;z-index:1;pointer-events:none;top:-.24em;left:-.23em;width:1em;height:.73em;transform:rotate(-17deg);background:center/contain no-repeat url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 46'%3E%3Cpath d='M8 32 Q15 3 37 4 Q47 6 56 24 L46 28 Q36 17 30 33Z' fill='%23b92035' stroke='%23e96b70' stroke-width='2'/%3E%3Cpath d='M9 29 Q22 25 43 29 L44 38 Q23 41 6 36Z' fill='%23fff7e7'/%3E%3Ccircle cx='56' cy='27' r='7' fill='%23fff7e7'/%3E%3C/svg%3E")}
.pv-ny-scene{position:fixed;inset:0;overflow:hidden;pointer-events:none;z-index:0}
.pv-ny-pine{position:absolute;top:66px;width:clamp(115px,20vw,290px);height:auto;opacity:.72;filter:drop-shadow(0 7px 18px rgba(0,0,0,.4))}
.pv-ny-pine--left{left:0}.pv-ny-pine--right{right:0;transform:scaleX(-1)}
.pv-ny-flake{position:absolute;top:-28px;left:var(--x);width:var(--s);height:var(--s);border-radius:50%;background:#e8f5ff;box-shadow:0 0 5px rgba(193,225,255,.5);opacity:var(--o);animation:pvNyFall var(--d) linear var(--delay) infinite;will-change:transform}
.pv-ny-flake:nth-child(5n){border-radius:0;background:transparent;box-shadow:none;width:12px;height:12px}
.pv-ny-flake:nth-child(5n)::before{content:"❄";display:block;font:12px/1 sans-serif;color:#d9ecf8;text-shadow:0 0 8px #a5c9d8}
@keyframes pvNyFall{0%{transform:translate3d(0,-12px,0)}100%{transform:translate3d(var(--drift),calc(100vh + 58px),0)}}
.pv-ny-season .hero-section{background:radial-gradient(ellipse at 0% 50%,rgba(17,90,62,.13),transparent 63%),radial-gradient(ellipse at 100% 10%,rgba(142,25,42,.13),transparent 65%)}
.pv-ny-greeting{position:relative;display:flex;align-items:center;gap:12px;width:fit-content;max-width:100%;margin:0 0 20px;padding:12px 19px 12px 14px;border:1px solid rgba(243,202,121,.46);border-radius:13px;background:linear-gradient(110deg,rgba(18,65,48,.94),rgba(44,25,23,.9));box-shadow:0 6px 26px rgba(0,0,0,.25),inset 0 1px 0 rgba(255,230,180,.12);color:#fff3d4;font-size:clamp(.89rem,1.3vw,1.08rem);font-weight:750;line-height:1.35;letter-spacing:.01em}
.pv-ny-greeting svg{width:37px;height:37px;flex-shrink:0}
.pv-ny-greeting small{display:block;color:#e5bc70;font-size:.68rem;letter-spacing:.16em;font-weight:650;margin-bottom:3px;text-transform:uppercase}
.pv-ny-season .hero-card-glow{border-color:rgba(241,195,102,.6);box-shadow:0 0 38px rgba(15,112,74,.22),0 0 12px rgba(245,158,11,.17)}
.pv-ny-season .pv-mobile-nav{border-top-color:rgba(242,200,119,.62)}
@media(max-width:767px){.pv-ny-pine{top:54px;width:112px;opacity:.52}.pv-ny-flake:nth-child(n+19){display:none}.pv-ny-season .site-header::after{height:17px;bottom:-9px;background-size:140px 19px}.pv-ny-greeting{margin:0 auto 15px;padding:10px 13px;gap:9px;text-align:left}.pv-ny-greeting svg{width:31px;height:31px}.pv-ny-greeting small{font-size:.61rem}}
@media(prefers-reduced-motion:reduce){.pv-ny-flake{animation:none;top:var(--y);will-change:auto}.pv-ny-flake:nth-child(n+13){display:none}}
.pv-ny-season.pv-holiday-motion-0 .pv-ny-flake{animation:none;top:var(--y);will-change:auto}
.pv-ny-season.pv-holiday-motion-0 .pv-ny-flake:nth-child(n+13),.pv-ny-season.pv-holiday-motion-1 .pv-ny-flake:nth-child(n+19){display:none}
</style>
<div class="pv-ny-scene" aria-hidden="true">
<?php for ($pvNySide = 0; $pvNySide < 2; $pvNySide++): ?>
<svg class="pv-ny-pine <?= $pvNySide ? 'pv-ny-pine--right' : 'pv-ny-pine--left' ?>" viewBox="0 0 300 150" fill="none" xmlns="http://www.w3.org/2000/svg">
  <path d="M-12 1Q53 14 129 62M-8 9Q47 47 56 117M-12 0Q96 -2 238 22M-10 15Q37 22 107 102" stroke="#38674c" stroke-width="3" stroke-linecap="round"/>
  <?php foreach ([[7,8,144,63],[4,15,52,119],[8,3,242,22],[2,20,105,104]] as $pvNyBranch):
      [$pvNyX1,$pvNyY1,$pvNyX2,$pvNyY2]=$pvNyBranch;
      for ($pvNyNeedle=1;$pvNyNeedle<=13;$pvNyNeedle++):
          $pvNyT=$pvNyNeedle/14;$pvNyX=$pvNyX1+($pvNyX2-$pvNyX1)*$pvNyT;$pvNyY=$pvNyY1+($pvNyY2-$pvNyY1)*$pvNyT;$pvNyLen=29-15*$pvNyT;
  ?>
  <path d="M<?= round($pvNyX,1) ?> <?= round($pvNyY,1) ?>l<?= round($pvNyLen*.55,1) ?> <?= round(-$pvNyLen,1) ?>M<?= round($pvNyX,1) ?> <?= round($pvNyY,1) ?>l<?= round(-$pvNyLen*.28,1) ?> <?= round($pvNyLen*.84,1) ?>" stroke="<?= $pvNyNeedle%2 ? '#397b56' : '#245a40' ?>" stroke-width="2.3" stroke-linecap="round"/>
  <?php endfor; endforeach; ?>
  <g stroke="#e9c47b" stroke-width="1"><path d="M79 34v38M158 22v31M32 44v42"/><rect x="76" y="69" width="6" height="5" rx="1" fill="#e9c47b"/><rect x="155" y="50" width="6" height="5" rx="1" fill="#e9c47b"/><rect x="29" y="83" width="6" height="5" rx="1" fill="#e9c47b"/></g>
  <circle cx="79" cy="87" r="13" fill="#ad233b" stroke="#e17076"/><ellipse cx="75" cy="81" rx="3" ry="5" fill="#fbb1a5" opacity=".55"/>
  <circle cx="158" cy="64" r="9" fill="#c99a44" stroke="#f7dca0"/><ellipse cx="155" cy="61" rx="2" ry="3" fill="#fff1c4"/>
  <circle cx="32" cy="98" r="10" fill="#d6ac5d" stroke="#f7dca0"/><path d="M24 96q8 6 16 0" stroke="#fff0c1" opacity=".8"/>
  <g fill="#f7d58d"><circle cx="20" cy="14" r="2"/><circle cx="58" cy="24" r="2"/><circle cx="104" cy="34" r="2"/><circle cx="194" cy="15" r="2"/><circle cx="44" cy="57" r="2"/></g>
</svg>
<?php endfor; ?>
<?php for ($pvNyI=0;$pvNyI<36;$pvNyI++):
    $pvNyX=($pvNyI*37+7)%100;$pvNyY=($pvNyI*23+11)%100;$pvNyS=2+($pvNyI%4);$pvNyD=15+($pvNyI*7%16);$pvNyDelay=-($pvNyI*11%$pvNyD);$pvNyDrift=($pvNyI%2?1:-1)*(18+$pvNyI%5*9);$pvNyO=0.22+($pvNyI%4)*0.12;
?>
<span class="pv-ny-flake" style="--x:<?= $pvNyX ?>%;--y:<?= $pvNyY ?>%;--s:<?= $pvNyS ?>px;--d:<?= $pvNyD ?>s;--delay:<?= $pvNyDelay ?>s;--drift:<?= $pvNyDrift ?>px;--o:<?= number_format($pvNyO,2,'.','') ?>"></span>
<?php endfor; ?>
</div>
<template id="pv-ny-greeting-template"><div class="pv-ny-greeting"><svg viewBox="0 0 42 42" fill="none" aria-hidden="true"><path d="M21 2l4 7 8 1-6 6 1 8-7-4-7 4 1-8-6-6 8-1z" fill="#f4cc7b" opacity=".2"/><path d="M21 8l2.5 4.5 5 .8-3.5 3.8.8 5-4.8-2.4-4.8 2.4.8-5-3.5-3.8 5-.8z" fill="#ffda87"/><path d="M21 21l-10 11h20L21 21Z" fill="#3b9265"/><path d="M21 15l-8 11h16L21 15Z" fill="#4ba271"/><path d="M21 27L8 37h26L21 27Z" fill="#317a53"/><path d="M19 36h4v5h-4z" fill="#d0a158"/><circle cx="17" cy="27" r="1.7" fill="#ef7776"/><circle cx="25" cy="32" r="1.6" fill="#ffdb83"/></svg><span><small>Пивляндия · Праздничные дни</small><?= htmlspecialchars($pvNyGreeting,ENT_QUOTES,'UTF-8') ?></span></div></template>
<script>
(function(){
    document.body.classList.add('pv-ny-season','pv-holiday-motion-<?= (int)$pvHoliday['motion'] ?>');
    function addGreeting(){
        var hero=document.querySelector('.hero-content');
        var tpl=document.getElementById('pv-ny-greeting-template');
        if(hero && tpl && !hero.querySelector('.pv-ny-greeting')) hero.insertBefore(tpl.content.cloneNode(true),hero.firstChild);
    }
    if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',addGreeting,{once:true}); else addGreeting();
})();
</script>
<?php return true; ?>
