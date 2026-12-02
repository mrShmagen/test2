<?php
if (!defined('DB_NAME')||!isset($user_id)) {http_response_code(403);exit;}
try {$ls=lottery_state($user_id);}catch(Throwable $e){error_log('Lottery view: '.$e->getMessage());$ls=['available'=>false,'reason'=>'Розыгрыш временно недоступен.'];}
?>
<div class="cabinet-panel-header"><h2><i class="fa-solid fa-gift" style="color:var(--gold-primary);margin-right:8px"></i>Ежедневный розыгрыш</h2></div>
<?php
try {$ui=lottery_ui_state($ls);}catch(Throwable $e){
 $ui=['available'=>false,'reason'=>'Розыгрыш временно недоступен.','day'=>lottery_today(),'left'=>0,'units'=>0,'amount'=>0,'prize'=>'1 литр пива','test'=>false,'gift'=>false,'split'=>0,'combined'=>0,'step'=>5,'max'=>100,'step_amount'=>500,'custom_units'=>false,'token'=>'','boost_enabled'=>false,'boost_eligible'=>false,'boost_left'=>0,'boost_title'=>''];
}
?>
<style>
.pv-lottery{max-width:530px;margin:auto;text-align:center;padding:clamp(12px,3vw,24px);border:1px solid var(--border-color);border-radius:24px;background:radial-gradient(ellipse at 50% 35%,rgba(231,174,55,.10),transparent 65%),rgba(127,127,127,.035)}
.pv-lottery h3{margin:0 0 12px;font-size:1.35rem}
.pv-lottery-meta{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:12px 0}
.pv-lottery-meta>div{min-width:0;padding:12px 5px;border:1px solid var(--border-color);border-radius:13px;background:rgba(127,127,127,.06)}
.pv-lottery-meta small{display:block;color:var(--text-secondary);font-size:.76rem}
.pv-lottery-meta strong{display:block;margin-top:3px;font-size:clamp(1rem,4vw,1.4rem)}
.pv-lottery-wheel-wrap{width:min(340px,90%);aspect-ratio:1;margin:24px auto 16px;position:relative;isolation:isolate;border-radius:50%;box-shadow:0 10px 38px #0005,0 0 35px #d2a13c22}
.pv-lottery-wheel{position:absolute;inset:0;border-radius:50%;box-sizing:border-box;background:conic-gradient(#fff0b0,#b47719,#fff2b1,#b67a20,#ffdc7f,#8c5111,#fff0b0);padding:3.2%;transition:transform 6.3s cubic-bezier(.10,.62,.13,1);will-change:transform;overflow:hidden}
.pv-lottery-track{position:absolute;inset:3.2%;border:1px solid #ffdfa9;border-radius:50%;background:#15171c;box-shadow:inset 0 0 9px #000}
.pv-lottery-face{position:absolute;inset:7%;border-radius:50%;border:1px solid #c69336;overflow:hidden;box-shadow:inset 0 0 24px #0009}
.pv-lottery-face svg{display:block;width:100%;height:100%;overflow:hidden;touch-action:manipulation}
.pv-lottery-sector{outline:none}
.pv-lottery-sector.is-selectable{cursor:pointer}
.pv-lottery-sector.is-selectable:focus-visible .pv-lottery-sector-base{stroke:#fff4b2;stroke-width:2}
.pv-lottery-sector text{pointer-events:none;user-select:none;font-size:8px;font-weight:700}
.pv-lottery-wheel{transition:none}
.pv-lottery-wheel.is-spinning{transition:transform 6.3s cubic-bezier(.10,.62,.13,1)}
.pv-lottery-pointer{pointer-events:none}
.pv-lottery-select{display:grid;grid-template-columns:1fr 1fr;gap:7px;margin:12px 0 5px}
.pv-lottery-select button{font:inherit;font-size:.81rem;font-weight:700;padding:9px 5px;min-height:42px;border:1px solid var(--border-color);border-radius:11px;color:inherit;background:rgba(127,127,127,.06);cursor:pointer}
.pv-lottery-select button[aria-pressed=true]{border-color:#e5b34d;background:#e7b44824;box-shadow:0 0 0 1px #e5b34d66}
.pv-lottery-select button:disabled{opacity:.55;cursor:default}
.pv-lottery-counter,.pv-lottery-hint,.pv-lottery-message{font-size:.79rem;color:var(--text-secondary);margin:7px 0;line-height:1.4}
.pv-lottery-counter{font-weight:750;color:var(--gold-primary,#c8942c)}
.pv-lottery [hidden]{display:none!important}
.pv-lottery-rules{text-align:left;margin:16px 0 0;padding:14px;border:1px solid var(--border-color);border-radius:13px;font-size:.84rem;line-height:1.55}
.pv-lottery-rules h4{margin:0 0 8px;font-size:1rem}
.pv-lottery-rules ol{margin:0;padding-left:20px}
.pv-lottery-rules li+li{margin-top:5px}
.pv-lottery-wheel-stage{position:relative}
.pv-lottery-boost{display:flex;justify-content:flex-end;margin:2px 0 0}
.pv-lottery-boost:not([hidden])+.pv-lottery-wheel-wrap{margin-top:12px}
.pv-lottery-boost button{position:relative;display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:38px;max-width:100%;padding:5px 10px;border:1px solid #63d995;border-radius:10px;background:linear-gradient(180deg,#61d88d 0%,#269d53 48%,#13763b 51%,#168248 100%);color:#fff;font:inherit;font-size:.78rem;font-weight:850;line-height:1.15;cursor:pointer;box-shadow:inset 0 1px 1px #ffffff70,0 3px 9px #0f7d3e50;text-shadow:0 1px 2px #064526}
.pv-lottery-boost button[aria-pressed=true]{background:linear-gradient(180deg,#78eda8,#229a51 49%,#127b40 51%,#17944d);box-shadow:inset 0 1px 1px #ffffff80,0 0 0 1px #8df9b6,0 0 13px #39e97a65}
.pv-lottery-boost button:disabled{opacity:.48;cursor:default;box-shadow:none}
.pv-lottery-boost-count{display:inline-grid;place-items:center;min-width:19px;height:19px;padding:0 4px;box-sizing:border-box;border-radius:6px;background:#064c2a70;font-size:.73rem;color:#fff;text-shadow:none}
.pv-lottery-boost-check{display:inline-grid;place-items:center;width:17px;height:17px;flex:none;border-radius:50%;background:#c9ffda;color:#087733;font-size:12px;font-weight:950;text-shadow:none;visibility:hidden}
.pv-lottery-boost button[aria-pressed=true] .pv-lottery-boost-check{visibility:visible}
.pv-lottery-boost-hint{display:block;max-width:100%;margin:7px auto 0;overflow-wrap:anywhere}
.pv-lottery-win-dialog{box-sizing:border-box;width:min(400px,calc(100% - 32px));max-width:100%;max-height:calc(100% - 32px);margin:auto;padding:0;border:1px solid #7af3aa;border-radius:22px;background:#0e783b;color:#f0fff4;box-shadow:0 20px 70px #0009,0 0 36px #2eea7460;overflow:auto;z-index:10000}
.pv-lottery-win-dialog:not([open]){display:none}
.pv-lottery-win-dialog[open]{animation:pvLotteryWinPop .28s cubic-bezier(.2,.8,.2,1) both}
.pv-lottery-win-dialog::backdrop{background:#080e0bc9;backdrop-filter:blur(4px)}
.pv-lottery-win-dialog.is-fallback{position:fixed;inset:0;box-shadow:0 0 0 100vmax #080e0bc9,0 0 36px #2eea7460}
.pv-lottery-win-inner{position:relative;isolation:isolate;overflow:hidden;padding:28px 20px 22px;text-align:center;background:radial-gradient(ellipse at 50% 0%,#a9ffce75,transparent 58%),linear-gradient(160deg,#2cbd69 0%,#15964c 45%,#096832 100%);box-shadow:inset 0 2px 2px #ffffff72}
.pv-lottery-win-inner::before{content:'';position:absolute;inset:0 0 auto;height:43%;border-radius:0 0 50% 50%;background:linear-gradient(180deg,#ffffff32,transparent);pointer-events:none;z-index:-1}
.pv-lottery-win-icon{display:grid;place-items:center;width:58px;height:58px;margin:0 auto 12px;border:1px solid #bcffcf;border-radius:50%;background:linear-gradient(145deg,#e1ffe8,#76eda0);color:#087638;font-size:30px;font-weight:900;box-shadow:0 5px 20px #004a2a65}
.pv-lottery-win-inner h3{margin:0 0 9px;color:#fff;font-size:clamp(23px,6vw,32px);line-height:1.15;text-shadow:0 2px 5px #035a2d}
.pv-lottery-win-inner p{margin:8px 0;line-height:1.45;font-size:.94rem;color:#effff4;overflow-wrap:anywhere}
.pv-lottery-win-inner strong{display:block;padding:10px 7px;margin:12px 0;border:1px solid #bdffd08a;border-radius:12px;background:#06552e6b;color:#fff;font-size:clamp(18px,5vw,25px);letter-spacing:.07em;overflow-wrap:anywhere}
.pv-lottery-win-qr{display:flex;align-items:center;justify-content:center;box-sizing:border-box;width:min(192px,100%);aspect-ratio:1;margin:15px auto 10px;padding:12px;border:1px solid #d5ffe2;border-radius:15px;background:#fff;color:#155d36;box-shadow:0 6px 20px #00492577}
.pv-lottery-win-qr canvas,.pv-lottery-win-qr img{display:block;max-width:100%;height:auto;image-rendering:pixelated}
.pv-lottery-win-dialog.is-leaving{animation:pvLotteryWinLeave .28s ease-in both}
@keyframes pvLotteryWinLeave{to{opacity:0;transform:translateY(-8px) scale(.96)}}
html.pv-prize-leaving .cabinet-panel.active{opacity:0;transition:opacity .28s ease-in}
@media(prefers-reduced-motion:reduce){.pv-lottery-win-dialog.is-leaving{animation:none}html.pv-prize-leaving .cabinet-panel.active{transition:none}}
.pv-lottery-win-inner a{display:inline-block;margin:3px 0 12px;color:#e3ffeb;text-decoration:underline;font-weight:750}
.pv-lottery-win-close{display:block;width:100%;min-height:44px;margin:12px 0 0;padding:8px;border:1px solid #d5ffe2;border-radius:11px;background:linear-gradient(180deg,#f0fff4,#b4f5c9);color:#075b2d;font:inherit;font-weight:850;cursor:pointer;box-shadow:0 4px 12px #004b2860}
.pv-lottery-win-inner .pv-lottery-confetti{z-index:2}
@keyframes pvLotteryWinPop{from{opacity:0;transform:translateY(12px) scale(.92)}to{opacity:1;transform:translateY(0) scale(1)}}
.pv-lottery-amount-select{margin:16px 0;display:grid;gap:8px}
.pv-lottery-auto-units{display:grid;gap:8px}
.pv-lottery-auto-units>label{font-weight:750;font-size:.86rem}
.pv-lottery-sector.is-manual-anchor .pv-lottery-sector-base{stroke:#fff1b1;stroke-width:1.6}
.pv-lottery-stepper{display:grid;grid-template-columns:48px minmax(0,1fr) 48px;gap:8px;align-items:center}
.pv-lottery-stepper button,.pv-lottery-quick button{min-height:44px;border:1px solid var(--border-color);border-radius:11px;color:inherit;background:rgba(127,127,127,.06);font:inherit;font-weight:750;cursor:pointer}
.pv-lottery-stepper button{font-size:1.35rem}
.pv-lottery-stepper input{width:100%;min-width:0;box-sizing:border-box;min-height:48px;text-align:center;border:1px solid #d5a030;border-radius:11px;background:transparent;color:inherit;font:inherit;font-size:1.2rem;font-weight:800;appearance:textfield;-moz-appearance:textfield}
.pv-lottery-stepper input::-webkit-inner-spin-button,.pv-lottery-stepper input::-webkit-outer-spin-button{-webkit-appearance:none;margin:0}
.pv-lottery-quick{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.pv-lottery-stepper button:disabled,.pv-lottery-quick button:disabled,.pv-lottery-stepper input:disabled{opacity:.5;cursor:default}
.pv-lottery-current-chance{display:flex;align-items:center;justify-content:space-between;padding:11px 13px;border:1px solid #d5a03088;border-radius:12px;background:#d5a03013;font-size:.85rem}
.pv-lottery-current-chance strong{color:var(--gold-primary,#c8942c);font-size:1.65rem;line-height:1.15}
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
@media(prefers-reduced-motion:reduce){.pv-lottery-wheel.is-spinning{transition-duration:.1s}.pv-lottery-confetti{display:none}.pv-lottery-win-dialog[open]{animation:none}}
</style>
<div class="pv-lottery">
<h3 id="pvLotteryPrize"><?= lottery_e($ui['prize']) ?></h3>
<div id="pvLotteryMeta" class="pv-lottery-meta" <?= $ui['test']?'hidden':'' ?>><div><small id="pvLotteryPeriod">Покупки за <?= !empty($ui['same_day'])?'сегодня':'вчера' ?></small><strong id="pvLotteryAmount"><?= number_format($ui['amount'],2,',',' ') ?> ₽</strong><small>Без табака</small></div><div><small>Осталось попыток</small><strong id="pvLotteryLeft"><?= $ui['left'] ?></strong></div></div>
<p id="pvLotteryGift" <?= $ui['gift']&&!$ui['test']?'':'hidden' ?>>Для вас доступен разовый гарантированный подарок.</p>
<div class="pv-lottery-select" aria-label="Расстановка выигрышных полей">
<button type="button" id="pvLotteryAuto" aria-pressed="true">Авторасстановка</button>
<button type="button" id="pvLotteryManual" aria-pressed="false">Ручной выбор</button>
</div>
<p id="pvLotteryCounter" class="pv-lottery-counter" aria-live="polite"></p>
<p id="pvLotteryHint" class="pv-lottery-hint"></p>
<div class="pv-lottery-wheel-stage">
<div class="pv-lottery-boost" id="pvLotteryBoostWrap" <?= $ui['boost_enabled']?'':'hidden' ?>>
<button type="button" id="pvLotteryBoost" aria-pressed="false" aria-describedby="pvLotteryBoostHint" disabled>Усилить ×2 <span id="pvLotteryBoostCount" class="pv-lottery-boost-count"><?= (int)($ui['boost_left']??0) ?></span> <span class="pv-lottery-boost-check" aria-hidden="true">✓</span></button>
</div>
<div class="pv-lottery-wheel-wrap">
<div class="pv-lottery-wheel" id="pvLotteryWheel"><div class="pv-lottery-track"></div>
<div class="pv-lottery-face">
<svg id="pvLotteryFace" viewBox="0 0 200 200" role="group" aria-label="Рулетка из 20 полей">
<defs>
<radialGradient id="pvLotteryGold"><stop offset="0" stop-color="#f9de8d"/><stop offset=".68" stop-color="#edb744"/><stop offset="1" stop-color="#b77a20"/></radialGradient>
<radialGradient id="pvLotteryDark"><stop offset="0" stop-color="#555963"/><stop offset=".72" stop-color="#343842"/><stop offset="1" stop-color="#22252d"/></radialGradient>
</defs>
<g id="pvLotterySectors"></g>
</svg></div></div>
<div class="pv-lottery-hub"><strong>1 Л</strong><small>ПРИЗ</small></div><div class="pv-lottery-pointer"></div>
</div>
<div class="pv-lottery-legend"><span style="color:#d5a030">● Выигрыш</span><span>● Без выигрыша</span></div>
<small class="pv-lottery-hint pv-lottery-boost-hint" id="pvLotteryBoostHint" <?= $ui['boost_enabled']?'':'hidden' ?>></small>
</div>
<form id="pvLotteryForm" method="post" action="cabinet.php?tab=lottery">
<input type="hidden" name="lottery_play" value="1"><input type="hidden" name="lottery_csrf" value="<?= lottery_e(lottery_csrf()) ?>"><input type="hidden" name="lottery_day" value="<?= lottery_e($ui['day']) ?>"><input type="hidden" name="lottery_token" value="<?= lottery_e($ui['token']) ?>">
<input type="hidden" name="lottery_choice" value="split">
<input type="hidden" name="lottery_units" value="1">
<input type="hidden" name="lottery_boost" value="0">
<div class="pv-lottery-amount-select">
<div class="pv-lottery-auto-units" id="pvLotteryAutoUnits">
<label for="pvLotteryUnits">Сколько попыток использовать?</label>
<div class="pv-lottery-stepper">
<button type="button" id="pvLotteryMinus" aria-label="Уменьшить количество попыток">−</button>
<input id="pvLotteryUnits" type="number" inputmode="numeric" min="1" max="<?= $ui['left'] ?>" step="1" value="1" aria-label="Количество попыток">
<button type="button" id="pvLotteryPlus" aria-label="Увеличить количество попыток">+</button>
</div>
<div class="pv-lottery-quick">
<button type="button" id="pvLotteryOne">Одна попытка</button>
<button type="button" id="pvLotteryMax">Все попытки</button>
</div>
<small class="pv-lottery-hint" id="pvLotteryUnitsHint" hidden>Пока доступны одна или все попытки.</small>
</div>

<div class="pv-lottery-current-chance"><span>Шанс выигрыша</span><strong id="pvLotteryChance"><?= $ui['split'] ?>%</strong></div>
</div>
<button class="btn btn-primary pv-lottery-spin" type="submit" id="pvLotteryButton" disabled>Крутить колесо</button>
</form>
<p id="pvLotteryMessage" class="pv-lottery-message" role="status" hidden></p>
<div id="pvLotteryResult" role="status" aria-live="polite" hidden class="pv-lottery-result"></div>
<dialog id="pvLotteryWinDialog" class="pv-lottery-win-dialog" aria-labelledby="pvLotteryWinTitle" aria-modal="true">
<div class="pv-lottery-win-inner" id="pvLotteryWinInner">
<div class="pv-lottery-win-icon" aria-hidden="true">✓</div>
<h3 id="pvLotteryWinTitle">Поздравляем!</h3>
<div id="pvLotteryWinContent"></div>
<button type="button" class="pv-lottery-win-close" id="pvLotteryWinClose" autofocus>Добавить QR в личный кабинет</button>
</div>
</dialog>
<div class="pv-lottery-rules">
<h4>Как участвовать?</h4>
<ol>
<li>Совершайте покупки с привязанной картой лояльности. За каждые полные <b><?= lottery_e(number_format($ui['step_amount'],2,',',' ')) ?> ₽</b> в одном чеке без табака начисляется одна попытка <?= !empty($ui['same_day'])?'сегодня':'на следующий день' ?>. Остатки чеков не складываются.</li>
<li>Попытка даёт <?= (int)$ui['step'] ?>% шанса. Выберите количество автоматически или нажимайте на поля колеса вручную.</li>
<li>Запустите колесо. Золотое поле означает выигрыш, тёмное — проигрыш. Максимальный шанс <?= (int)$ui['max'] ?>%.</li>
<li>Выигранный приз сохраняется в разделе «Мои промокоды».</li>
<?php if($ui['boost_enabled']): ?><li>Усиление ×2: <?= lottery_e($ui['boost_title']) ?>. Подходящий товар должен быть в чеке, который даёт попытку. За каждую целую единицу подходящего товара, купленную за <?= !empty($ui['same_day'])?'сегодня':'вчера' ?>, начисляется одно усиление. Оно удваивает шанс одного вращения до установленного максимума. При вращении расходуется одно усиление, независимо от результата; включение и выключение кнопки ничего не расходует.</li><?php endif; ?>
</ol>
<p style="margin:9px 0 0">Участие 18+. Учитываются покупки <?= !empty($ui['same_day'])?'сегодня':'предыдущего календарного дня' ?> по Москве. Возвраты и отменённые чеки не участвуют.</p>
</div>
</div>
<script>
(function(){
"use strict";
const byId=id=>document.getElementById(id);
const form=byId('pvLotteryForm'),wheel=byId('pvLotteryWheel'),button=byId('pvLotteryButton'),result=byId('pvLotteryResult'),face=byId('pvLotterySectors'),auto=byId('pvLotteryAuto'),manual=byId('pvLotteryManual'),counter=byId('pvLotteryCounter'),hint=byId('pvLotteryHint'),message=byId('pvLotteryMessage');
const unitsInput=byId('pvLotteryUnits'),minus=byId('pvLotteryMinus'),plus=byId('pvLotteryPlus'),one=byId('pvLotteryOne'),maxButton=byId('pvLotteryMax'),chanceLabel=byId('pvLotteryChance'),unitsHint=byId('pvLotteryUnitsHint'),autoUnits=byId('pvLotteryAutoUnits'),boostButton=byId('pvLotteryBoost'),boostWrap=byId('pvLotteryBoostWrap'),boostHint=byId('pvLotteryBoostHint'),boostCount=byId('pvLotteryBoostCount'),winDialog=byId('pvLotteryWinDialog'),winInner=byId('pvLotteryWinInner'),winContent=byId('pvLotteryWinContent'),winClose=byId('pvLotteryWinClose');
let state=<?= json_encode($ui,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
const storageKey='pvLotteryAngle:v2:<?= (int)$user_id ?>:'+state.day;
const NS='http://www.w3.org/2000/svg',COUNT=20,STEP=18;
let selection=[],manualMode=false,busy=false,pending=null,selectedUnits=1,showingLast=false,lastChance=null,boostOn=false,boostOrder=[];
function shuffleBoost(){
 boostOrder=Array.from({length:COUNT},(_,i)=>i);
 for(let i=COUNT-1;i>0;i--){const j=Math.floor(Math.random()*(i+1));[boostOrder[i],boostOrder[j]]=[boostOrder[j],boostOrder[i]];}
}
// Compare bonus allocation, not the original selected sectors.
function boostSignature(p){return Array.from({length:COUNT},(_,i)=>goldSize(i,p).toFixed(6)).join(',');}
function rerollBoost(){
 const p=chance(),previous=boostOrder.length?boostSignature(p):null;
 for(let tries=0;tries<16;tries++){
  shuffleBoost();
  if(previous===null||boostSignature(p)!==previous)return;
 }
 // If the chance fills the whole wheel, a different visible layout is impossible.
 // Otherwise try swapping any two positions to avoid an identical allocation.
 for(let i=0;i<COUNT;i++)for(let j=i+1;j<COUNT;j++){
  [boostOrder[i],boostOrder[j]]=[boostOrder[j],boostOrder[i]];
  if(boostSignature(p)!==previous)return;
  [boostOrder[i],boostOrder[j]]=[boostOrder[j],boostOrder[i]];
 }
}
const mod=a=>((a%360)+360)%360;
let rotation=0;
try {const saved=sessionStorage.getItem(storageKey);if(saved!==null&&Number.isFinite(Number(saved)))rotation=mod(Number(saved));}catch(e){}
wheel.style.transform='rotate('+rotation+'deg)';
function baseChance(){
 if(!state.available||selectedUnits<1)return 0;
 if(state.gift||state.test)return Number(state.split)||0;
 return Math.min(Number(state.max),selectedUnits*Number(state.step));
}
function chance(){return boostOn?Math.min(Number(state.max),baseChance()*2):baseChance();}
function need(p){return Math.ceil(p/5);}
function manualLimit(){
 if(!state.available)return 0;
 if(state.gift||state.test||!state.custom_units)return 1;
 return Math.min(COUNT,state.left,Math.max(1,Math.ceil(Number(state.max)/Math.max(1,Number(state.step)))));
}
function refreshManualUnits(){if(manualMode)selectedUnits=selection.length;}
function automatic(p){const n=need(p);return Array.from({length:n},(_,i)=>Math.floor(i*COUNT/n));}
function fit(p,fill){const n=need(p);selection=selection.slice(0,n);if(fill){for(const i of automatic(p).concat(Array.from({length:COUNT},(_,i)=>i))){if(selection.length===n)break;if(!selection.includes(i))selection.push(i);}}}
function baseGoldSize(i,p){
 const rank=selection.indexOf(i);
 const total=p*3.6;
 if(!manualMode)return rank<0?0:Math.min(STEP,Math.max(0,total-rank*STEP));
 // A tap consumes one attempt. Preserve the exact winning area for custom odds:
 // small chances use part of each chosen field; larger chances fill additional fields.
 if(!selection.length)return 0;
 if(rank>=0)return Math.min(STEP,total/selection.length);
 const extra=total-selection.length*STEP;
 if(extra<=0)return 0;
 let otherRank=0;
 for(let j=0;j<i;j++)if(!selection.includes(j))otherRank++;
 return Math.min(STEP,Math.max(0,extra-otherRank*STEP));
}
function goldSize(i,p){
 if(!boostOn)return baseGoldSize(i,p);
 const base=Math.min(baseChance(),p);
 const sizes=Array.from({length:COUNT},(_,j)=>baseGoldSize(j,base));
 let extra=Math.max(0,(p-base)*3.6);
 // The order stays fixed while active and is shuffled on every activation.
 // Prefer completely dark fields; partial fields are filled only when needed.
 const order=boostOrder.filter(j=>sizes[j]<1e-8).concat(boostOrder.filter(j=>sizes[j]>=1e-8&&sizes[j]<STEP-1e-8));
 for(const j of order){const add=Math.min(STEP-sizes[j],extra);sizes[j]+=add;extra-=add;if(extra<=1e-8)break;}
 return sizes[i];
}
function point(a,r){const t=a*Math.PI/180;return [100+r*Math.sin(t),100-r*Math.cos(t)];}
function wedge(start,end){const a=point(start,100),b=point(end,100);return 'M 100 100 L '+a.join(' ')+' A 100 100 0 0 1 '+b.join(' ')+' Z';}
function svg(tag,attrs){const el=document.createElementNS(NS,tag);Object.keys(attrs).forEach(k=>el.setAttribute(k,attrs[k]));return el;}
const sectors=[];
for(let i=0;i<COUNT;i++){
 const a=i*STEP,b=a+STEP;
 const g=svg('g',{'class':'pv-lottery-sector'});
 const base=svg('path',{'class':'pv-lottery-sector-base',d:wedge(a,b),fill:'url(#pvLotteryDark)'});
 const gold=svg('path',{fill:'url(#pvLotteryGold)','pointer-events':'none'});
 const boundary=svg('path',{d:wedge(a,b),fill:'none',stroke:'#15171c','stroke-width':'.65','pointer-events':'none'});
 const xy=point(a+STEP/2,80),label=svg('text',{x:xy[0],y:xy[1],'text-anchor':'middle','dominant-baseline':'central'});
 g.append(base,gold,boundary,label);face.append(g);
 g.addEventListener('click',()=>toggle(i));
 g.addEventListener('keydown',e=>{if(e.key===' '||e.key==='Enter'){e.preventDefault();toggle(i);}});
 sectors.push({g,gold,label});
}
function isEditable(){return state.available&&!busy&&!pending;}
function paint(p){
 sectors.forEach(({g,gold,label},i)=>{
  const size=goldSize(i,p),active=selection.includes(i);
  if(size>0){gold.setAttribute('d',wedge(i*STEP,i*STEP+size));gold.removeAttribute('display');}else gold.setAttribute('display','none');
  const anchor=manualMode&&active;
  const specialAnchor=anchor&&(size<STEP-.0001||p!==selection.length*5);
  g.classList.toggle('is-manual-anchor',specialAnchor);
  label.textContent=size>=STEP-.0001?'★':(size>0?'◐':(anchor?'✓':'·'));
  label.setAttribute('fill',size>STEP/2?'#43270b':'#d0d2d8');
  g.setAttribute('aria-label','Поле '+(i+1)+(anchor?', выбрано':'')+(size>0?(size<STEP-.0001?', частично выигрышное':', выигрышное'):', тёмное'));
  g.classList.toggle('is-selectable',isEditable());
  g.setAttribute('role','button');g.setAttribute('tabindex',isEditable()?'0':'-1');g.setAttribute('aria-pressed',String(manualMode?active:size>0));g.setAttribute('aria-disabled',String(!isEditable()));
 });
}
function setMessage(t){message.textContent=t||'';message.hidden=!t;}
function updateControls(preserveWheel){
 refreshManualUnits();
 if(!state.boost_eligible||selectedUnits<1||baseChance()>=Number(state.max))boostOn=false;
 const p=chance(),n=need(baseChance()),locked=busy||!!pending||!state.available,limit=manualLimit();
 autoUnits.hidden=manualMode||!state.available;
 boostWrap.hidden=boostHint.hidden=!state.boost_enabled;
 boostButton.disabled=locked||!state.boost_eligible||selectedUnits<1||baseChance()>=Number(state.max);
 boostButton.setAttribute('aria-pressed',String(boostOn));
 boostCount.textContent=String(Math.max(0,Number(state.boost_left)||0));
 form.elements.lottery_boost.value=boostOn?'1':'0';
 const boosts=Math.max(0,Number(state.boost_left)||0);
 boostHint.textContent=boosts>0?('Доступно усилений: '+boosts+'. '+(boostOn?'За вращение будет списано одно усиление.':'Одно усиление удваивает шанс одного вращения.')):('Нет доступных усилений. Условие покупки за '+(state.same_day?'сегодня':'вчера')+': '+(state.boost_title||'уточняется')+'.');
 unitsInput.min=state.available?1:0;unitsInput.max=Math.max(0,state.left);
 unitsInput.value=String(selectedUnits);form.elements.lottery_units.value=String(selectedUnits);
 unitsInput.disabled=locked||!state.custom_units;
 minus.disabled=locked||!state.custom_units||selectedUnits<=1;
 plus.disabled=locked||!state.custom_units||selectedUnits>=state.left;
 one.disabled=locked||selectedUnits===1;maxButton.disabled=locked||selectedUnits===state.left;
 maxButton.textContent='Все попытки ('+state.left+')';
 unitsHint.hidden=!!state.custom_units||!state.available;
 chanceLabel.textContent=p+'%';
 auto.disabled=manual.disabled=locked;
 auto.setAttribute('aria-pressed',String(!manualMode));manual.setAttribute('aria-pressed',String(manualMode));
 button.disabled=busy||!state.available||(!pending&&(manualMode?selection.length===0:selection.length!==n));
 if(pending&&!busy)button.disabled=false;
 button.textContent=busy?'Рулетка вращается…':pending?'Повторить запрос':state.available?'Крутить колесо':'Попыток нет';
 counter.textContent=state.available?'Выбрано '+selection.length+' из '+(manualMode?limit:n)+' полей':'Нет доступных попыток';
 const remainder=p%5;
 if(!state.available)hint.textContent=state.reason||'Нет доступных попыток.';
 else if(manualMode){
  hint.textContent=selection.length===0?'Выберите хотя бы одно поле на колесе.':'Нажмите на поле, чтобы добавить попытку или снять выбор.';
  if(!state.custom_units&&state.left>1)hint.textContent+=' Пока в ручном режиме доступна одна попытка.';
  else if(state.gift||state.test)hint.textContent+=' Доступен специальный режим.';
  else if(Number(state.step)!==5||Number(state.max)%5!==0)hint.textContent+=' Одно нажатое поле — одна попытка; золотая площадь соответствует шансу.';
  if(state.custom_units&&!state.gift&&!state.test&&limit===COUNT&&state.left>COUNT&&Number(state.max)>COUNT*Number(state.step))hint.textContent+=' Для большего количества используйте авторасстановку.';
 }else hint.textContent='Нажмите на любое поле, чтобы перейти к ручному выбору.'+(remainder?' Последнее золотое поле окрашено частично.':'');
 if(preserveWheel){
  if(state.available&&lastChance!==p&&(!manualMode||selection.length>0))hint.textContent='Колесо показывает предыдущий результат. Поля следующего вращения обновятся при выборе количества, поля или запуске.';
  sectors.forEach(({g})=>{g.classList.toggle('is-selectable',isEditable());g.setAttribute('tabindex',isEditable()?'0':'-1');g.setAttribute('aria-disabled',String(!isEditable()));});
  return;
 }
 showingLast=false;paint(p);
}
function prepareUnits(value){
 if(busy||pending||!state.available||manualMode)return;
 let n=Number(value);
 if(!Number.isSafeInteger(n))n=selectedUnits;
 n=Math.max(1,Math.min(state.left,n));
 if(!state.custom_units&&n!==1&&n!==state.left)n=1;
 selectedUnits=n;
 selection=automatic(baseChance());
 setMessage('');updateControls(false);
}
minus.addEventListener('click',()=>prepareUnits(selectedUnits-1));
plus.addEventListener('click',()=>prepareUnits(selectedUnits+1));
one.addEventListener('click',()=>prepareUnits(1));
maxButton.addEventListener('click',()=>prepareUnits(state.left));
unitsInput.addEventListener('input',()=>{
 const n=Number(unitsInput.value);
 if(unitsInput.value!==''&&Number.isSafeInteger(n)&&n>=1&&n<=state.left)prepareUnits(n);
 else button.disabled=true;
});
unitsInput.addEventListener('change',()=>prepareUnits(unitsInput.value===''?selectedUnits:unitsInput.value));
function toggle(i){
 if(!isEditable())return;
 if(!manualMode){
  // The first touch replaces the automatic layout with the chosen field.
  manualMode=true;selection=[];
 }
 const ix=selection.indexOf(i);
 if(ix>=0)selection.splice(ix,1);
 else if(selection.length<manualLimit())selection.push(i);
 else {setMessage('Достигнут лимит полей. Можно снять выделение с любого выбранного поля.');return;}
 refreshManualUnits();setMessage('');updateControls(false);
}
function chooseMode(isManual){
 if(busy||pending||!state.available)return;
 if(manualMode===isManual){if(showingLast)updateControls(false);return;}
 if(isManual){manualMode=true;selection=[];selectedUnits=0;}
 else {
  manualMode=false;selectedUnits=Math.max(1,Math.min(state.left,selectedUnits));
  if(!state.custom_units&&selectedUnits!==1&&selectedUnits!==state.left)selectedUnits=1;
  selection=automatic(baseChance());
 }
 setMessage('');updateControls(false);
}
boostButton.addEventListener('click',()=>{
 if(boostButton.disabled||busy||pending)return;
 boostOn=!boostOn;if(boostOn)rerollBoost();setMessage('');updateControls(false);
});
auto.addEventListener('click',()=>chooseMode(false));
manual.addEventListener('click',()=>chooseMode(true));
function sync(s){
 state=s;if(!s.boost_eligible)boostOn=false;byId('pvLotteryPrize').textContent=s.prize||byId('pvLotteryPrize').textContent;
 byId('pvLotteryMeta').hidden=!!s.test;byId('pvLotteryGift').hidden=!s.gift||s.test;
 byId('pvLotteryAmount').textContent=Number(s.amount).toLocaleString('ru-RU',{minimumFractionDigits:2,maximumFractionDigits:2})+' ₽';
 byId('pvLotteryLeft').textContent=s.left;
 byId('pvLotteryPeriod').textContent='Покупки за '+(s.same_day?'сегодня':'вчера');
 if(manualMode){selection=selection.slice(0,manualLimit());refreshManualUnits();}
 else {
  selectedUnits=s.available?Math.max(1,Math.min(s.left,selectedUnits)):0;
  if(!s.custom_units&&selectedUnits!==1&&selectedUnits!==s.left)selectedUnits=1;
 }
 form.elements.lottery_day.value=s.day;form.elements.lottery_token.value=s.token;
 setMessage(s.available?'':s.reason||'Все попытки на сегодня использованы.');
}
function stopAngle(p,won){
 const eligible=[];
 for(let i=0;i<COUNT;i++){
  const size=goldSize(i,p),a=i*STEP;
  const lo=won?a:a+size,hi=won?a+size:a+STEP;
  if(hi-lo>1e-8)eligible.push([lo,hi]);
 }
 if(!eligible.length)throw Error('Не удалось определить поле результата.');
 // Uniformly select a matching sector, then an interior point.
 const interval=eligible[Math.floor(Math.random()*eligible.length)];
 const span=interval[1]-interval[0],margin=Math.min(1.5,span*.15);
 return interval[0]+margin+Math.random()*(span-2*margin);
}
function centerWheel(){
 // Measure the stationary wrapper, not the rotating face.
 const wrap=wheel.closest('.pv-lottery-wheel-wrap');
 if(!wrap)return;
 const rect=wrap.getBoundingClientRect(),viewport=window.visualViewport;
 const visibleHeight=viewport&&viewport.height>0?viewport.height:window.innerHeight;
 const visibleTop=viewport?viewport.offsetTop:0;
 const delta=rect.top+rect.height/2-visibleTop-visibleHeight/2;
 const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;
 if(Math.abs(delta)<1)return;
 try{
  window.scrollTo({top:Math.max(0,window.scrollY+delta),behavior:reduced?'instant':'smooth'});
 }catch(e){wrap.scrollIntoView({block:'center',behavior:reduced?'auto':'smooth'});}
}
function animate(angle){
 const target=mod(-angle);
 const end=rotation+360*(5+Math.floor(Math.random()*3))+mod(target-mod(rotation));
 return new Promise(resolve=>{
  let done=false,timer;
  const finish=()=>{if(done)return;done=true;clearTimeout(timer);wheel.removeEventListener('transitionend',onEnd);wheel.classList.remove('is-spinning');rotation=end;try{sessionStorage.setItem('pvLotteryAngle:v2:<?= (int)$user_id ?>:'+state.day,String(mod(rotation)));}catch(e){}resolve();};
  const onEnd=e=>{if(e.target===wheel&&e.propertyName==='transform')finish();};
  wheel.addEventListener('transitionend',onEnd);
  wheel.classList.add('is-spinning');void wheel.offsetWidth;
  wheel.style.transform='rotate('+end+'deg)';
  timer=setTimeout(finish,matchMedia('(prefers-reduced-motion: reduce)').matches?300:6700);
 });
}
let prizeDestination=null,prizeNavigating=false;
function closeWin(){
 if(prizeDestination){
  if(prizeNavigating)return;
  prizeNavigating=true;winClose.disabled=true;
  const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;
  if(!reduced){winDialog.classList.add('is-leaving');document.documentElement.classList.add('pv-prize-leaving');}
  const go=()=>{location.assign(prizeDestination);};
  if(reduced)go();else setTimeout(go,280);
  return;
 }
 if(typeof winDialog.close==='function'&&winDialog.open)winDialog.close();
 else {winDialog.removeAttribute('open');winDialog.classList.remove('is-fallback');if(!button.disabled)button.focus();}
}
winClose.addEventListener('click',closeWin);
winDialog.addEventListener('cancel',e=>{if(prizeDestination)e.preventDefault();});
window.addEventListener('pageshow',e=>{if(e.persisted){document.documentElement.classList.remove('pv-prize-leaving');winDialog.classList.remove('is-leaving');prizeNavigating=false;winClose.disabled=false;}});
winDialog.addEventListener('close',()=>{if(!button.disabled)button.focus();});
function showResult(r,changed){
 result.replaceChildren();result.hidden=!!r.won;
 const target=r.won?winContent:result;
 target.replaceChildren();
 if(!r.won){const h=document.createElement('h3');h.textContent='В этот раз не повезло';target.append(h);}
 const p=document.createElement('p');p.textContent=r.won?(r.test?'Промокод для этого вращения не предусмотрен.':r.prize+' — выигрыш сохранён в личном кабинете.'):(state.available?'Остались попытки — можно сразу крутить колесо снова.':'Все попытки на сегодня использованы.');target.append(p);
 if(changed){const n=document.createElement('p');n.textContent='Доступный шанс обновился на сервере: '+r.chance+'%.';target.append(n);}
 prizeDestination=null;prizeNavigating=false;winClose.disabled=false;winDialog.classList.remove('is-leaving');
 if(r.won&&r.code){
  const qr=document.createElement('div');qr.className='pv-lottery-win-qr';qr.setAttribute('role','img');qr.setAttribute('aria-label','QR-код выигранного промокода');target.append(qr);
  try{
   if(typeof QRCode==='undefined')throw Error('QR unavailable');
   new QRCode(qr,{text:String(r.code),width:164,height:164,correctLevel:QRCode.CorrectLevel.H});
   qr.removeAttribute('title');
  }catch(e){qr.replaceChildren();qr.textContent='QR-код доступен в личном кабинете.';}
  const note=document.createElement('p');note.textContent='Промокод ожидает активации.';target.append(note);
  prizeDestination='cabinet.php?tab=loyalty'+(/^[a-f0-9]{64}$/.test(r.promo_focus||'')?'&prize_focus='+r.promo_focus:'');
  winClose.textContent='Добавить QR в личный кабинет';
 }else if(r.won){winClose.textContent='Закрыть';}
 if(r.won){
  winInner.querySelectorAll('.pv-lottery-confetti').forEach(c=>c.remove());
  for(let i=0;i<55;i++){const c=document.createElement('i');c.className='pv-lottery-confetti';c.style.left=Math.random()*100+'%';c.style.background=['#ffc33d','#fff','#ed713e','#66cc99'][i%4];c.style.animationDelay=Math.random()*.7+'s';c.style.setProperty('--drift',(Math.random()*180-90)+'px');winInner.append(c);}
  if(!winDialog.open){
   try {if(typeof winDialog.showModal!=='function')throw Error('dialog unsupported');winDialog.showModal();}
   catch(e){winDialog.classList.add('is-fallback');winDialog.setAttribute('open','');}
  }
  winClose.focus();
 }
}
form.addEventListener('submit',async e=>{
 e.preventDefault();if(button.disabled||busy||winDialog.open||winDialog.hasAttribute('open'))return;
 if(!pending){
  if(!state.available||(manualMode?selection.length===0:selection.length!==need(baseChance())))return;
  pending={data:new FormData(form),chance:chance(),base:baseChance(),boost:boostOn,selection:selection.slice()};
 }
 busy=true;result.hidden=true;setMessage('');updateControls(false);
 centerWheel();
 try{
  const response=await fetch(form.action,{method:'POST',body:pending.data,credentials:'same-origin',cache:'no-store'});
  const r=await response.json();
  if(!r.ok)throw Error(r.error||'Не удалось выполнить вращение.');
  if(!r.state||typeof r.state.token!=='string')throw Error('Не получено подтверждение остатка попыток.');
  const p=Number(r.chance);
  if(!Number.isInteger(p)||p<0||p>100||typeof r.won!=='boolean')throw Error('Некорректный ответ сервера.');
  const changed=p!==pending.chance;
  selection=pending.selection.slice();if(!manualMode)fit(pending.boost?Math.min(p,pending.base):p,true);
  paint(p);
  await animate(stopAngle(p,r.won));
  sync(r.state);
  boostOn=false;
  pending=null;busy=false;lastChance=p;showingLast=true;
  // Keep the result wheel visible until the next interaction, not a reload.
  if(state.available&&!manualMode)selection=automatic(baseChance());
  updateControls(true);
  showResult(r,changed);
 }catch(err){
  busy=false;setMessage((err.message||'Ошибка соединения')+' Повтор запроса использует тот же токен. Если ошибка сохраняется, обновите страницу вручную.');
  updateControls(false);
 }
});
sync(state);selection=automatic(baseChance());updateControls(false);
})();
</script>
