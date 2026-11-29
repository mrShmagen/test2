<?php
// Public install metadata only; game contents still require the existing session.
if (isset($_GET['manifest'])) {
    header('Content-Type: application/manifest+json; charset=utf-8');
    echo json_encode([
        'id' => './', 'name' => 'Пивляндия: Большой пивной рейд',
        'short_name' => 'Пивной рейд', 'start_url' => './', 'scope' => './',
        'display' => 'standalone', 'orientation' => 'any',
        'background_color' => '#080f1c', 'theme_color' => '#080f1c'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
if (session_status() === PHP_SESSION_NONE) session_start();
header('Cache-Control: private, no-store, max-age=0');
$u = $_SESSION['user'] ?? [];
if (!(int)($u['id'] ?? 0) || (($u['role'] ?? '') !== 'admin' && (int)($u['id'] ?? 0) !== 3)) {
    http_response_code(403);
    // Home-screen web apps on iOS may have their own cookie/session storage.
    session_write_close();
    ?>
    <!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="black-translucent"><meta name="apple-mobile-web-app-title" content="Пивной рейд"><meta name="theme-color" content="#080f1c"><link rel="manifest" href="index.php?manifest=1"><title>Пивляндия — вход в игру</title>
    <style>*{box-sizing:border-box}body{margin:0;padding:24px;min-height:100vh;min-height:100dvh;display:grid;place-items:center;background:radial-gradient(ellipse at top,#344536,#080f1c);font:16px system-ui,Arial,sans-serif;color:#f8e6bf}.login{width:min(360px,100%);background:#19232c;border:1px solid #aa854e;border-radius:20px;padding:24px;box-shadow:0 12px 55px #0007}h1{font-size:25px;margin:0 0 12px}p{line-height:1.5;color:#d4cbb8}label{display:block;margin:14px 0 6px}input,button{width:100%;padding:12px;border-radius:9px;font:inherit;border:1px solid #9a8b70}input{background:#0e1721;color:white}button{margin-top:15px;background:#edbd69;color:#35271b;font-weight:bold}a{color:#edbd69}#error{color:#ffb5a1;min-height:1.5em}</style></head>
    <body><main class="login"><h1>🍺 Пивной рейд</h1><p>Закрытая тестовая версия. Войдите в свою учётную запись Пивляндии.</p>
    <form id="login"><label for="loginName">Логин</label><input id="loginName" autocomplete="username" required><label for="password">Пароль</label><input id="password" type="password" autocomplete="current-password" required><button type="submit">Войти в игру</button><p id="error" role="status"></p></form><a href="../index.php">На главную сайта</a></main>
    <script>document.getElementById('login').addEventListener('submit',async function(e){e.preventDefault();var b=this.querySelector('button'),err=document.getElementById('error');b.disabled=true;err.textContent='';try{var res=await fetch('../index.php?api=auth',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({login:document.getElementById('loginName').value,password:document.getElementById('password').value})});var d=await res.json();if(d.success&&d.user&&(d.user.role==='admin'||Number(d.user.id)===3)){location.replace('./');return;}err.textContent=d.success?'Тестовая версия недоступна этому аккаунту.':(d.message||'Не удалось войти.');}catch(ex){err.textContent='Ошибка соединения. Попробуйте ещё раз.';}finally{b.disabled=false;}});</script></body></html>
    <?php
    exit;
}
session_write_close();
?>
<!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>Пивляндия — Большой пивной рейд</title><link rel="manifest" href="index.php?manifest=1"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="black-translucent"><meta name="apple-mobile-web-app-title" content="Пивной рейд"><meta name="theme-color" content="#080f1c">
<style>
*{box-sizing:border-box}html,body{margin:0;min-height:100%;background:#080f1c;color:#f8ecd0;font:15px system-ui,Arial,sans-serif;overscroll-behavior:none}body{display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:100vh;min-height:100dvh;padding:12px;background:radial-gradient(ellipse at 50% 30%,#24394a,#080f1c 75%)}a{color:#e8c37d;text-decoration:none}.bar{width:min(1100px,100%);display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:9px}.brand{font-size:12px;letter-spacing:3px;color:#e8c37d}.bar button,.overlay button{font:inherit;color:#ffe9b0;background:linear-gradient(180deg,#45402f,#221e25);border:1px solid #a68b52;border-radius:10px;padding:8px 13px;cursor:pointer}.bar button:active,.overlay button:active{transform:scale(.97)}.game{width:min(1100px,100%);aspect-ratio:16/9;position:relative;overflow:hidden;border:1px solid #8e744e;border-radius:15px;box-shadow:0 25px 90px #000b,0 0 42px #bd974321;background:#101b2c;touch-action:none;user-select:none}.game canvas{display:block;width:100%;height:100%;outline:0}.overlay{position:absolute;inset:0;display:grid;place-items:center;text-align:center;background:radial-gradient(ellipse,#0c17264d,#080e19e8);padding:12px;z-index:3}.overlay[hidden]{display:none}.panel{max-width:90%;padding:20px 28px;background:linear-gradient(155deg,#15283be8,#111522e8);border:1px solid #bd9a5d80;border-radius:20px;box-shadow:0 0 60px #0007}.eyebrow{font-size:11px;letter-spacing:5px;color:#d9b66d}.panel h1{font-family:Georgia,serif;font-size:clamp(25px,5vw,57px);font-weight:normal;line-height:1;margin:13px 0;color:#ffe8b0;text-shadow:0 0 30px #f8b94f55}.panel p{font-size:clamp(11px,1.5vw,15px);color:#c3d4de;margin:10px auto;max-width:410px;line-height:1.55}.overlay button{margin:8px 4px;font-weight:bold;background:linear-gradient(#ffe5a0,#c18a37);color:#342317;border-color:#ffe6ad;box-shadow:0 5px 25px #e9b64b30;padding:10px 24px}.touch{display:none;position:absolute;inset:0;pointer-events:none;z-index:2;align-items:flex-end;justify-content:space-between;padding:10px 15px}.touch>div{display:flex;gap:8px;align-items:flex-end}.touch button{pointer-events:auto;touch-action:none;border:1px solid #e6d6a5a0;background:#111b2d8c;color:#fff4d6;border-radius:50%;width:clamp(34px,7vw,65px);height:clamp(34px,7vw,65px);font-size:clamp(15px,3vw,26px);font-weight:bold;box-shadow:inset 0 0 10px #fff1;user-select:none}.touch button.held{background:#bd924caa;transform:scale(.94)}.help{width:min(1100px,100%);text-align:center;font-size:12px;color:#9eb0bd;margin-top:10px}.game:fullscreen{width:100%;height:100%;border:0;border-radius:0;aspect-ratio:auto;display:flex;align-items:center;justify-content:center}.game:fullscreen canvas{width:100%;height:100%;object-fit:contain}.game:fullscreen .touch{padding:18px max(18px,env(safe-area-inset-right))}@media(pointer:coarse){.touch{display:flex}.help{font-size:11px}}@media(max-height:500px) and (orientation:landscape){body{padding:3px}.bar{margin-bottom:3px}.game{width:min(100%,calc((100dvh - 45px)*16/9))}.help{display:none}.panel{padding:8px 15px}.panel h1{margin:5px}.panel p{margin:3px}.overlay button{padding:6px 15px;margin:3px}}@media(max-width:600px) and (orientation:portrait){.panel{padding:9px 13px}.panel h1{margin:7px}.panel p{margin:4px}.overlay button{padding:6px 12px;margin:4px}.eyebrow{letter-spacing:2px}.brand{letter-spacing:1px}}
/* v2: responsive game viewport and analog touch */
.game{background:#d7ac65}
.game .touch{padding:0;align-items:stretch}
.touch .joyzone{position:absolute;left:0;bottom:0;width:46%;height:65%;pointer-events:auto;touch-action:none}
.joybase{position:absolute;left:max(19px,env(safe-area-inset-left));bottom:max(19px,env(safe-area-inset-bottom));width:114px;height:114px;border:2px solid #fff9;border-radius:50%;background:#291e2545;box-shadow:inset 0 0 20px #0004;transform:translate(0,0);pointer-events:none}
.joyknob{position:absolute;left:50%;top:50%;width:48px;height:48px;border-radius:50%;background:#eee9;box-shadow:0 3px 14px #0006;border:2px solid #fff9;transform:translate(-50%,-50%);pointer-events:none}
.touch .actions{position:absolute;right:max(17px,env(safe-area-inset-right));bottom:max(17px,env(safe-area-inset-bottom));gap:13px;align-items:flex-end}
.touch .actions button{width:63px;height:63px;font-size:26px;box-shadow:0 4px 12px #0004,inset 0 0 12px #fff3;background:#30282278;color:#fff4d3}
.touch .actions button[data-key=jump]{width:83px;height:83px;font-size:37px;transform:translateY(-13px)}
.touch .actions button[data-key=dash]{width:48px;height:48px;font-size:22px}
.game.expanded{position:fixed;inset:0;width:100vw!important;height:100vh!important;height:100dvh!important;max-width:none;max-height:none;aspect-ratio:auto;border:0;border-radius:0;z-index:9999;display:block;margin:0}
.game.expanded canvas{width:100%;height:100%;object-fit:fill}
body.game-expanded{overflow:hidden;padding:0}
.ingamebar{display:none;position:absolute;right:max(10px,env(safe-area-inset-right));bottom:max(8px,env(safe-area-inset-bottom));z-index:4;gap:6px;left:auto}
.game.expanded .ingamebar{display:flex}
.ingamebar button{border:1px solid #fff7;border-radius:8px;color:#fff4df;background:#251f23ab;padding:8px 11px;font-size:17px;cursor:pointer}
@media(any-pointer:coarse),(max-width:760px){.touch{display:flex}.ingamebar{bottom:auto;top:max(8px,env(safe-area-inset-top));right:max(8px,env(safe-area-inset-right))}.game:not(.expanded) .joybase{width:76px;height:76px;bottom:8px;left:10px}.game:not(.expanded) .joyknob{width:34px;height:34px}.game:not(.expanded) .touch .actions{bottom:8px;right:9px;gap:6px}.game:not(.expanded) .touch .actions button{width:43px;height:43px;font-size:20px}.game:not(.expanded) .touch .actions button[data-key=jump]{width:54px;height:54px;font-size:27px;transform:none}.game:not(.expanded) .touch .actions button[data-key=dash]{width:36px;height:36px;font-size:16px}}
@media(max-height:350px){.game.expanded .joybase{width:90px;height:90px}.game.expanded .touch .actions button{width:49px;height:49px}.game.expanded .touch .actions button[data-key=jump]{width:65px;height:65px}.game.expanded .touch .actions button[data-key=dash]{width:39px;height:39px}}
/* Suppress iOS callouts/selection and keep game within visual viewport. */
html,body,body *{-webkit-user-select:none!important;user-select:none!important;-webkit-touch-callout:none!important;-webkit-tap-highlight-color:transparent;-webkit-user-drag:none}
html,body{overscroll-behavior:none}
.game,.game canvas,.game .touch,.game .joyzone,.game .actions,.game .actions button,.game .joybase,.game .joyknob{touch-action:none!important;-webkit-touch-callout:none!important}
.game.expanded{width:var(--game-vw,100vw)!important;height:var(--game-vh,100dvh)!important;top:var(--game-top,0px);left:var(--game-left,0px);right:auto;bottom:auto}
.game.expanded .ingamebar{top:max(9px,env(safe-area-inset-top));right:max(9px,env(safe-area-inset-right));bottom:auto}
body.game-expanded,html.game-expanded{overflow:hidden;overscroll-behavior:none}
body.game-expanded{position:fixed;inset:0;width:100%;height:100%;padding:0}
.ios-tip{display:none;position:absolute;z-index:5;top:max(55px,calc(env(safe-area-inset-top) + 48px));right:8px;left:8px;margin:auto;width:min(420px,calc(100% - 16px));background:#182432f2;border:1px solid #d3aa68;border-radius:12px;padding:12px;color:#ffe9ba;font-size:13px;line-height:1.4;box-shadow:0 4px 20px #0006;text-align:center}
.ios-tip.visible{display:block}.ios-tip button{border:0;background:#e6bc76;color:#36291e;border-radius:6px;padding:5px 12px;margin:7px 0 0;font:inherit}
@media (display-mode:standalone){.ios-tip{display:none!important}}
</style></head><body>
<div class="bar"><a href="../cabinet.php">‹ Кабинет</a><span class="brand">PIVLAND · GAME LAB</span><div><button id="sound" aria-label="Звук">♫</button> <button id="pause" aria-label="Пауза">Ⅱ</button> <button id="full" aria-label="Полный экран">⛶</button></div></div>
<div class="game" id="game"><canvas width="960" height="540" id="c" tabindex="0" aria-label="Платформер Большой пивной рейд"></canvas>
<div class="touch"><div id="joyzone" class="joyzone" aria-label="Джойстик движения"><div id="joybase" class="joybase"><div id="joyknob" class="joyknob"></div></div></div><div class="actions"><button data-key="dash" aria-label="Рывок">»</button><button data-key="attack" aria-label="Бросок бутылки">🍾</button><button data-key="jump" aria-label="Прыжок">↑</button></div></div>
<div class="ingamebar"><button id="insideSound" aria-label="Звук">♫</button><button id="insidePause" aria-label="Пауза">Ⅱ</button><button id="insideFull" aria-label="Выйти из полноэкранного режима">↙</button></div>
<div class="ios-tip" id="iosTip" role="status">Чтобы убрать адресную строку на iPhone: в Safari нажмите «Поделиться» → «На экран Домой» → «Открывать как веб-приложение». Запускайте игру с новой иконки.<br><button id="iosTipClose" type="button">Понятно</button></div>
<div class="overlay" id="overlay"><div class="panel"><div class="eyebrow">ПИВЛЯНДИЯ · ГЛАВА I</div><h1 id="headline">Большой пивной рейд</h1><p id="subtitle">По деревне пропали кружки! Помоги усатому Петровичу собрать их, пройти через дворы и добраться до главного трактира.</p><button id="play">Начать приключение</button><p id="hint">A / D — бег · ПРОБЕЛ — двойной прыжок · J — бутылка · K — рывок</p></div></div></div>
<div class="help">A / D или ← → — движение · Space / W — двойной прыжок · J / X — бутылка · K / Shift — рывок · Esc — пауза. На телефоне удобнее горизонтально.</div>
<script>
(function(){
'use strict';
var canvas=document.getElementById('c'), g=canvas.getContext('2d'), stage=document.getElementById('game'), W=960,H=540, world=5840;
var overlay=document.getElementById('overlay'), headline=document.getElementById('headline'), subtitle=document.getElementById('subtitle'), play=document.getElementById('play'), hint=document.getElementById('hint');
var shots=[],joy=0,joyPointer=null, state='menu', keys={}, pressed={}, touches={}, time=0, elapsed=0, camera=0, shake=0, flash=0, particles=[], floating=[], coins=[], foes=[], platforms=[], checkpoints=[], spikes=[], p, boss, score=0, deaths=0, best=0, muted=false, audio, last=0, accumulator=0, banner='', bannerTime=0;
try{best=Number(localStorage.getItem('pv_village_best')||0)}catch(e){}
function clamp(v,a,b){return Math.max(a,Math.min(b,v))}
function mix(a,b,t){return a+(b-a)*t}
function rand(a,b){return a+Math.random()*(b-a)}
function noise(n){var z=Math.sin(n*127.1+311.7)*43758.5453;return z-Math.floor(z)}
function round(x,y,w,h,r){g.beginPath();g.moveTo(x+r,y);g.arcTo(x+w,y,x+w,y+h,r);g.arcTo(x+w,y+h,x,y+h,r);g.arcTo(x,y+h,x,y,r);g.arcTo(x,y,x+w,y,r);g.closePath()}
function fillRound(x,y,w,h,r,c){g.fillStyle=c;round(x,y,w,h,r);g.fill()}
function ellipse(x,y,rx,ry,c){g.beginPath();g.ellipse(x,y,rx,ry,0,0,Math.PI*2);g.fillStyle=c;g.fill()}
function poly(pts,c){g.beginPath();g.moveTo(pts[0],pts[1]);for(var i=2;i<pts.length;i+=2)g.lineTo(pts[i],pts[i+1]);g.closePath();g.fillStyle=c;g.fill()}
function line(x,y,x2,y2,c,w){g.beginPath();g.moveTo(x,y);g.lineTo(x2,y2);g.strokeStyle=c;g.lineWidth=w;g.lineCap='round';g.stroke()}
function glow(x,y,r,c){var q=g.createRadialGradient(x,y,0,x,y,r);q.addColorStop(0,c);q.addColorStop(1,'transparent');g.fillStyle=q;g.fillRect(x-r,y-r,r*2,r*2)}
function text(s,x,y,size,color,align){g.font='600 '+size+'px system-ui,Arial';g.fillStyle=color;g.textAlign=align||'left';g.fillText(s,x,y)}
function sound(type){if(muted)return;try{var AC=window.AudioContext||window.webkitAudioContext;if(!AC)return;audio=audio||new AC();if(audio.state==='suspended')audio.resume();var t=audio.currentTime;var seq={jump:[310,590,.15,'sine'],coin:[880,1397,.17,'sine'],hit:[160,55,.19,'triangle'],dash:[220,90,.18,'sawtooth'],hurt:[190,65,.24,'triangle'],win:[523,1046,.55,'sine'],check:[440,880,.4,'sine']}[type];if(!seq)return;var o=audio.createOscillator(),v=audio.createGain();o.type=seq[3];o.frequency.setValueAtTime(seq[0],t);o.frequency.exponentialRampToValueAtTime(seq[1],t+seq[2]);v.gain.setValueAtTime(.055,t);v.gain.exponentialRampToValueAtTime(.001,t+seq[2]);o.connect(v);v.connect(audio.destination);o.start(t);o.stop(t+seq[2]);}catch(e){}}
function burst(x,y,c,n,s){for(var i=0;i<n;i++){var a=rand(0,6.283),v=rand(35,s||190);particles.push({x:x,y:y,vx:Math.cos(a)*v,vy:Math.sin(a)*v,life:rand(.24,.85),max:.85,c:c,r:rand(1.5,4.5)});}}
function say(s){banner=s;bannerTime=2.7}
function addPlat(x,y,w,h){platforms.push({x:x,y:y,w:w,h:h||28})}
function arcCoins(x,y,n,dx){for(var i=0;i<n;i++)coins.push({x:x+i*dx,y:y-Math.sin(i/(n-1||1)*Math.PI)*36,on:true})}
function enemy(x,y,a,b){foes.push({x:x,y:y,v:48,a:a,b:b,hp:1,hit:0,phase:rand(0,6)})}
function reset(){
 score=0;deaths=0;elapsed=0;camera=0;particles=[];shots=[];floating=[];platforms=[];coins=[];foes=[];checkpoints=[];spikes=[];shake=flash=0;
 [[0,455,755,100],[835,455,610,100],[1530,455,690,100],[2300,455,680,100],[3060,455,730,100],[3880,455,660,100],[4620,455,1220,100],[350,350,145],[560,272,145],[905,350,150],[1160,275,175],[1620,340,145],[1850,260,150],[2090,344,120],[2370,330,170],[2650,250,150],[2880,335,115],[3160,345,145],[3370,265,165],[3590,345,145],[3950,320,150],[4190,250,160],[4400,335,135],[4700,345,145],[5440,345,170]].forEach(function(a){addPlat.apply(null,a)});
 [[180,402,5,45],[370,317,4,35],[580,240,4,32],[737,392,4,50],[920,316,4,36],[1180,242,5,33],[1400,398,4,49],[1630,306,4,38],[1865,225,4,38],[2090,310,4,30],[2240,392,4,40],[2380,297,5,35],[2660,215,4,36],[2880,300,4,30],[2980,392,4,45],[3180,310,4,35],[3380,230,5,35],[3600,312,4,35],[3790,390,4,38],[3965,286,4,35],[4200,215,5,32],[4400,302,4,35],[4540,392,4,40],[4710,310,4,35],[5500,310,4,34]].forEach(function(a){arcCoins.apply(null,a)});
 [[450,455,230,690],[1050,455,870,1370],[1700,455,1580,2100],[2550,455,2340,2870],[3450,455,3100,3720],[4050,455,3920,4480],[4380,335,4405,4510]].forEach(function(a){if(a[0]<a[2])a[0]=a[2]+10;enemy.apply(null,a)});
 spikes=[{x:1285,y:455,w:67},{x:1960,y:455,w:72},{x:2760,y:455,w:65},{x:3650,y:455,w:68},{x:4300,y:455,w:72}];
 checkpoints=[{x:1560,on:false},{x:3090,on:false},{x:4660,on:false}];
 p={x:100,y:440,prev:440,vx:0,vy:0,dir:1,hp:5,ground:false,jumps:0,coyote:0,buffer:0,attack:0,dash:0,dc:0,inv:0,checkpoint:100,run:0};
 boss={x:5220,y:455,hp:7,max:7,hit:0,cool:1,wind:0,phase:0,active:false,dead:false,dir:-1};
 say('ГЛАВА I · ДОРОГА В ТРАКТИР');
}
function hitPlayer(from){if(p.inv>0||p.dash>0||state!=='play')return;p.hp--;p.inv=1.15;p.vx=p.x<from?-270:270;p.vy=-250;shake=12;flash=.18;sound('hurt');burst(p.x,p.y-25,'#ff7783',16,200);if(p.hp<=0)respawn();}
function respawn(){deaths++;shots=[];p.hp=5;p.x=p.checkpoint;p.y=430;p.vx=p.vy=0;p.inv=1.6;p.jumps=0;camera=clamp(p.x-W*.36,0,world-W);shake=10;say('Контрольная точка · попробуй снова');}
function strike(e,isBoss){if(e.hit>0||e.hp<=0)return;e.hp--;e.hit=.65;shake=isBoss?10:5;burst(e.x,e.y-25,isBoss?'#c6a5ff':'#8cfff3',isBoss?28:15,210);sound('hit');if(e.hp<=0){score+=isBoss?50:5;burst(e.x,e.y-25,'#ffe9a1',32,280);if(isBoss){boss.dead=true;say('ТРАКТИРЩИК СДАЛСЯ · ДОБРО ПОЖАЛОВАТЬ!');sound('win');}}}
function finish(){state='win';var points=score;try{if(points>best){best=points;localStorage.setItem('pv_village_best',String(best))}}catch(e){}sound('win');show('Деревня пройдена!','Очки: '+points+' · Время: '+Math.floor(elapsed)+' сек. · Возвращений: '+deaths+' · Рекорд: '+Math.max(best,points),'Сыграть снова','Глава I пройдена. Спасибо за тест!');}
function show(a,b,c,d){headline.textContent=a;subtitle.textContent=b;play.textContent=c;hint.textContent=d||'';overlay.hidden=false;}
function pause(){if(state==='play'){state='pause';clearInput();show('Пауза','Трактир подождёт.','Продолжить','Esc — вернуться в игру');}else if(state==='pause'){state='play';overlay.hidden=true;canvas.focus();}}
function start(){if(state==='pause'){pause();return;}reset();state='play';overlay.hidden=true;clearInput();sound('check');canvas.focus();}
function step(dt){
 time+=dt;if(state!=='play')return;elapsed+=dt;
 shake=Math.max(0,shake-dt*42);flash=Math.max(0,flash-dt);bannerTime=Math.max(0,bannerTime-dt);
 ['attack','dash','dc','inv','buffer','coyote'].forEach(function(k){p[k]=Math.max(0,p[k]-dt)});
 var left=keys.left||touches.left,right=keys.right||touches.right, axis=(right?1:0)-(left?1:0); if(Math.abs(joy)>.12)axis=joy;
 if(p.ground)p.coyote=.105;
 if(pressed.jump)p.buffer=.13;
 if(p.buffer>0&&(p.ground||p.coyote>0||p.jumps<2)){
  if(p.ground||p.coyote>0)p.jumps=1;else p.jumps++;
  p.vy=p.jumps===2?-535:-595;p.ground=false;p.coyote=0;p.buffer=0;sound('jump');burst(p.x,p.y,'#b3e3ed',9,115);
 }
 if(pressed.dash&&p.dc<=0){p.dash=.17;p.dc=.9;p.vy=0;sound('dash');shake=4;}
 if(Math.abs(axis)>.12&&p.dash<=0)p.dir=axis<0?-1:1;
 if((pressed.attack||touches.attack||keys.attack)&&p.attack<=0){p.attack=.32;shots.push({x:p.x+p.dir*26,y:p.y-42,vx:p.dir*510,vy:-165,age:0,rot:0});sound('dash');}
 pressed={};
 if(p.dash>0){p.vx=p.dir*700;p.vy=0;burst(p.x-p.dir*13,p.y-22,'#76e3f5',2,45);}
 else{p.vx=mix(p.vx,axis*285,Math.min(1,dt*(axis?13:19)));p.vy=Math.min(850,p.vy+dt*1550);}
 p.prev=p.y;p.x=clamp(p.x+p.vx*dt,18,world-18);p.y+=p.vy*dt;p.ground=false;
 if(p.vy>=0)for(var i=0;i<platforms.length;i++){var b=platforms[i];if(p.x+13>b.x&&p.x-13<b.x+b.w&&p.prev<=b.y+3&&p.y>=b.y){p.y=b.y;p.vy=0;p.ground=true;p.jumps=0;break;}}
 if(p.ground&&Math.abs(p.vx)>80){p.run+=dt*14;if(Math.random()<dt*15)burst(p.x-p.dir*10,p.y-3,'#accab9',2,55);}
 if(p.y>H+145){respawn();}
 spikes.forEach(function(s){if(p.x+10>s.x&&p.x-10<s.x+s.w&&p.y>s.y-19&&p.y<s.y+10)hitPlayer(s.x+s.w/2)});
 coins.forEach(function(c){if(c.on&&Math.abs(p.x-c.x)<24&&Math.abs(p.y-24-c.y)<34){c.on=false;score++;sound('coin');burst(c.x,c.y,'#ffdf89',9,110);}});
 checkpoints.forEach(function(c){if(!c.on&&Math.abs(p.x-c.x)<46&&p.y>370){c.on=true;p.checkpoint=c.x;p.hp=5;sound('check');burst(c.x,405,'#78ffe1',24,170);say('Контрольная точка · здоровье восстановлено');}});
 foes.forEach(function(e){if(e.hp<=0)return;e.hit=Math.max(0,e.hit-dt);e.x+=e.v*dt;if(e.x<e.a||e.x>e.b){e.x=clamp(e.x,e.a,e.b);e.v*=-1;}
 var dx=e.x-p.x,dy=e.y-p.y;
 if(Math.abs(dx)<27&&Math.abs(dy)<36){if(p.vy>80&&p.prev<e.y-20){strike(e,false);p.vy=-390;}else hitPlayer(e.x);}
 });
 boss.hit=Math.max(0,boss.hit-dt);
 if(p.x>4800&&!boss.active){boss.active=true;say('СЕРДИТЫЙ ТРАКТИРЩИК');}
 if(boss.active&&!boss.dead){boss.dir=p.x<boss.x?-1:1;boss.cool-=dt;
 if(boss.wind>0){boss.wind-=dt;if(boss.wind<=0){burst(boss.x,425,'#d7a1ff',40,300);shake=13;if(Math.abs(p.x-boss.x)<135&&p.y>365)hitPlayer(boss.x);boss.cool=1.6;}}
 else if(boss.cool<=0){boss.wind=.65;}
 else if(Math.abs(p.x-boss.x)>72)boss.x=clamp(boss.x+boss.dir*dt*100,4820,5500);
 var bx=boss.x-p.x,by=boss.y-p.y;
 if(Math.abs(bx)<38&&Math.abs(by)<54)hitPlayer(boss.x);
 }
 for(var n=shots.length-1;n>=0;n--){var sh=shots[n];sh.age+=dt;sh.x+=sh.vx*dt;sh.y+=sh.vy*dt;sh.vy+=dt*520;sh.rot+=dt*sh.vx*.014;var hit=false;
  for(var f=0;f<foes.length;f++){var en=foes[f];if(en.hp>0&&Math.abs(sh.x-en.x)<31&&sh.y<en.y&&sh.y>en.y-60){strike(en,false);hit=true;break;}}
  if(!hit&&boss.active&&!boss.dead&&Math.abs(sh.x-boss.x)<48&&sh.y<boss.y&&sh.y>boss.y-105){strike(boss,true);hit=true;}
  if(!hit&&sh.vy>0)hit=platforms.some(function(b){return sh.x>b.x&&sh.x<b.x+b.w&&sh.y>=b.y&&sh.y-sh.vy*dt<b.y;});
  if(hit||sh.age>2||sh.y>H+30){if(hit)burst(sh.x,sh.y,'#b2d8a5',12,140);shots.splice(n,1);}
 }
 if(boss.dead&&p.x>5680&&p.y>330)finish();
 camera=mix(camera,clamp(p.x-W*.36+Math.max(-55,Math.min(55,p.vx*.12)),0,world-W),Math.min(1,dt*5));
 for(var j=particles.length-1;j>=0;j--){var f=particles[j];f.life-=dt;if(f.life<=0){particles.splice(j,1);continue;}f.x+=f.vx*dt;f.y+=f.vy*dt;f.vy+=dt*180;f.vx*=1-dt*1.6;}
 if(particles.length>500)particles.splice(0,particles.length-500);
}
function sky(){
 var q=g.createLinearGradient(0,0,0,H);q.addColorStop(0,'#427eaa');q.addColorStop(.52,'#a8cfd0');q.addColorStop(.8,'#f8d59b');q.addColorStop(1,'#e1ba76');g.fillStyle=q;g.fillRect(0,0,W,H);
 var mx=W*.79-camera*.012;glow(mx,90,160,'#fff0ad75');ellipse(mx,90,41,41,'#fff1c1');
 for(var c=0;c<8;c++){var x=(c*233+time*5-camera*.12+4000)%(W+280)-130,y=55+noise(c+15)*130;g.save();g.globalAlpha=.62;for(var k=0;k<5;k++)ellipse(x+k*26,y+Math.sin(k*2)*9,38,16+noise(k+c)*10,'#fff6dc');g.restore();}
 for(var k=0;k<3;k++){var rate=.1+k*.1,base=286+k*43;g.beginPath();g.moveTo(0,H);for(var xx=-20;xx<W+25;xx+=12){var v=xx+camera*rate;g.lineTo(xx,base+Math.sin(v*.005+k)*34+Math.sin(v*.013+k)*19);}g.lineTo(W,H);g.closePath();g.fillStyle=['#7b9d92','#789a72','#658b5a'][k];g.fill();}
 var offset=camera*.35;for(var i=Math.floor(offset/150)-1;i<Math.floor((offset+W)/150)+2;i++){var tx=i*150-offset,ht=45+noise(i+43)*55;line(tx,385,tx,385-ht,'#75664b',5);ellipse(tx,385-ht,29,25,'#4e8056');ellipse(tx-13,395-ht,23,20,'#68905e');ellipse(tx+12,389-ht,24,21,'#83a269');}
}
function house(x,y,w,h,bar){
 var wall=bar?'#e8c48b':['#e6c19a','#c9ab7f','#d9cdb1'][Math.abs(Math.floor(x/100))%3];
 ellipse(x+w*.5,y+4,w*.61,10,'#533f3229');
 fillRound(x,y-h,w,h,4,'#5d4031');fillRound(x+4,y-h+4,w-8,h-4,2,wall);
 var roof=bar?'#784a38':'#895747';poly([x-15,y-h+9,x+w*.5,y-h-57,x+w+15,y-h+9],roof);
 poly([x-15,y-h+9,x+w*.5,y-h-57,x+w*.5,y-h-47,x-7,y-h+13],'#b57853');
 for(var k=0;k<5;k++){var yy=y-h-42+k*11,ww=w*(k+1)/6;line(x+w*.5-ww/2,yy,x+w*.5+ww/2,yy,'#573e34',1.5);}
 fillRound(x+w*.74,y-h-44,18,38,2,'#765344');fillRound(x+w*.72,y-h-48,23,6,2,'#a07e63');
 for(var n=0;n<3;n++){var xx=x+w*.74+Math.sin(time*.6+n)*9,yy=y-h-55-n*13-(time*7%13);g.save();g.globalAlpha=.25-n*.05;ellipse(xx,yy,7+n*3,5+n*2,'#fff0df');g.restore();}
 for(var a=0;a<2;a++){var wx=x+16+a*(w-58),wy=y-h+26;fillRound(wx-3,wy-3,32,39,4,'#754e34');fillRound(wx,wy,26,33,3,'#f8db88');line(wx+13,wy,wx+13,wy+33,'#855a38',3);line(wx,wy+15,wx+26,wy+15,'#855a38',3);line(wx+3,wy+3,wx+10,wy+10,'#fff4bf',2);}
 fillRound(x+w*.5-18,y-53,36,53,6,'#684632');fillRound(x+w*.5-13,y-48,26,48,4,'#a47b4d');ellipse(x+w*.5+8,y-22,2.7,2.7,'#f3d37e');
 if(bar){fillRound(x+w*.5-61,y-h+8,122,23,5,'#533728');text('🍺  '+['ТРАКТИР','ПИВЛЯНДИЯ','У ПЕТРОВИЧА'][Math.floor(x/300)%3<0?0:Math.floor(x/300)%3],x+w*.5,y-h+24,12,'#ffe5a0','center');for(var j=0;j<3;j++)barrel(x+w-14+j*14,y-3,0.65);}
}
function barrel(x,y,z){g.save();g.translate(x,y);g.scale(z,z);fillRound(-17,-34,34,34,9,'#89512f');fillRound(-12,-34,24,34,7,'#ac7545');ellipse(0,-34,16,5,'#d7ad71');for(var k=-10;k<15;k+=7)line(k,-29,k, -4,'#76472d',1.3);for(var yy=-26;yy<=-5;yy+=20)line(-16,yy,16,yy,'#52514b',5);g.restore();}
function cow(x,y,dir){g.save();g.translate(x,y);g.scale(dir,1);ellipse(0,1,39,6,'#3c3b292d');for(var i=0;i<4;i++){var lx=-26+i*15;line(lx,-21,lx+Math.sin(time*3+i)*2,-1,'#f3e6cf',8);line(lx-3,0,lx+3,0,'#493b34',5);}ellipse(-1,-33,34,21,'#f6ead7');ellipse(-15,-37,13,16,'#654437');ellipse(17,-26,11,11,'#654437');line(-33,-39,-44,-46+Math.sin(time*4)*6,'#5b4638',3);ellipse(32,-37,17,17,'#e6d5bd');ellipse(40,-29,12,8,'#d8a49a');ellipse(38,-41,2.2,2.2,'#342b26');ellipse(48,-29,2,1.5,'#784a43');poly([22,-49,18,-61,30,-53],'#9c805e');poly([38,-51,45,-61,45,-48],'#9c805e');ellipse(19,-45,8,4,'#885c4b');g.restore();}
function goose(x,y,dir,z,angry){g.save();g.translate(x,y);g.scale(dir*z,z);ellipse(0,1,20,4,'#4c402e40');for(var i=0;i<2;i++){var lx=-5+i*11,st=Math.sin(time*10+i*3)*3;line(lx,-10,lx+st,-1,'#cf8033',3);line(lx+st,-1,lx+st+6,-1,'#eb9b43',3);}ellipse(-5,-16,18,12,'#fff5dc');ellipse(-7,-16,10,7,'#e3cfaf');line(8,-18,14,-37,'#fff5dc',11);ellipse(15,-40,9,8,'#fff5dc');poly([21,-42,33,-38,21,-35],'#ef9a37');ellipse(18,-42,1.8,1.8,'#2d2924');if(angry)line(15,-46,21,-43,'#784a2b',2);g.restore();}
function fence(x,y){for(var j=0;j<4;j++){var xx=x+j*24;fillRound(xx,y-43,6,43,2,'#8e6241');poly([xx,y-43,xx+3,y-49,xx+6,y-43],'#b98d60');}line(x,y-32,x+75,y-32,'#b98b59',6);line(x,y-15,x+75,y-15,'#a97a4e',6);}
function scenery(){
 for(var i=Math.floor(camera/260)-1;i<Math.floor((camera+W)/260)+2;i++){var x=i*260+25;if(x<0)continue;var y=450;
  if(i%4!==2){house(x+20,y,156+(i%3)*15,108+(i%3)*17,i%3===0);}
  else{fence(x+10,y);fence(x+85,y);cow(x+68+Math.sin(time*.6+i)*17,y-5,i%2?1:-1);cow(x+165+Math.sin(time*.5+i)*12,y-8,-1);}
  if(i%2===0)barrel(x+201,y,.8);if(i%3===1)goose(x+205+Math.sin(time+i)*13,y-5,1,.75,false);
 }
}

function platform(b){
 var x=b.x,y=b.y,w=b.w;if(x+w<camera-50||x>camera+W+50)return;
 if(b.h>40){var q=g.createLinearGradient(0,y,0,y+b.h);q.addColorStop(0,'#a47b51');q.addColorStop(1,'#604536');g.fillStyle=q;g.fillRect(x,y,w,b.h);fillRound(x,y,w,8,3,'#638744');g.fillStyle='#c1b07e';g.fillRect(x,y+8,w,4);for(var i=0;i<w/19;i++){var ax=x+i*19+noise(i+x)*10;ellipse(ax,y+18+noise(i+20)*36,3+noise(i+44)*6,2,'#d1a87850');line(ax,y,ax+2,y-4-noise(i+x+7)*5,'#88a655',1.4);}}
 else{fillRound(x,y,w,b.h,4,'#805332');fillRound(x+2,y+2,w-4,5,2,'#d6a86a');for(var j=0;j<w/28;j++){line(x+j*28,y+7,x+j*28,y+b.h-3,'#593e2d',2);line(x+j*28+5,y+12,x+j*28+19,y+12,'#d2a66c55',1);}line(x+6,y+b.h,x+19,y+b.h+19,'#75533c',5);line(x+w-6,y+b.h,x+w-19,y+b.h+19,'#75533c',5);}
}
function mug(x,y,z){g.save();g.translate(x,y);g.scale(z,z);g.strokeStyle='#fff0c1';g.lineWidth=3;g.beginPath();g.arc(9,0,6,-Math.PI/2,Math.PI/2);g.stroke();fillRound(-9,-12,18,24,3,'#ffe5a5');fillRound(-6,-8,12,17,2,'#e5a528');fillRound(-4,-7,3,14,1,'#fff1a1');for(var i=0;i<4;i++)ellipse(-7+i*5,-11+Math.sin(i)*2,4.4,4.6,'#fff9e8');ellipse(5,-6,2,4,'#fff9e8');g.restore();}

function crystal(c){if(!c.on||c.x<camera-40||c.x>camera+W+40)return;var y=c.y+Math.sin(time*3+c.x*.03)*5;glow(c.x,y,24,'#ffe79d74');mug(c.x,y,.9+.07*Math.sin(time*3+c.x));}

function lantern(x,y,active){line(x,y,x,y-65,'#53666a',5);line(x,y-65,x+14,y-75,'#859b92',3);glow(x+14,y-63,active?63:36,active?'#80ffdd72':'#f6c66a52');fillRound(x+5,y-76,19,24,4,'#24343d');fillRound(x+8,y-72,13,16,3,active?'#8cffdd':'#ffd492');line(x+14,y-72,x+14,y-56,'#775f42',2);if(active)text('◆',x+14,y-90,13,'#9bffe3','center');}
function bottle(x,y,rot,z){g.save();g.translate(x,y);g.rotate(rot);g.scale(z,z);fillRound(-5,-13,10,21,3,'#497d48');fillRound(-2.7,-23,5.4,12,1,'#4f8650');fillRound(-4,-24,8,3,1,'#b9d099');fillRound(-4,-7,8,9,1,'#dcbf84');line(-3,-11,-3,3,'#b7d59b',1.5);g.restore();}
function player(){
 if(p.inv>0&&Math.floor(time*15)%2===0&&p.dash<=0)return;
 var stride=p.ground?Math.sin(p.run)*Math.min(13,Math.abs(p.vx)/18):8,bob=p.ground?Math.sin(p.run*2)*Math.min(3,Math.abs(p.vx)/95):0;
 ellipse(p.x,p.y+2,24,5,'#4b382d45');g.save();g.translate(p.x,p.y+bob);g.scale(p.dir,1);
 line(-8,-19,-10+stride,-5,'#354d62',13);line(9,-19,8-stride,-5,'#49647b',13);
 fillRound(-16+stride,-8,17,8,3,'#513a30');fillRound(2-stride,-8,20,8,3,'#654634');
 // big belly, plaid shirt, suspenders
 ellipse(-2,-30,21,25,'#8f3d33');ellipse(9,-27,20,21,'#e8ba84');ellipse(0,-34,21,20,'#b75b42');
 for(var i=-14;i<=14;i+=9)line(i,-45,i+3,-22,'#f2a27065',2);for(var y=-42;y<-21;y+=8)line(-17,y,16,y,'#773c345e',3);
 line(-10,-49,-7,-13,'#5c4531',5);line(9,-49,15,-18,'#5c4531',5);
 fillRound(-15,-19,34,7,3,'#39444f');fillRound(5,-19,9,7,2,'#d3a75c');
 line(-15,-42,-23-stride*.3,-26,'#ae533c',12);line(-23-stride*.3,-26,-20,-20,'#edbb88',9);
 var arm=p.attack>0?Math.sin(p.attack/.32*Math.PI)*24:0;line(15,-43,23+arm,-32-arm*.35,'#c56b4a',12);ellipse(24+arm,-31-arm*.35,6,6,'#edbd8a');
 if(p.attack<=0)bottle(27,-36,-.42,.82);
 ellipse(-1,-56,16,17,'#e9b982');ellipse(12,-54,8,5.5,'#f1c291');ellipse(-14,-54,4,5,'#d99767');
 // receding hair, eyebrows and moustache
 g.fillStyle='#80543c';g.beginPath();g.arc(-2,-58,17,Math.PI,Math.PI*1.63);g.lineTo(-7,-58);g.closePath();g.fill();
 ellipse(-9,-65,8,7,'#8c5a40');ellipse(9,-62,2,3,'#3a302a');line(5,-67,12,-67,'#67422e',2.4);
 ellipse(7,-48,8,3.8,'#794c33');ellipse(14,-48,6,3.3,'#794c33');line(9,-43,15,-44,'#985d46',1.6);
 ellipse(0,-72,9,2.4,'#eec18f');g.restore();
}

function monster(e,big){if(e.hp<=0)return;if(e.x<camera-140||e.x>camera+W+140)return;
 if(!big){ // comic rolling barrels: animals remain background scenery
  g.save();g.translate(e.x,e.y-23);g.rotate(time*e.v*.024);ellipse(0,0,23,23,'#71472d');ellipse(0,0,18,18,'#bd8a53');for(var i=-12;i<=12;i+=8)line(i,-14,i,14,'#79502f',2);ellipse(0,0,7,7,'#72503a');g.strokeStyle='#c8ad83';g.lineWidth=3;g.beginPath();g.arc(0,0,20,0,Math.PI*2);g.stroke();g.restore();return;}
 var d=e.dir,bob=Math.sin(time*4)*2;ellipse(e.x,e.y+2,39,8,'#47342d48');g.save();g.translate(e.x,e.y+bob);g.scale(d,1);
 line(-13,-35,-16,-4,'#4b4240',19);line(12,-35,16,-4,'#5c4a3c',19);fillRound(-28,-10,28,10,4,'#3d2c25');fillRound(4,-10,28,10,4,'#3d2c25');
 ellipse(0,-53,35,39,'#754d38');ellipse(6,-53,30,34,'#f1d4ae');fillRound(-14,-76,28,52,4,'#ded1b2');line(-13,-77,-10,-31,'#8e593b',5);line(15,-77,14,-31,'#8e593b',5);
 line(-27,-65,-43,-43,'#f2bc8b',15);line(27,-65,40,-43,'#e0a775',15);ellipse(42,-42,9,9,'#edb681');
 ellipse(0,-92,23,21,'#e6b07f');ellipse(-9,-108,16,8,'#81563d');ellipse(19,-91,8,6,'#f1c38f');line(4,-101,16,-97,'#5c3c2b',4);ellipse(12,-95,2.6,2.6,'#382b25');ellipse(5,-84,11,5,'#75472f');ellipse(15,-84,8,4,'#75472f');g.restore();
 if(e.wind>0){g.save();g.globalAlpha=.38+Math.sin(time*22)*.16;ellipse(e.x,e.y-3,130,13,'#e96e4b');g.restore();}
}

function gate(){var x=5730,y=455;house(x-112,y,220,161,true);glow(x,y-34,80,boss.dead?'#fce19b99':'#e0b26522');fillRound(x-23,y-64,46,64,5,boss.dead?'#f5cc7e':'#654631');if(boss.dead){text('ОТКРЫТО',x,y-75,14,'#fff1b6','center');}else{text('ЗАКРЫТО',x,y-75,14,'#fff1b6','center');}}

function hud(){
 var narrow=W<620, top=13, hudW=narrow?174:218;
 fillRound(12,top,hudW,61,12,'#3a3028d9');for(var i=0;i<5;i++){var x=27+i*22,y=35;g.save();g.translate(x,y);g.beginPath();g.moveTo(0,6);g.bezierCurveTo(-15,-4,-6,-15,0,-8);g.bezierCurveTo(6,-15,15,-4,0,6);g.fillStyle=i<p.hp?'#f58979':'#66534c';g.fill();g.restore();}
 mug(narrow?139:148,35,.65);text(''+score,narrow?158:169,41,narrow?14:18,'#ffecbc');
 text('РЫВОК',24,64,10,'#f2dfbe');fillRound(72,55,hudW-80,7,3,'#78654c');if(p.dc<.9)fillRound(72,55,(hudW-80)*(1-p.dc/.9),7,3,'#f6c875');
 var progressY=narrow?85:15, bw=Math.min(210,W-24);fillRound(W/2-bw/2,progressY,bw,28,9,'#3a3028c9');text('ДОРОГА В ТРАКТИР',W/2,progressY+18,11,'#fff1cc','center');fillRound(W/2-bw*.43,progressY+33,bw*.86,4,2,'#624f3c66');if(p.x>0)fillRound(W/2-bw*.43,progressY+33,bw*.86*p.x/world,4,2,'#e9b449');
 if(!narrow&&!stage.classList.contains('expanded'))text(Math.floor(elapsed/60)+':'+('0'+Math.floor(elapsed%60)).slice(-2),W-24,36,18,'#46382d','right');
 if(boss.active&&!boss.dead){var bb=Math.min(350,W-24), by=narrow?133:79;fillRound(W/2-bb/2,by,bb,43,11,'#4b3027e0');text('СЕРДИТЫЙ ТРАКТИРЩИК',W/2,by+17,11,'#ffdfb5','center');fillRound(W/2-bb/2+14,by+25,bb-28,7,3,'#785346');if(boss.hp>0)fillRound(W/2-bb/2+14,by+25,(bb-28)*boss.hp/boss.max,7,3,'#ef8b60');}
 if(bannerTime>0){var bWidth=Math.min(W-24,560), yy=narrow?191:141;g.save();g.globalAlpha=Math.min(1,bannerTime*2);fillRound(W/2-bWidth/2,yy,bWidth,35,9,'#49392cc9');g.font='600 13px system-ui,Arial';g.fillStyle='#fff0bf';g.textAlign='center';g.fillText(banner,W/2,yy+22,bWidth-12);g.restore();}
}
function render(){
 sky();g.save();g.translate(-camera+(shake?rand(-shake,shake):0),shake?rand(-shake*.45,shake*.45):0);
 scenery();platforms.forEach(platform);
 // low fences and hay bales as hazards
 spikes.forEach(function(s){for(var j=0;j<s.w/17;j++){var x=s.x+j*17;fillRound(x,s.y-19,13,19,3,'#a77a4b');line(x+3,s.y-16,x+9,s.y-16,'#dec18a',2);}line(s.x,s.y-9,s.x+s.w,s.y-9,'#69472f',3);});
 checkpoints.forEach(function(c){lantern(c.x,455,c.on);});coins.forEach(crystal);gate();foes.forEach(function(e){monster(e,false);});monster(boss,true);player();
 shots.forEach(function(sh){bottle(sh.x,sh.y,sh.rot,1);});
 for(var j=0;j<particles.length;j++){var f=particles[j];g.globalAlpha=clamp(f.life/f.max,0,1);ellipse(f.x,f.y,f.r,f.r,f.c);}g.globalAlpha=1;
 for(var j=0;j<18;j++){var wx=Math.floor(camera/1000)*1000+noise(j+144)*1200,wy=180+noise(j+345)*240+Math.sin(time*.6+j)*14;ellipse(wx,wy,1.6,1.2,'#fff2c58f');}
 g.restore();if(flash>0){g.fillStyle='rgba(255,60,90,'+flash*.8+')';g.fillRect(0,0,W,H);}hud();
}

var mapping={ArrowLeft:'left',KeyA:'left',ArrowRight:'right',KeyD:'right',ArrowUp:'jump',KeyW:'jump',Space:'jump',KeyJ:'attack',KeyX:'attack',KeyK:'dash',ShiftLeft:'dash',ShiftRight:'dash'};
window.addEventListener('keydown',function(e){if(e.code==='Escape'){e.preventDefault();pause();return;}var k=mapping[e.code];if(!k||state!=='play')return;e.preventDefault();if(!keys[k]&&!e.repeat)pressed[k]=true;keys[k]=true;});
window.addEventListener('keyup',function(e){var k=mapping[e.code];if(k)keys[k]=false;});
var actionButtons=Array.from(document.querySelectorAll('[data-key]')), fingerActions=new Map(), mouseActions=new Map(), joyTouchId=null;
function prevent(e){if(e.cancelable)e.preventDefault();}
function eraseSelection(){try{var selection=window.getSelection();if(selection&&selection.rangeCount)selection.removeAllRanges();}catch(e){}}
['contextmenu','selectstart','dragstart','copy'].forEach(function(ev){document.addEventListener(ev,function(e){prevent(e);eraseSelection();},true);});
['gesturestart','gesturechange','gestureend'].forEach(function(ev){stage.addEventListener(ev,prevent,{passive:false});});
function releaseActions(){fingerActions.clear();mouseActions.clear();touches={};actionButtons.forEach(function(b){b.classList.remove('held');});}
function syncAction(b){var on=false;fingerActions.forEach(function(v){if(v===b)on=true;});mouseActions.forEach(function(v){if(v===b)on=true;});touches[b.dataset.key]=on;b.classList.toggle('held',on);}
function holdAction(b,id,map){if(map.has(id))return;map.set(id,b);if(!touches[b.dataset.key])pressed[b.dataset.key]=true;syncAction(b);}
function releaseAction(id,map){var b=map.get(id);if(b){map.delete(id);syncAction(b);}}
function clearInput(){keys={};pressed={};releaseActions();clearJoy();eraseSelection();}
window.addEventListener('blur',function(){clearInput();if(state==='play')pause();});
document.addEventListener('visibilitychange',function(){if(document.hidden){clearInput();if(state==='play')pause();}});

play.addEventListener('click',function(){var first=state==='menu';start();if(first&&window.matchMedia&&window.matchMedia('(any-pointer:coarse)').matches&&!stage.classList.contains('expanded'))toggleFull();});document.getElementById('pause').addEventListener('click',pause);
document.getElementById('sound').addEventListener('click',function(){muted=!muted;this.textContent=muted?'♪×':'♫';if(!muted)sound('check')});
var zone=document.getElementById('joyzone'),base=document.getElementById('joybase'),knob=document.getElementById('joyknob'),joyX=0,joyY=0;
function clearJoy(){joy=0;joyPointer=null;joyTouchId=null;base.style.left='';base.style.bottom='';base.style.top='';knob.style.transform='translate(-50%,-50%)';}
function joyMove(x,y){var dx=x-joyX,dy=y-joyY,r=Math.max(1,base.offsetWidth*.32),mag=Math.sqrt(dx*dx+dy*dy),ratio=mag>r?r/mag:1;joy=clamp(dx/r,-1,1);knob.style.transform='translate(calc(-50% + '+dx*ratio+'px),calc(-50% + '+dy*ratio+'px))';}
function joyBegin(x,y){var r=zone.getBoundingClientRect(),bw=base.offsetWidth,bh=base.offsetHeight;joyX=x;joyY=y;var bx=clamp(x,r.left+bw/2,Math.max(r.left+bw/2,r.right-bw/2)),by=clamp(y,r.top+bh/2,Math.max(r.top+bh/2,r.bottom-bh/2));base.style.left=(bx-r.left-bw/2)+'px';base.style.top=(by-r.top-bh/2)+'px';base.style.bottom='auto';joyMove(x,y);}
function controlTarget(t){return t&&t.closest?t.closest('[data-key],#joyzone'):null;}
/* Use native Touch Events for touch, with non-passive listeners and finger IDs.
   Pointer Events are reserved for mouse/pen, preventing double dispatch. */
document.addEventListener('touchstart',function(e){var handled=false;for(var i=0;i<e.changedTouches.length;i++){var t=e.changedTouches[i],target=controlTarget(t.target);if(!target)continue;handled=true;if(state!=='play')continue;if(target===zone){if(joyTouchId===null&&joyPointer===null){joyTouchId=t.identifier;joyBegin(t.clientX,t.clientY);}}else holdAction(target,t.identifier,fingerActions);}if(handled){prevent(e);eraseSelection();}},{capture:true,passive:false});
document.addEventListener('touchmove',function(e){var handled=false;for(var i=0;i<e.changedTouches.length;i++){var t=e.changedTouches[i];if(t.identifier===joyTouchId){joyMove(t.clientX,t.clientY);handled=true;}if(fingerActions.has(t.identifier)||controlTarget(t.target))handled=true;}if(handled){prevent(e);eraseSelection();}},{capture:true,passive:false});
function touchFinish(e){var handled=false;for(var i=0;i<e.changedTouches.length;i++){var t=e.changedTouches[i];if(t.identifier===joyTouchId){clearJoy();handled=true;}if(fingerActions.has(t.identifier)){releaseAction(t.identifier,fingerActions);handled=true;}if(controlTarget(t.target))handled=true;}if(handled){prevent(e);eraseSelection();}}
document.addEventListener('touchend',touchFinish,{capture:true,passive:false});document.addEventListener('touchcancel',touchFinish,{capture:true,passive:false});
stage.addEventListener('touchmove',function(e){if(state==='play')prevent(e);},{passive:false});
stage.addEventListener('touchstart',function(e){if(state==='play'&&!e.target.closest('button'))prevent(e);},{passive:false});
function capturePointer(el,id){try{if(el.setPointerCapture)el.setPointerCapture(id);}catch(e){}}
zone.addEventListener('pointerdown',function(e){if(e.pointerType==='touch'||state!=='play'||joyPointer!==null||joyTouchId!==null)return;prevent(e);joyPointer=e.pointerId;capturePointer(zone,e.pointerId);joyBegin(e.clientX,e.clientY);});
actionButtons.forEach(function(b){b.addEventListener('pointerdown',function(e){if(e.pointerType==='touch'||state!=='play')return;prevent(e);holdAction(b,e.pointerId,mouseActions);capturePointer(b,e.pointerId);});});
document.addEventListener('pointermove',function(e){if(e.pointerType!=='touch'&&joyPointer!==null&&e.pointerId===joyPointer){prevent(e);joyMove(e.clientX,e.clientY);}},{passive:false});
['pointerup','pointercancel','lostpointercapture'].forEach(function(ev){document.addEventListener(ev,function(e){if(e.pointerType==='touch')return;if(joyPointer!==null&&e.pointerId===joyPointer)clearJoy();releaseAction(e.pointerId,mouseActions);},true);});
var standalone=!!(navigator.standalone||(window.matchMedia&&window.matchMedia('(display-mode: standalone)').matches)),ios=/iPhone|iPod/.test(navigator.userAgent),iosHintShown=false;
var iosTip=document.getElementById('iosTip');document.getElementById('iosTipClose').addEventListener('click',function(){iosTip.classList.remove('visible');});
function showIosTip(){if(ios&&!standalone&&!actualFull()&&!iosHintShown){iosHintShown=true;iosTip.classList.add('visible');}}
function resizeGame(){if(stage.classList.contains('expanded')){var v=window.visualViewport;stage.style.setProperty('--game-vw',(v?v.width:window.innerWidth)+'px');stage.style.setProperty('--game-vh',(v?v.height:window.innerHeight)+'px');stage.style.setProperty('--game-top',(v?v.offsetTop:0)+'px');stage.style.setProperty('--game-left',(v?v.offsetLeft:0)+'px');}var rect=stage.getBoundingClientRect();if(!rect.width||!rect.height)return;H=540;W=Math.max(220,Math.min(2300,Math.round(H*rect.width/rect.height)));if(canvas.width!==W||canvas.height!==H){canvas.width=W;canvas.height=H;}camera=clamp(camera,0,Math.max(0,world-W));}

function actualFull(){return document.fullscreenElement||document.webkitFullscreenElement||null;}
function expanded(on){stage.classList.toggle('expanded',on);document.body.classList.toggle('game-expanded',on);document.documentElement.classList.toggle('game-expanded',on);document.getElementById('full').textContent=on?'↙':'⛶';if(!on)iosTip.classList.remove('visible');clearInput();resizeGame();}
function closeFull(){expanded(false);try{var exit=document.exitFullscreen||document.webkitExitFullscreen;if(actualFull()&&exit){var out=exit.call(document);if(out&&out.catch)out.catch(function(){});}}catch(e){}}
function toggleFull(){if(stage.classList.contains('expanded')||actualFull()){closeFull();return;}expanded(true);try{var enter=stage.requestFullscreen||stage.webkitRequestFullscreen;if(enter){var out=enter.call(stage);if(out&&out.catch)out.catch(function(){resizeGame();showIosTip();});}else showIosTip();}catch(e){resizeGame();showIosTip();}if(ios&&!actualFull())showIosTip();}
var wasNative=false;function fullChange(){var native=!!actualFull();if(native){expanded(true);iosTip.classList.remove('visible');}else if(wasNative)expanded(false);wasNative=native;resizeGame();}
document.addEventListener('fullscreenchange',fullChange);document.addEventListener('webkitfullscreenchange',fullChange);window.addEventListener('resize',resizeGame);if(window.visualViewport){window.visualViewport.addEventListener('resize',resizeGame);window.visualViewport.addEventListener('scroll',resizeGame);}
document.getElementById('full').addEventListener('click',toggleFull);document.getElementById('insideFull').addEventListener('click',closeFull);
document.getElementById('insidePause').addEventListener('click',pause);document.getElementById('insideSound').addEventListener('click',function(){document.getElementById('sound').click();this.textContent=muted?'♪×':'♫';});
if(standalone)expanded(true);else resizeGame();

reset();function loop(ts){var dt=last?Math.min(.05,(ts-last)/1000):0;last=ts;accumulator+=dt;while(accumulator>=1/120){step(1/120);accumulator-=1/120;}render();requestAnimationFrame(loop);}requestAnimationFrame(loop);
})();
</script></body></html>