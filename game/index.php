<?php
if (session_status() === PHP_SESSION_NONE) session_start();
header('Cache-Control: private, no-store, max-age=0');
$u = $_SESSION['user'] ?? [];
if (!(int)($u['id'] ?? 0) || (($u['role'] ?? '') !== 'admin' && (int)($u['id'] ?? 0) !== 3)) {
    http_response_code(403);
    exit('Тестовая игра пока недоступна. <a href="../index.php">На главную</a>');
}
session_write_close();
?>
<!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>Пивляндия — Осколки луны</title>
<style>
*{box-sizing:border-box}html,body{margin:0;min-height:100%;background:#080f1c;color:#f8ecd0;font:15px system-ui,Arial,sans-serif;overscroll-behavior:none}body{display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:100vh;min-height:100dvh;padding:12px;background:radial-gradient(ellipse at 50% 30%,#24394a,#080f1c 75%)}a{color:#e8c37d;text-decoration:none}.bar{width:min(1100px,100%);display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:9px}.brand{font-size:12px;letter-spacing:3px;color:#e8c37d}.bar button,.overlay button{font:inherit;color:#ffe9b0;background:linear-gradient(180deg,#45402f,#221e25);border:1px solid #a68b52;border-radius:10px;padding:8px 13px;cursor:pointer}.bar button:active,.overlay button:active{transform:scale(.97)}.game{width:min(1100px,100%);aspect-ratio:16/9;position:relative;overflow:hidden;border:1px solid #8e744e;border-radius:15px;box-shadow:0 25px 90px #000b,0 0 42px #bd974321;background:#101b2c;touch-action:none;user-select:none}.game canvas{display:block;width:100%;height:100%;outline:0}.overlay{position:absolute;inset:0;display:grid;place-items:center;text-align:center;background:radial-gradient(ellipse,#0c17264d,#080e19e8);padding:12px;z-index:3}.overlay[hidden]{display:none}.panel{max-width:90%;padding:20px 28px;background:linear-gradient(155deg,#15283be8,#111522e8);border:1px solid #bd9a5d80;border-radius:20px;box-shadow:0 0 60px #0007}.eyebrow{font-size:11px;letter-spacing:5px;color:#d9b66d}.panel h1{font-family:Georgia,serif;font-size:clamp(25px,5vw,57px);font-weight:normal;line-height:1;margin:13px 0;color:#ffe8b0;text-shadow:0 0 30px #f8b94f55}.panel p{font-size:clamp(11px,1.5vw,15px);color:#c3d4de;margin:10px auto;max-width:410px;line-height:1.55}.overlay button{margin:8px 4px;font-weight:bold;background:linear-gradient(#ffe5a0,#c18a37);color:#342317;border-color:#ffe6ad;box-shadow:0 5px 25px #e9b64b30;padding:10px 24px}.touch{display:none;position:absolute;inset:0;pointer-events:none;z-index:2;align-items:flex-end;justify-content:space-between;padding:10px 15px}.touch>div{display:flex;gap:8px;align-items:flex-end}.touch button{pointer-events:auto;touch-action:none;border:1px solid #e6d6a5a0;background:#111b2d8c;color:#fff4d6;border-radius:50%;width:clamp(34px,7vw,65px);height:clamp(34px,7vw,65px);font-size:clamp(15px,3vw,26px);font-weight:bold;box-shadow:inset 0 0 10px #fff1;user-select:none}.touch button.held{background:#bd924caa;transform:scale(.94)}.help{width:min(1100px,100%);text-align:center;font-size:12px;color:#9eb0bd;margin-top:10px}.game:fullscreen{width:100%;height:100%;border:0;border-radius:0;aspect-ratio:auto;display:flex;align-items:center;justify-content:center}.game:fullscreen canvas{width:100%;height:100%;object-fit:contain}.game:fullscreen .touch{padding:18px max(18px,env(safe-area-inset-right))}@media(pointer:coarse){.touch{display:flex}.help{font-size:11px}}@media(max-height:500px) and (orientation:landscape){body{padding:3px}.bar{margin-bottom:3px}.game{width:min(100%,calc((100dvh - 45px)*16/9))}.help{display:none}.panel{padding:8px 15px}.panel h1{margin:5px}.panel p{margin:3px}.overlay button{padding:6px 15px;margin:3px}}@media(max-width:600px) and (orientation:portrait){.panel{padding:9px 13px}.panel h1{margin:7px}.panel p{margin:4px}.overlay button{padding:6px 12px;margin:4px}.eyebrow{letter-spacing:2px}.brand{letter-spacing:1px}}
</style></head><body>
<div class="bar"><a href="../cabinet.php">‹ Кабинет</a><span class="brand">PIVLAND · GAME LAB</span><div><button id="sound" aria-label="Звук">♫</button> <button id="pause" aria-label="Пауза">Ⅱ</button> <button id="full" aria-label="Полный экран">⛶</button></div></div>
<div class="game" id="game"><canvas width="960" height="540" id="c" tabindex="0" aria-label="Платформер Осколки луны"></canvas>
<div class="touch"><div><button data-key="left" aria-label="Влево">◀</button><button data-key="right" aria-label="Вправо">▶</button></div><div><button data-key="dash" aria-label="Рывок">»</button><button data-key="attack" aria-label="Меч">⚔</button><button data-key="jump" aria-label="Прыжок">↑</button></div></div>
<div class="overlay" id="overlay"><div class="panel"><div class="eyebrow">ПИВЛЯНДИЯ · ГЛАВА I</div><h1 id="headline">Осколки луны</h1><p id="subtitle">Ночной лес поглотила тьма. Собери лунные осколки, проберись через руины и сокруши Стража у врат.</p><button id="play">Начать приключение</button><p id="hint">A / D — бег · ПРОБЕЛ — двойной прыжок · J — меч · K — рывок</p></div></div></div>
<div class="help">A / D или ← → — движение · Space / W — двойной прыжок · J / X — удар · K / Shift — рывок · Esc — пауза. На телефоне удобнее горизонтально.</div>
<script>
(function(){
'use strict';
var canvas=document.getElementById('c'), g=canvas.getContext('2d'), stage=document.getElementById('game'), W=960,H=540, world=5840;
var overlay=document.getElementById('overlay'), headline=document.getElementById('headline'), subtitle=document.getElementById('subtitle'), play=document.getElementById('play'), hint=document.getElementById('hint');
var state='menu', keys={}, pressed={}, touches={}, time=0, elapsed=0, camera=0, shake=0, flash=0, particles=[], floating=[], coins=[], foes=[], platforms=[], checkpoints=[], spikes=[], p, boss, score=0, deaths=0, best=0, muted=false, audio, last=0, accumulator=0, banner='', bannerTime=0;
try{best=Number(localStorage.getItem('pv_moon_best')||0)}catch(e){}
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
 score=0;deaths=0;elapsed=0;camera=0;particles=[];floating=[];platforms=[];coins=[];foes=[];checkpoints=[];spikes=[];shake=flash=0;
 [[0,455,755,100],[835,455,610,100],[1530,455,690,100],[2300,455,680,100],[3060,455,730,100],[3880,455,660,100],[4620,455,1220,100],[350,350,145],[560,272,145],[905,350,150],[1160,275,175],[1620,340,145],[1850,260,150],[2090,344,120],[2370,330,170],[2650,250,150],[2880,335,115],[3160,345,145],[3370,265,165],[3590,345,145],[3950,320,150],[4190,250,160],[4400,335,135],[4700,345,145],[5440,345,170]].forEach(function(a){addPlat.apply(null,a)});
 [[180,402,5,45],[370,317,4,35],[580,240,4,32],[737,392,4,50],[920,316,4,36],[1180,242,5,33],[1400,398,4,49],[1630,306,4,38],[1865,225,4,38],[2090,310,4,30],[2240,392,4,40],[2380,297,5,35],[2660,215,4,36],[2880,300,4,30],[2980,392,4,45],[3180,310,4,35],[3380,230,5,35],[3600,312,4,35],[3790,390,4,38],[3965,286,4,35],[4200,215,5,32],[4400,302,4,35],[4540,392,4,40],[4710,310,4,35],[5500,310,4,34]].forEach(function(a){arcCoins.apply(null,a)});
 [[450,455,230,690],[1050,455,870,1370],[1700,455,1580,2100],[2550,455,2340,2870],[3450,455,3100,3720],[4050,455,3920,4480],[4380,335,4405,4510]].forEach(function(a){if(a[0]<a[2])a[0]=a[2]+10;enemy.apply(null,a)});
 spikes=[{x:1285,y:455,w:67},{x:1960,y:455,w:72},{x:2760,y:455,w:65},{x:3650,y:455,w:68},{x:4300,y:455,w:72}];
 checkpoints=[{x:1560,on:false},{x:3090,on:false},{x:4660,on:false}];
 p={x:100,y:440,prev:440,vx:0,vy:0,dir:1,hp:5,ground:false,jumps:0,coyote:0,buffer:0,attack:0,dash:0,dc:0,inv:0,checkpoint:100,run:0};
 boss={x:5220,y:455,hp:7,max:7,hit:0,cool:1,wind:0,phase:0,active:false,dead:false,dir:-1};
 say('ГЛАВА I · ЛЕС СЕВЕРНОГО СВЕТА');
}
function hitPlayer(from){if(p.inv>0||p.dash>0||state!=='play')return;p.hp--;p.inv=1.15;p.vx=p.x<from?-270:270;p.vy=-250;shake=12;flash=.18;sound('hurt');burst(p.x,p.y-25,'#ff7783',16,200);if(p.hp<=0)respawn();}
function respawn(){deaths++;p.hp=5;p.x=p.checkpoint;p.y=430;p.vx=p.vy=0;p.inv=1.6;p.jumps=0;camera=clamp(p.x-W*.36,0,world-W);shake=10;say('Контрольная точка · попробуй снова');}
function strike(e,isBoss){if(e.hit>0||e.hp<=0)return;e.hp--;e.hit=.65;shake=isBoss?10:5;burst(e.x,e.y-25,isBoss?'#c6a5ff':'#8cfff3',isBoss?28:15,210);sound('hit');if(e.hp<=0){score+=isBoss?50:5;burst(e.x,e.y-25,'#ffe9a1',32,280);if(isBoss){boss.dead=true;say('СТРАЖ ПОВЕРЖЕН · ВРАТА ОТКРЫТЫ');sound('win');}}}
function finish(){state='win';var points=score;try{if(points>best){best=points;localStorage.setItem('pv_moon_best',String(best))}}catch(e){}sound('win');show('Луна спасена!','Осколки и очки: '+points+' · Время: '+Math.floor(elapsed)+' сек. · Возвращений: '+deaths+' · Рекорд: '+Math.max(best,points),'Сыграть снова','Глава I пройдена. Спасибо за тест!');}
function show(a,b,c,d){headline.textContent=a;subtitle.textContent=b;play.textContent=c;hint.textContent=d||'';overlay.hidden=false;}
function pause(){if(state==='play'){state='pause';keys={};pressed={};touches={};show('Пауза','Лес подождёт.','Продолжить','Esc — вернуться в игру');}else if(state==='pause'){state='play';overlay.hidden=true;canvas.focus();}}
function start(){if(state==='pause'){pause();return;}reset();state='play';overlay.hidden=true;keys={};pressed={};touches={};sound('check');canvas.focus();}
function step(dt){
 time+=dt;if(state!=='play')return;elapsed+=dt;
 shake=Math.max(0,shake-dt*42);flash=Math.max(0,flash-dt);bannerTime=Math.max(0,bannerTime-dt);
 ['attack','dash','dc','inv','buffer','coyote'].forEach(function(k){p[k]=Math.max(0,p[k]-dt)});
 var left=keys.left||touches.left,right=keys.right||touches.right, axis=(right?1:0)-(left?1:0);
 if(p.ground)p.coyote=.105;
 if(pressed.jump)p.buffer=.13;
 if(p.buffer>0&&(p.ground||p.coyote>0||p.jumps<2)){
  if(p.ground||p.coyote>0)p.jumps=1;else p.jumps++;
  p.vy=p.jumps===2?-535:-595;p.ground=false;p.coyote=0;p.buffer=0;sound('jump');burst(p.x,p.y,'#b3e3ed',9,115);
 }
 if(pressed.dash&&p.dc<=0){p.dash=.17;p.dc=.9;p.vy=0;sound('dash');shake=4;}
 if(pressed.attack&&p.attack<=0){p.attack=.27;sound('dash');}
 pressed={};if(axis&&p.dash<=0)p.dir=axis;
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
 if(((p.attack>0&&dx*p.dir>-15&&Math.abs(dx)<84)||p.dash>0&&Math.abs(dx)<45)&&Math.abs(dy)<48)strike(e,false);
 else if(Math.abs(dx)<27&&Math.abs(dy)<36){if(p.vy>80&&p.prev<e.y-20){strike(e,false);p.vy=-390;}else hitPlayer(e.x);}
 });
 boss.hit=Math.max(0,boss.hit-dt);
 if(p.x>4800&&!boss.active){boss.active=true;say('СТРАЖ ЛУННЫХ ВРАТ');}
 if(boss.active&&!boss.dead){boss.dir=p.x<boss.x?-1:1;boss.cool-=dt;
 if(boss.wind>0){boss.wind-=dt;if(boss.wind<=0){burst(boss.x,425,'#d7a1ff',40,300);shake=13;if(Math.abs(p.x-boss.x)<135&&p.y>365)hitPlayer(boss.x);boss.cool=1.6;}}
 else if(boss.cool<=0){boss.wind=.65;}
 else if(Math.abs(p.x-boss.x)>72)boss.x=clamp(boss.x+boss.dir*dt*100,4820,5500);
 var bx=boss.x-p.x,by=boss.y-p.y;
 if(((p.attack>0&&bx*p.dir>-15&&Math.abs(bx)<99)||p.dash>0&&Math.abs(bx)<65)&&Math.abs(by)<80)strike(boss,true);
 else if(Math.abs(bx)<38&&Math.abs(by)<54)hitPlayer(boss.x);
 }
 if(boss.dead&&p.x>5680&&p.y>330)finish();
 camera=mix(camera,clamp(p.x-W*.36+Math.max(-55,Math.min(55,p.vx*.12)),0,world-W),Math.min(1,dt*5));
 for(var j=particles.length-1;j>=0;j--){var f=particles[j];f.life-=dt;if(f.life<=0){particles.splice(j,1);continue;}f.x+=f.vx*dt;f.y+=f.vy*dt;f.vy+=dt*180;f.vx*=1-dt*1.6;}
 if(particles.length>500)particles.splice(0,particles.length-500);
}
function sky(){
 var q=g.createLinearGradient(0,0,0,H);q.addColorStop(0,'#09162d');q.addColorStop(.48,'#24435d');q.addColorStop(.78,'#466b73');q.addColorStop(1,'#0c252c');g.fillStyle=q;g.fillRect(0,0,W,H);
 var mx=720-camera*.025,my=112;glow(mx,my,155,'#e1e9b53c');ellipse(mx,my,49,49,'#f1e7b9');ellipse(mx+15,my-8,43,43,'#c7cebd');for(var i=0;i<12;i++){var a=noise(i+1)*6.28,r=noise(i+20)*36;ellipse(mx+Math.cos(a)*r,my+Math.sin(a)*r,3+noise(i+50)*7,2+noise(i+70)*4,'#a4b4b12b')}
 for(var s=0;s<105;s++){var x=(noise(s+30)*W-camera*.045+W*3)%W,y=12+noise(s+200)*230;var al=.3+.65*(.5+.5*Math.sin(time*(.5+noise(s+400))+s));ellipse(x,y,.5+noise(s+600)*1.3,.5+noise(s+600)*1.3,'rgba(219,240,249,'+al+')')}
 for(var b=0;b<3;b++){var z=g.createLinearGradient(0,60+b*34,W,170+b*45);z.addColorStop(0,'transparent');z.addColorStop(.38,b===1?'#c294dc24':'#6be8d733');z.addColorStop(.8,'#75b9ed12');z.addColorStop(1,'transparent');g.beginPath();g.moveTo(0,90+b*30);for(var xx=0;xx<=W;xx+=20)g.lineTo(xx,100+b*30+Math.sin(xx*.009+time*.2+b)*28+Math.sin(xx*.021+b)*12);for(var xx2=W;xx2>=0;xx2-=20)g.lineTo(xx2,145+b*30+Math.sin(xx2*.009+time*.2+b)*33);g.closePath();g.fillStyle=z;g.fill();}
 for(var k=0;k<3;k++){var rate=.12+k*.1,base=315+k*55,col=['#29455d','#243c4e','#17333e'][k];g.beginPath();g.moveTo(0,H);for(var x2=-20;x2<W+30;x2+=12){var v=x2+camera*rate;g.lineTo(x2,base+Math.sin(v*.006+k)*38+Math.sin(v*.018+k*2)*22+Math.sin(v*.042)*8);}g.lineTo(W,H);g.closePath();g.fillStyle=col;g.fill();}
 var cx=360-camera*.22;for(var c=0;c<5;c++){var bx=cx+c*72,by=292+noise(c+92)*25,ht=60+noise(c+72)*74;g.fillStyle='#192e43';g.fillRect(bx,by-ht,36,ht+55);poly([bx-6,by-ht,bx+18,by-ht-30,bx+42,by-ht],'#192e43');for(var w=0;w<3;w++){fillRound(bx+13,by-ht+20+w*21,8,12,4,'#dcb37c47');}}
 for(var l=0;l<3;l++){var par=.25+l*.18,space=100-l*15,offset=camera*par,start=Math.floor(offset/space);for(var t=start-2;t<start+Math.ceil(W/space)+3;t++){var tx=t*space-offset+noise(t+67)*35,ty=395+l*37,ht=105+noise(t+91+l*41)*150,wd=22+l*9+noise(t+140)*20,cc=['#254752','#1c3c45','#112d35'][l];g.fillStyle=cc;g.fillRect(tx-4,ty-ht*.67,8,ht*.7);for(var tier=0;tier<4;tier++){var py=ty-ht+tier*ht*.2,r=wd*(.58+tier*.28);poly([tx,py,tx-r,py+ht*.35,tx+r,py+ht*.35],cc);}}}
 for(var fog=0;fog<6;fog++){var fx=(fog*237+time*8-camera*.32+W*4)%(W+300)-150;g.save();g.globalAlpha=.35;glow(fx,375+fog%3*31,155,'#8dc6c428');g.restore();}
}
function platform(b){
 var x=b.x,y=b.y,w=b.w;if(x+w<camera-50||x>camera+W+50)return;
 var q=g.createLinearGradient(0,y,0,y+b.h);q.addColorStop(0,'#394e4c');q.addColorStop(.28,'#273d41');q.addColorStop(1,'#142831');g.fillStyle=q;round(x,y,w,b.h,7);g.fill();
 g.save();g.beginPath();g.rect(x,y+5,w,b.h-5);g.clip();
 for(var r=0;r<Math.ceil(b.h/21);r++)for(var n=0;n<Math.ceil(w/40)+1;n++){var bx=x+n*40-(r%2)*20,by=y+8+r*21;fillRound(bx+2,by,36,17,3,r%2?'#ffffff07':'#00000012');line(bx+1,by,bx+37,by,'#8ca7a117',1);}
 g.restore();g.fillStyle='#789681';g.fillRect(x+4,y,w-8,4);g.fillStyle='#c1cba1';g.fillRect(x+7,y,w-14,1);
 for(var i=0;i<w/15;i++){var ax=x+i*15+noise(i+x)*9;line(ax,y,ax+noise(i+19)*5-2,y-3-noise(i+x+7)*8,'#81a88c',1.2);}
 if(b.h>40){for(var j=0;j<w/128;j++){var ox=x+50+j*128;if(ox>x+w-20)break;glow(ox,y+37,19,'#64d6b12a');poly([ox,y+29,ox+6,y+37,ox,y+49,ox-6,y+37],'#58938b');}}
}
function crystal(c){if(!c.on||c.x<camera-40||c.x>camera+W+40)return;var y=c.y+Math.sin(time*3+c.x*.03)*5,s=.58+.42*Math.abs(Math.cos(time*2.7+c.x*.01));glow(c.x,y,23,'#ffdc7860');g.save();g.translate(c.x,y);g.scale(s,1);poly([0,-12,7,-4,6,6,0,12,-6,6,-7,-4],'#e9b854');poly([0,-12,0,11,-6,5,-7,-4],'#ffeda4');poly([0,-12,7,-4,0,0],'#fff9d2');g.restore();}
function lantern(x,y,active){line(x,y,x,y-65,'#53666a',5);line(x,y-65,x+14,y-75,'#859b92',3);glow(x+14,y-63,active?63:36,active?'#80ffdd72':'#f6c66a52');fillRound(x+5,y-76,19,24,4,'#24343d');fillRound(x+8,y-72,13,16,3,active?'#8cffdd':'#ffd492');line(x+14,y-72,x+14,y-56,'#775f42',2);if(active)text('◆',x+14,y-90,13,'#9bffe3','center');}
function player(){
 if(p.inv>0&&Math.floor(time*15)%2===0&&p.dash<=0)return;
 var bob=p.ground?Math.sin(p.run*2)*Math.min(2,Math.abs(p.vx)/110):0, stride=p.ground?Math.sin(p.run)*Math.min(11,Math.abs(p.vx)/20):7;
 ellipse(p.x,p.y+2,20,5,'#020a1380');glow(p.x,p.y-28,42,'#e9bc6530');
 g.save();g.translate(p.x,p.y+bob);g.scale(p.dir,1);
 // flowing scarf and cape
 var flutter=Math.sin(time*10)*5, trail=Math.abs(p.vx)*.045;
 g.beginPath();g.moveTo(-7,-41);g.quadraticCurveTo(-24-trail,-35+flutter,-23-trail,-5);g.lineTo(-8,-11);g.lineTo(3,-34);g.closePath();g.fillStyle='#a44950';g.fill();line(-10,-39,-25-trail,-15+flutter,'#db7868',2);
 line(-7,-19,-10+stride,-5,'#182936',10);line(7,-19,8-stride,-5,'#253c4a',10);line(-10+stride,-4,-3+stride,-4,'#c0a472',5);line(8-stride,-4,16-stride,-4,'#d4b77c',5);
 fillRound(-12,-38,24,23,7,'#3f7b83');fillRound(-8,-37,16,18,4,'#a6bdad');poly([-8,-32,0,-28,8,-32,5,-19,-5,-19],'#d3a75c');
 line(-12,-34,-16-stride*.2,-20,'#386676',8);line(11,-34,17,-23,'#84a4a4',8);
 ellipse(0,-47,13,14,'#496d7c');poly([-14,-47,-10,-61,5,-63,14,-53,12,-44],'#a2b9bc');fillRound(-7,-53,20,10,3,'#142737');line(2,-48,9,-48,'#bdf9ff',2);ellipse(9,-49,2,2,'#d8fbff');
 line(-13,-42,11,-42,'#db9c65',4);
 g.save();g.translate(17,-23);g.rotate(p.attack>0?(-1.5+(.27-p.attack)*10):.65);line(0,5,0,-4,'#b59461',6);line(-6,-4,6,-4,'#e2bc72',3);poly([-3,-6,3,-6,3,-31,0,-38,-3,-31],'#d9f4f3');line(0,-8,0,-32,'#faffff',1.4);g.restore();
 if(p.attack>0){g.save();g.globalAlpha=Math.min(1,p.attack*7);g.strokeStyle='#c1f8ff';g.lineWidth=7;g.shadowBlur=15;g.shadowColor='#65e8ff';g.beginPath();g.arc(10,-29,48,-1.2+(.27-p.attack)*2.5,1.15+(.27-p.attack)*2.5);g.stroke();g.restore();}
 g.restore();}
