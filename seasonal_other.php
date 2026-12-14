<?php
// Render other festive themes only through the validated public calendar.
if(!isset($pvHoliday)||!is_array($pvHoliday)) return false;
$pvHT=pv_holiday_themes()[$pvHoliday['theme']];
$pvHG=pv_holiday_greeting($pvHoliday,pv_holiday_today());
?>
<style>
body.pv-holiday-season{background:radial-gradient(ellipse at 0% 0%,var(--pv-h-a),transparent 40%),radial-gradient(ellipse at 100% 0%,var(--pv-h-b),transparent 35%),#080b0c}
.pv-holiday-season .site-header{background:linear-gradient(105deg,var(--pv-h-a),#101419 53%,var(--pv-h-b));border-bottom:1px solid var(--pv-h-gold)}
.pv-holiday-season .site-header::after{content:"";position:absolute;left:0;right:0;bottom:-6px;height:9px;pointer-events:none;background:radial-gradient(ellipse,var(--pv-h-gold) 0 22%,transparent 30%) 0 0/24px 9px repeat-x}
.pv-holiday-season .hero-section{background:linear-gradient(120deg,rgba(0,0,0,.2),transparent 65%)}
.pv-holiday-season .hero-card-glow{border-color:var(--pv-h-gold);box-shadow:0 0 24px rgba(0,0,0,.5)}
.pv-holiday-season :is(.product-card,.combo-card,.related-card){border-color:var(--pv-h-a);background:linear-gradient(150deg,var(--pv-h-a),#121619 65%)}
.pv-holiday-season :is(.product-card,.combo-card,.related-card)::before{content:"";position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,var(--pv-h-a),var(--pv-h-gold),var(--pv-h-b));z-index:4;pointer-events:none}
.pv-holiday-season .product-image-title span::before{background:var(--pv-h-gold)}
.pv-holiday-season .site-footer{position:relative;background:linear-gradient(110deg,var(--pv-h-a),#101619 58%,var(--pv-h-b));border-top:1px solid var(--pv-h-gold)}
.pv-holiday-season .site-footer::before{content:"";position:absolute;top:0;left:0;right:0;height:12px;pointer-events:none;background:radial-gradient(ellipse,var(--pv-h-gold) 0 20%,transparent 30%) 0 0/28px 12px repeat-x}
.pv-holiday-season .footer-col h4{color:var(--pv-h-gold)}
.pv-holiday-season .pv-mobile-nav{border-top-color:var(--pv-h-gold)}
.pv-holiday-greeting{display:flex;align-items:center;gap:12px;width:fit-content;max-width:100%;margin:0 0 20px;padding:13px 18px;border:1px solid var(--pv-h-gold);border-radius:13px;background:linear-gradient(115deg,var(--pv-h-a),var(--pv-h-b));color:#fff;font-weight:750;line-height:1.4;box-shadow:0 7px 22px rgba(0,0,0,.22)}
.pv-holiday-greeting b{font-size:1.8rem;line-height:1;color:var(--pv-h-gold);flex:none}.pv-holiday-greeting small{display:block;color:var(--pv-h-gold);font-size:.68rem;letter-spacing:.11em;text-transform:uppercase}
.pv-holiday-footer-note{text-align:center;color:var(--pv-h-gold);margin:0 0 14px;font-weight:700}
.pv-holiday-scene{position:fixed;inset:0;overflow:hidden;pointer-events:none;z-index:0}
.pv-holiday-scene .pv-holiday-particle{position:absolute;left:var(--x);top:-30px;font-size:var(--s);color:var(--pv-h-gold);opacity:.28;animation:pvHolidayDrift var(--d) linear var(--delay) infinite;will-change:transform}
@keyframes pvHolidayDrift{from{transform:translate3d(0,0,0) rotate(0)}to{transform:translate3d(40px,calc(100vh + 60px),0) rotate(100deg)}}
.pv-holiday-motion-0 .pv-holiday-particle{animation:none;top:var(--y);will-change:auto}
.pv-holiday-motion-0 .pv-holiday-particle:nth-child(n+9),.pv-holiday-motion-1 .pv-holiday-particle:nth-child(n+13){display:none}
.pv-holiday-season[data-pv-holiday-theme="victory"] .pv-holiday-scene{display:none}
.pv-holiday-season[data-pv-holiday-theme="victory"] .site-header::after,.pv-holiday-season[data-pv-holiday-theme="victory"] .site-footer::before{display:none}
.pv-holiday-season[data-pv-holiday-theme="russia"] .site-header::after{height:5px;bottom:-4px;background:linear-gradient(180deg,#eee 0 33%,#3368ba 33% 66%,#bd3945 66%)}
@media(max-width:767px){.pv-holiday-greeting{margin:0 auto 14px;padding:10px 12px;text-align:left;font-size:.9rem}.pv-holiday-greeting b{font-size:1.45rem}.pv-holiday-scene .pv-holiday-particle:nth-child(n+13){display:none}}
@media(prefers-reduced-motion:reduce){.pv-holiday-scene .pv-holiday-particle{animation:none;top:var(--y);will-change:auto}.pv-holiday-scene .pv-holiday-particle:nth-child(n+9){display:none}}
</style>
<div class="pv-holiday-scene" aria-hidden="true">
<?php for($pvHI=0;$pvHI<26;$pvHI++): ?>
<span class="pv-holiday-particle" style="--x:<?= ($pvHI*37+7)%100 ?>%;--y:<?= ($pvHI*23+11)%100 ?>%;--s:<?= 12+($pvHI%5)*3 ?>px;--d:<?= 15+$pvHI*7%16 ?>s;--delay:-<?= $pvHI*11%(15+$pvHI*7%16) ?>s"><?= pv_holiday_e($pvHT[5+$pvHI%2]) ?></span>
<?php endfor; ?>
</div>
<template id="pv-holiday-greeting"><div class="pv-holiday-greeting"><b aria-hidden="true"><?= pv_holiday_e($pvHT[1]) ?></b><span><small>Пивляндия · <?= pv_holiday_e($pvHoliday['name']) ?></small><?= pv_holiday_e($pvHG) ?></span></div></template>
<template id="pv-holiday-footer"><p class="pv-holiday-footer-note"><?= pv_holiday_e($pvHG) ?></p></template>
<script>
(function(){
    var theme=<?= json_encode($pvHoliday['theme'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
    var colors=<?= json_encode(array_slice($pvHT,2,3),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
    document.body.classList.add('pv-holiday-season','pv-holiday-motion-<?= (int)$pvHoliday['motion'] ?>');
    document.body.dataset.pvHolidayTheme=theme;
    ['--pv-h-a','--pv-h-b','--pv-h-gold'].forEach(function(key,i){document.body.style.setProperty(key,colors[i]);});
    function render(){
        var hero=document.querySelector('.hero-content'),footer=document.querySelector('.site-footer .footer-bottom');
        if(hero)hero.insertBefore(document.getElementById('pv-holiday-greeting').content.cloneNode(true),hero.firstChild);
        if(footer)footer.insertBefore(document.getElementById('pv-holiday-footer').content.cloneNode(true),footer.firstChild);
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',render,{once:true});else render();
})();
</script>
<?php return true; ?>
