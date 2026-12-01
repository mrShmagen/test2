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
.pv-lottery{max-width:520px;margin:auto;text-align:center;padding:16px;border:1px solid var(--border-color);border-radius:18px;background:rgba(127,127,127,.04)}
.pv-lottery-wheel-wrap{width:min(310px,85%);aspect-ratio:1;margin:24px auto;position:relative}
.pv-lottery-wheel{width:100%;height:100%;border:5px solid #d5a030;border-radius:50%;box-sizing:border-box;box-shadow:0 0 25px #c58f302e;transition:transform 4s cubic-bezier(.12,.65,.14,1);position:relative}
.pv-lottery-wheel:after{content:'1 Л';position:absolute;inset:37%;background:#222;border:3px solid #efb840;color:#ffd77d;border-radius:50%;display:grid;place-items:center;font-size:1.3rem;font-weight:800}
.pv-lottery-pointer{position:absolute;left:50%;top:-9px;transform:translateX(-50%);z-index:2;width:0;height:0;border-left:15px solid transparent;border-right:15px solid transparent;border-top:36px solid #ffd364;filter:drop-shadow(0 2px 3px #000)}
.pv-lottery-modes{display:grid;gap:8px;text-align:left;margin:16px 0}
.pv-lottery-modes label{border:1px solid var(--border-color);border-radius:10px;padding:12px;cursor:pointer}
.pv-lottery-result{position:relative;overflow:hidden;padding:18px;border:1px solid #c89b3b;border-radius:12px;margin:12px 0}
.pv-lottery-confetti{position:absolute;top:-15px;width:7px;height:12px;pointer-events:none;animation:pvLotteryFall 2.4s linear forwards}
@keyframes pvLotteryFall{to{transform:translate(var(--drift),290px) rotate(540deg);opacity:0}}
@media(prefers-reduced-motion:reduce){.pv-lottery-wheel{transition-duration:.1s}.pv-lottery-confetti{display:none}}
</style>
<div class="pv-lottery">
<h3><?= lottery_e($ls['prize']) ?></h3>
<?php if($test): ?><p>Тестовый режим — реальные промокоды не выдаются.</p><?php else: ?>
<p>Покупки за вчера без табака: <b><?= number_format((float)$ls['amount'],2,',',' ') ?> ₽</b></p>
<p>Доступно попыток: <b><?= (int)$ls['left'] ?></b></p>
<?php if($gift): ?><p>Для вас доступен разовый гарантированный подарок.</p><?php endif; endif; ?>
<div class="pv-lottery-wheel-wrap"><div class="pv-lottery-pointer"></div><div class="pv-lottery-wheel" id="pvLotteryWheel"></div></div>
<div style="display:flex;justify-content:center;gap:14px;font-size:.85rem"><span style="color:#d5a030">● Выигрыш</span><span style="color:var(--text-secondary)">● Без выигрыша</span></div>
<form id="pvLotteryForm" method="post" action="cabinet.php?tab=lottery">
<input type="hidden" name="lottery_play" value="1"><input type="hidden" name="lottery_csrf" value="<?= lottery_e(lottery_csrf()) ?>"><input type="hidden" name="lottery_day" value="<?= lottery_e($ls['day']) ?>"><input type="hidden" name="lottery_token" value="<?= bin2hex(random_bytes(16)) ?>">
<div class="pv-lottery-modes">
<?php if(!$ls['locked']||$ls['locked']==='combined'): ?><label><input type="radio" name="lottery_choice" value="combined" data-chance="<?= $combined ?>" checked> Одно вращение — <b><?= $combined ?>%</b></label><?php endif; ?>
<?php if(!$test&&(!$ls['locked']||$ls['locked']==='split')): ?><label><input type="radio" name="lottery_choice" value="split" data-chance="<?= $split ?>" <?= $ls['locked']==='split'?'checked':'' ?>> По одной попытке — <b><?= $split ?>%</b> за вращение<?php if($gift): ?> (первый подарок гарантирован)<?php endif; ?></label><?php endif; ?>
</div>
<button class="btn btn-primary" type="submit" id="pvLotteryButton" style="width:100%;font-weight:800">Крутить рулетку</button>
</form>
<div id="pvLotteryResult" role="status" aria-live="polite" hidden class="pv-lottery-result"></div>
<button type="button" class="btn btn-secondary" id="pvLotteryNext" hidden>Продолжить</button>
</div>
<script>
(function(){
const form=document.getElementById('pvLotteryForm'),wheel=document.getElementById('pvLotteryWheel'),button=document.getElementById('pvLotteryButton'),result=document.getElementById('pvLotteryResult'),next=document.getElementById('pvLotteryNext');
function chance(){return Number(form.querySelector('input[name=lottery_choice]:checked').dataset.chance);}
function paint(p){wheel.style.background='conic-gradient(#e9b33c 0% '+p+'%, #424752 '+p+'% 100%)';}
paint(chance());form.addEventListener('change',()=>paint(chance()));
next.addEventListener('click',()=>location.reload());
form.addEventListener('submit',async e=>{
e.preventDefault();if(button.disabled)return;button.disabled=true;result.hidden=true;
const data=new FormData(form);form.querySelectorAll('input[type=radio]').forEach(x=>x.disabled=true);
try{
const response=await fetch(form.action,{method:'POST',body:data,credentials:'same-origin'}),r=await response.json();
if(!r.ok)throw new Error(r.error||'Не удалось выполнить вращение.');
paint(r.chance);
const angle=r.won?r.chance*1.8:(r.chance+100)*1.8;
wheel.style.transform='rotate('+(2160+360-angle)+'deg)';
setTimeout(()=>{
result.hidden=false;result.replaceChildren();
const h=document.createElement('h3');h.textContent=r.won?'Поздравляем!':'В этот раз не повезло';result.append(h);
const p=document.createElement('p');p.textContent=r.won?(r.test?'Тестовый выигрыш, промокод не выдан.':r.prize+' — выигрыш сохранён в личном кабинете.'):'Попробуйте снова, если остались попытки.';result.append(p);
if(r.code){const c=document.createElement('strong');c.textContent=r.code;result.append(c);const note=document.createElement('p');note.textContent='Промокод пока ожидает подключения касс.';result.append(note);const link=document.createElement('a');link.href='cabinet.php?tab=loyalty';link.textContent='Мои промокоды';result.append(link);}
if(r.won)for(let i=0;i<55;i++){const c=document.createElement('i');c.className='pv-lottery-confetti';c.style.left=Math.random()*100+'%';c.style.background=['#ffc33d','#fff','#ed713e','#66cc99'][i%4];c.style.animationDelay=Math.random()*.7+'s';c.style.setProperty('--drift',(Math.random()*180-90)+'px');result.append(c);}
form.hidden=true;next.hidden=false;
},matchMedia('(prefers-reduced-motion: reduce)').matches?150:4100);
}catch(err){result.hidden=false;result.textContent=err.message;button.disabled=false;form.querySelectorAll('input[type=radio]').forEach(x=>x.disabled=false);}
});
})();
</script>
<?php endif; ?>