function monster(e,big){if(e.hp<=0)return;var size=big?1.85:1,bob=Math.sin(time*4+e.phase)*3,dir=big?e.dir:(e.v>0?1:-1);ellipse(e.x,e.y+1,25*size,6*size,'#03091685');glow(e.x,e.y-23*size,40*size,big?'#9e6efb43':'#5dd3c53b');g.save();g.translate(e.x,e.y);g.scale(dir*size,size);
 if(e.hit>0&&Math.floor(time*18)%2===0)g.globalAlpha=.5;
 line(-13,-10,-15+Math.sin(time*8)*5,0,'#17263c',9);line(10,-10,14-Math.sin(time*8)*5,0,'#25364a',9);g.beginPath();g.moveTo(-22,-7);g.quadraticCurveTo(-26,-39,-8,-43+bob);g.quadraticCurveTo(20,-51+bob,23,-12);g.quadraticCurveTo(0,0,-22,-7);g.fillStyle=big?'#554274':'#345968';g.fill();
 poly([-20,-30,-24,-48,-8,-40,1,-48,15,-42,24,-53,22,-29],big?'#9470bc':'#729591');fillRound(-12,-35+bob,31,14,6,'#101c30');ellipse(0,-28+bob,3,2.4,big?'#ff8ed4':'#afffe3');ellipse(12,-28+bob,3,2.4,big?'#ff8ed4':'#afffe3');poly([-8,-14,0,-22,8,-14,0,-6],big?'#cc97fe':'#7bdfc9');
 if(big){line(19,-21,31,-12,'#8565ae',10);line(31,-12,43,-38,'#d1a5ff',5);glow(43,-38,18,'#d29dff89');}
 g.restore();
 if(big&&e.wind>0){g.save();g.globalAlpha=.4+Math.sin(time*22)*.15;ellipse(e.x,e.y-3,130,13,'#ff80d3');g.restore();}
}
function gate(){var x=5730,y=455;glow(x,y-85,125,boss.dead?'#7af7e284':'#b28bfb32');g.strokeStyle='#536978';g.lineWidth=18;g.beginPath();g.moveTo(x-48,y);g.lineTo(x-48,y-80);g.arc(x,y-80,48,Math.PI,0);g.lineTo(x+48,y);g.stroke();g.strokeStyle='#b9b292';g.lineWidth=2;g.stroke();g.save();g.globalAlpha=.45+.15*Math.sin(time*4);g.fillStyle=boss.dead?'#79f8d7':'#665185';g.beginPath();g.moveTo(x-39,y);g.lineTo(x-39,y-80);g.arc(x,y-80,39,Math.PI,0);g.lineTo(x+39,y);g.closePath();g.fill();g.restore();}
function hud(){
 fillRound(17,15,234,64,13,'#0b172cce');g.strokeStyle='#c9a77155';round(17,15,234,64,13);g.lineWidth=1;g.stroke();
 for(var i=0;i<5;i++){var x=35+i*25,y=36;g.save();g.translate(x,y);g.beginPath();g.moveTo(0,6);g.bezierCurveTo(-15,-4,-6,-15,0,-8);g.bezierCurveTo(6,-15,15,-4,0,6);g.fillStyle=i<p.hp?'#f68f91':'#465164';g.fill();g.restore();}
 text('◆ '+score,174,42,19,'#ffe4a3');text('РЫВОК',29,65,10,'#a6c1cc');fillRound(83,56,146,7,3,'#43515d');fillRound(83,56,146*(1-p.dc/.9),7,3,'#84e3e1');
 fillRound(W/2-102,15,204,27,10,'#101b2ab9');text('ЛЕС СЕВЕРНОГО СВЕТА',W/2,33,11,'#ebd4a2','center');fillRound(W/2-90,47,180,4,2,'#c4d6d340');fillRound(W/2-90,47,180*p.x/world,4,2,'#e4c47f');
 text(Math.floor(elapsed/60)+':'+('0'+Math.floor(elapsed%60)).slice(-2),W-24,36,18,'#e2dcc8','right');
 if(boss.active&&!boss.dead){fillRound(305,79,350,43,11,'#150f2bd9');text('СТРАЖ ЛУННЫХ ВРАТ',480,96,11,'#efc8ff','center');fillRound(319,104,322,7,3,'#583b65');fillRound(319,104,322*boss.hp/boss.max,7,3,'#d78bfa');}
 if(bannerTime>0){g.save();g.globalAlpha=Math.min(1,bannerTime*2);fillRound(180,141,600,37,12,'#0d1828b8');text(banner,480,165,15,'#ffe3a2','center');g.restore();}
}
function render(){
 sky();g.save();g.translate(-camera+(shake?rand(-shake,shake):0),shake?rand(-shake*.45,shake*.45):0);
 // Foreground scenery: trees, glowing mushrooms, arches, drifting motes
 for(var i=Math.floor(camera/105)-1;i<(camera+W)/105+2;i++){var x=i*105+noise(i+11)*40,y=455;var onGround=platforms.some(function(b){return b.h>40&&x>b.x+10&&x<b.x+b.w-10});if(!onGround)continue;
 if(i%3===0){g.save();g.globalAlpha=.8;line(x,y,x-9,y-160,'#25454b',12);line(x-9,y-95,x-38,y-137,'#25454b',5);line(x-9,y-120,x+28,y-167,'#25454b',6);for(var k=0;k<4;k++)ellipse(x-9+(k-1.5)*15,y-170+k%2*13,33,20,'#24464c');g.restore();}
 if(i%4===0)lantern(x,y,false);
 for(var m=0;m<3;m++){var ax=x+m*10;line(ax,y,ax,y-7-m*2,'#97af9a',2);ellipse(ax,y-7-m*2,4+m,2.5,'#81c3b6');glow(ax,y-8,12,'#71e6c729');}
 }
 platforms.forEach(platform);spikes.forEach(function(s){for(var j=0;j<s.w/14;j++){var x=s.x+j*14;poly([x,s.y,x+7,s.y-19,x+14,s.y],'#73888d');line(x+7,s.y-19,x+7,s.y-1,'#d0dee0',1);}});
 checkpoints.forEach(function(c){lantern(c.x,455,c.on);});coins.forEach(crystal);gate();foes.forEach(function(e){monster(e,false);});monster(boss,true);player();
 for(var j=0;j<particles.length;j++){var f=particles[j];g.globalAlpha=clamp(f.life/f.max,0,1);ellipse(f.x,f.y,f.r,f.r,f.c);}g.globalAlpha=1;
 for(var j2=0;j2<38;j2++){var wx=(Math.floor(camera/1000)*1000)+noise(j2+144)*1200,wy=270+noise(j2+345)*165+Math.sin(time*.6+j2)*12;var a=.4+.5*Math.sin(time*1.8+j2)**2;g.globalAlpha=a;glow(wx,wy,9,'#baf9ad68');ellipse(wx,wy,1.6,1.6,'#f0ffd0');}g.globalAlpha=1;g.restore();
 var vign=g.createRadialGradient(W/2,H*.45,160,W/2,H*.45,590);vign.addColorStop(0,'transparent');vign.addColorStop(1,'#0207118c');g.fillStyle=vign;g.fillRect(0,0,W,H);if(flash>0){g.fillStyle='rgba(255,60,90,'+flash*.8+')';g.fillRect(0,0,W,H);}hud();
}
var mapping={ArrowLeft:'left',KeyA:'left',ArrowRight:'right',KeyD:'right',ArrowUp:'jump',KeyW:'jump',Space:'jump',KeyJ:'attack',KeyX:'attack',KeyK:'dash',ShiftLeft:'dash',ShiftRight:'dash'};
window.addEventListener('keydown',function(e){if(e.code==='Escape'){e.preventDefault();pause();return;}var k=mapping[e.code];if(!k||state!=='play')return;e.preventDefault();if(!keys[k]&&!e.repeat)pressed[k]=true;keys[k]=true;});
window.addEventListener('keyup',function(e){var k=mapping[e.code];if(k)keys[k]=false;});
document.querySelectorAll('[data-key]').forEach(function(b){var k=b.dataset.key;function up(e){touches[k]=false;b.classList.remove('held');}b.addEventListener('pointerdown',function(e){e.preventDefault();if(state!=='play')return;b.setPointerCapture(e.pointerId);if(!touches[k])pressed[k]=true;touches[k]=true;b.classList.add('held');});b.addEventListener('pointerup',up);b.addEventListener('pointercancel',up);b.addEventListener('lostpointercapture',up);});
window.addEventListener('blur',function(){keys={};pressed={};touches={};document.querySelectorAll('.held').forEach(function(b){b.classList.remove('held')});if(state==='play')pause();});
document.addEventListener('visibilitychange',function(){if(document.hidden&&state==='play')pause();});
play.addEventListener('click',start);document.getElementById('pause').addEventListener('click',pause);
document.getElementById('sound').addEventListener('click',function(){muted=!muted;this.textContent=muted?'♪×':'♫';if(!muted)sound('check')});
document.getElementById('full').addEventListener('click',function(){try{if(document.fullscreenElement){document.exitFullscreen();}else if(stage.requestFullscreen){stage.requestFullscreen().catch(function(){})}else if(stage.webkitRequestFullscreen){stage.webkitRequestFullscreen();}}catch(e){}});
reset();function loop(ts){var dt=last?Math.min(.05,(ts-last)/1000):0;last=ts;accumulator+=dt;while(accumulator>=1/120){step(1/120);accumulator-=1/120;}render();requestAnimationFrame(loop);}requestAnimationFrame(loop);
})();
</script></body></html>