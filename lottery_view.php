<?php
if (!defined('DB_NAME')||!isset($user_id)) {http_response_code(403);exit;}
try {$ls=lottery_state($user_id);}catch(Throwable $e){error_log('Lottery view: '.$e->getMessage());$ls=['available'=>false,'reason'=>'Розыгрыш временно недоступен.'];}
?>
<div class="cabinet-panel-header"><h2><i class="fa-solid fa-gift" style="color:var(--gold-primary);margin-right:8px"></i>Ежедневный розыгрыш</h2></div>
<?php if (!$ls['available']): ?>
<div class="loyalty-progress-card"><?= lottery_e($ls['reason']) ?></div>
<?php else:
$test=!empty($ls['test']);$gift=$ls['mode']==='gift';
$combined=$test?($ls['mode']==='test_win'?100:0):($gift?100:min($ls['max'],$ls['left']*$ls['step']));
$split=$test?$combined:($gift?100:min($ls['max'],$ls['step']));
?>
<style>
.pv-lottery{max-width:530px;margin:auto;text-align:center;padding:clamp(12px,3vw,24px);border:1px solid var(--border-color);border-radius:24px;background:radial-gradient(ellipse at 50% 35%,rgba(231,174,55,.10),transparent 65%),rgba(127,127,127,.035)}
.pv-lottery h3{margin:0 0 12px;font-size:1.35rem}
.pv-lottery-meta{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:12px 0}
.pv-lottery-meta>div{min-width:0;padding:12px 5px;border:1px solid var(--border-color);border-radius:13px;background:rgba(127,127,127,.06)}
.pv-lottery-meta small{display:block;color:var(--text-secondary);font-size:.76rem}
.pv-lottery-meta strong{display:block;margin-top:3px;font-size:clamp(1rem,4vw,1.4rem)}
.pv-lottery-wheel-wrap{width:min(340px,90%);aspect-ratio:1;margin:24px auto 16px;position:relative;isolation:isolate;border-radius:50%;box-shadow:0 10px 38px #0005,0 0 35px #d2a13c22}
.pv-lottery-wheel{position:absolute;inset:0;border-radius:50%;box-sizing:border-box;background:conic-gradient(#fff0b0,#b47719,#fff2b1,#b67a20,#ffdc7f,#8c5111,#fff0b0);padding:3.2%;transition:transform 4.3s cubic-bezier(.10,.62,.13,1);will-change:transform;overflow:hidden}
.pv-lottery-track{position:absolute;inset:3.2%;border:1px solid #ffdfa9;border-radius:50%;background:#15171c;box-shadow:inset 0 0 9px #000}
.pv-lottery-face{position:absolute;inset:8.3%;border-radius:50%;border:1px solid #c69336;overflow:hidden;box-shadow:inset 0 0 24px #0009}
.pv-lottery-face:after{content:'';position:absolute;inset:0;border-radius:50%;pointer-events:none;background:radial-gradient(circle,transparent 30%,#0001 68%,#0005 100%),linear-gradient(125deg,#fff2,transparent 45%,#0002 70%,#fff1)}
.pv-lottery-mark{position:absolute;left:50%;top:50%;width:0;height:0;pointer-events:none;color:#b9becb}
.pv-lottery-mark span{position:absolute;left:0;top:0;transform:translate(-50%,-50%);font-size:clamp(8px,2.4vw,14px);line-height:1;text-shadow:0 1px 2px #0007}
.pv-lottery-mark.win{color:#43270b}
.pv-lottery-ticks{position:absolute;inset:4.1%;border-radius:50%;background:repeating-conic-gradient(from -1deg,#fbd98a 0deg 1.4deg,transparent 1.4deg 9deg);mask:radial-gradient(transparent 0 94%,#000 94% 100%);-webkit-mask:radial-gradient(transparent 0 94%,#000 94% 100%);pointer-events:none}
.pv-lottery-hub{position:absolute;inset:35%;z-index:2;display:grid;place-content:center;border-radius:50%;background:radial-gradient(circle at 30% 20%,#55535a,#17181b 65%);border:3px solid #e8b955;box-shadow:0 0 0 3px #241c0d,0 0 0 5px #c08a2b,0 3px 14px #0009;color:#ffe4a3;line-height:1.05;pointer-events:none}
.pv-lottery-hub strong{font-size:clamp(18px,5.5vw,36px);font-weight:850}
.pv-lottery-hub small{font-size:clamp(8px,2.2vw,13px);letter-spacing:.15em;margin-top:4px}
.pv-lottery-pointer{position:absolute;left:50%;top:-4%;transform:translateX(-50%);z-index:3;width:12%;height:13%;background:linear-gradient(110deg,#fff2bd,#e8af3d 58%,#a76d19);clip-path:polygon(0 0,100% 0,50% 100%);filter:drop-shadow(0 2px 3px #000)}
.pv-lottery-legend{display:flex;justify-content:center;gap:14px;font-size:.78rem;color:var(--text-secondary)}
.pv-lottery-modes{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:10px;margin:18px 0}
.pv-lottery-mode{position:relative;min-width:0;display:block;cursor:pointer}
.pv-lottery-mode input{position:absolute;opacity:0;width:1px;height:1px}
.pv-lottery-mode-body{box-sizing:border-box;min-height:112px;height:100%;display:flex;flex-direction:column;justify-content:center;align-items:center;gap:5px;border:1px solid var(--border-color);border-radius:15px;background:rgba(127,127,127,.05);padding:12px 6px;transition:background .18s,border-color .18s,box-shadow .18s}
.pv-lottery-mode-body b{font-size:clamp(22px,6vw,32px);line-height:1.15;color:var(--gold-primary,#c8942c)}
.pv-lottery-mode-body small{font-size:.72rem;color:var(--text-secondary)}
.pv-lottery-mode-title{font-weight:800;font-size:clamp(.75rem,2.8vw,.94rem)}
.pv-lottery-mode input:checked+.pv-lottery-mode-body{border:2px solid #e5b34d;padding:11px 5px;background:linear-gradient(145deg,#e7b44824,#d5a0300a);box-shadow:0 0 0 2px #d5a03015,0 4px 16px #b1801b14}
.pv-lottery-mode input:focus-visible+.pv-lottery-mode-body{outline:2px solid #e5b34d;outline-offset:3px}
.pv-lottery-mode input:disabled+.pv-lottery-mode-body{cursor:default}
.pv-lottery-spin{width:100%;min-height:48px;font-weight:850!important;border-radius:13px!important;background:linear-gradient(115deg,#f5d477,#d6a033)!important;color:#241803!important;border:0!important;box-shadow:0 5px 17px #b07a2a33}
.pv-lottery-spin:disabled{opacity:.65}
.pv-lottery-result{position:relative;overflow:hidden;padding:18px;border:1px solid #c89b3b;border-radius:15px;margin:12px 0}
.pv-lottery-result h3{margin-bottom:8px}
.pv-lottery-result strong{display:block;font-size:1.4rem;letter-spacing:.1em;color:var(--gold-primary,#d5a030);margin:8px 0}
.pv-lottery-confetti{position:absolute;top:-15px;width:7px;height:12px;pointer-events:none;animation:pvLotteryFall 2.4s linear forwards}
@keyframes pvLotteryFall{to{transform:translate(var(--drift),290px) rotate(540deg);opacity:0}}
@media(prefers-reduced-motion:reduce){.pv-lottery-wheel{transition-duration:.1s}.pv-lottery-confetti{display:none}}
</style>
<div class="pv-lottery">
<h3><?= lottery_e($ls['prize']) ?></h3>
<?php if($test): ?><p>Тестовый режим — реальные промокоды не выдаются.</p><?php else: ?>
<div class="pv-lottery-meta"><div><small>Покупки за вчера</small><strong><?= number_format((float)$ls['amount'],2,',',' ') ?> ₽</strong><small>Без табака</small></div><div><small>Осталось попыток</small><strong id="pvLotteryLeft"><?= (int)$ls['left'] ?></strong></div></div>
<?php if($gift): ?><p>Для вас доступен разовый гарантированный подарок.</p><?php endif; endif; ?>
<div class="pv-lottery-wheel-wrap"><div class="pv-lottery-wheel" id="pvLotteryWheel"><div class="pv-lottery-track"></div><div class="pv-lottery-ticks"></div><div class="pv-lottery-face" id="pvLotteryFace"></div></div><div class="pv-lottery-hub"><strong>1 Л</strong><small>ПРИЗ</small></div><div class="pv-lottery-pointer"></div></div>
<div class="pv-lottery-legend"><span style="color:#d5a030">● Выигрыш</span><span>● Без выигрыша</span></div>
<form id="pvLotteryForm" method="post" action="cabinet.php?tab=lottery">
<input type="hidden" name="lottery_play" value="1"><input type="hidden" name="lottery_csrf" value="<?= lottery_e(lottery_csrf()) ?>"><input type="hidden" name="lottery_day" value="<?= lottery_e($ls['day']) ?>"><input type="hidden" name="lottery_token" value="<?= bin2hex(random_bytes(16)) ?>">
<div class="pv-lottery-modes">
<label class="pv-lottery-mode"><input type="radio" name="lottery_choice" value="split" data-chance="<?= $split ?>" checked><span class="pv-lottery-mode-body"><span class="pv-lottery-mode-title">По одной</span><b><?= $split ?>%</b><small>1 попытка</small></span></label>
<label class="pv-lottery-mode"><input type="radio" name="lottery_choice" value="combined" data-chance="<?= $combined ?>"><span class="pv-lottery-mode-body"><span class="pv-lottery-mode-title">Все сразу</span><b><?= $combined ?>%</b><small><?= (int)$ls['left'] ?> из <?= (int)$ls['left'] ?> попыток</small></span></label>
</div>
<button class="btn btn-primary pv-lottery-spin" type="submit" id="pvLotteryButton">Крутить рулетку</button>
</form>
<div id="pvLotteryResult" role="status" aria-live="polite" hidden class="pv-lottery-result"></div>
<button type="button" class="btn btn-secondary" id="pvLotteryNext" hidden>Продолжить</button>
</div>
<script>
(function(){
const form=document.getElementById('pvLotteryForm'),wheel=document.getElementById('pvLotteryWheel'),button=document.getElementById('pvLotteryButton'),result=document.getElementById('pvLotteryResult'),next=document.getElementById('pvLotteryNext');
function chance(){return Number(form.querySelector('input[name=lottery_choice]:checked').dataset.chance);}
const face=document.getElementById('pvLotteryFace');
let rotation=0;
function paint(p){
 p=Math.max(0,Math.min(100,Number(p)));
 const colors=p===0?'#343842 0% 100%':p===100?'#edb744 0% 100%':'#edb744 0% '+p+'%, #343842 '+p+'% 100%';
 face.style.background='repeating-conic-gradient(from 0deg, #ffffff12 0deg 8.5deg, #0000000c 8.5deg 17.5deg, #1717179c 17.5deg 18deg), conic-gradient('+colors+')';
 face.replaceChildren();
 for(let i=0;i<20;i++){
  const a=i*18+9, isWin=a<p*3.6;
  const m=document.createElement('i');m.className='pv-lottery-mark'+(isWin?' win':'');
  m.style.left=(50+35*Math.sin(a*Math.PI/180))+'%';m.style.top=(50-35*Math.cos(a*Math.PI/180))+'%';
  const symbol=document.createElement('span');symbol.textContent=isWin?'★':(i%5===0?'◆':'·');m.append(symbol);face.append(m);
 }
}
function stopAngle(p,won){
 const boundary=p*3.6;
 const low=won?0:boundary, high=won?boundary:360;
 const span=high-low;
 if(span<=0)return (low+high)/2;
 const margin=Math.min(1.25,span*.08);
 return low+margin+Math.random()*(span-2*margin);
}
paint(chance());form.addEventListener('change',()=>paint(chance()));
next.addEventListener('click',()=>location.reload());
form.addEventListener('submit',async e=>{
e.preventDefault();if(button.disabled)return;button.disabled=true;result.hidden=true;
const data=new FormData(form);form.querySelectorAll('input[type=radio]').forEach(x=>x.disabled=true);
try{
const response=await fetch(form.action,{method:'POST',body:data,credentials:'same-origin'}),r=await response.json();
if(!r.ok)throw new Error(r.error||'Не удалось выполнить вращение.');
paint(r.chance);
const angle=stopAngle(Number(r.chance),r.won);
const target=(360-angle)%360;
rotation+=360*(5+Math.floor(Math.random()*3))+((target-rotation%360+360)%360);
wheel.style.transform='rotate('+rotation+'deg)';
const left=document.getElementById('pvLotteryLeft');if(left&&Number.isInteger(r.left))left.textContent=r.left;
setTimeout(()=>{
result.hidden=false;result.replaceChildren();
const h=document.createElement('h3');h.textContent=r.won?'Поздравляем!':'В этот раз не повезло';result.append(h);
const p=document.createElement('p');p.textContent=r.won?(r.test?'Тестовый выигрыш, промокод не выдан.':r.prize+' — выигрыш сохранён в личном кабинете.'):'Попробуйте снова, если остались попытки.';result.append(p);
if(r.code){const c=document.createElement('strong');c.textContent=r.code;result.append(c);const note=document.createElement('p');note.textContent='Промокод пока ожидает подключения касс.';result.append(note);const link=document.createElement('a');link.href='cabinet.php?tab=loyalty';link.textContent='Мои промокоды';result.append(link);}
if(r.won)for(let i=0;i<55;i++){const c=document.createElement('i');c.className='pv-lottery-confetti';c.style.left=Math.random()*100+'%';c.style.background=['#ffc33d','#fff','#ed713e','#66cc99'][i%4];c.style.animationDelay=Math.random()*.7+'s';c.style.setProperty('--drift',(Math.random()*180-90)+'px');result.append(c);}
form.hidden=true;next.hidden=false;
},matchMedia('(prefers-reduced-motion: reduce)').matches?150:4400);
}catch(err){result.hidden=false;result.textContent=err.message;button.disabled=false;form.querySelectorAll('input[type=radio]').forEach(x=>x.disabled=false);}
});
})();
</script>
<?php endif; ?>
