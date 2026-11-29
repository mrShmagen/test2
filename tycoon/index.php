<?php
header('Cache-Control: no-cache, max-age=0');
if (isset($_GET['manifest'])) {
 header('Content-Type: application/manifest+json; charset=utf-8');
 echo json_encode(['id'=>'./','name'=>'Пивляндия: Империя пивоваров','short_name'=>'Пивная империя','start_url'=>'./','scope'=>'./','display'=>'standalone','background_color'=>'#111b1b','theme_color'=>'#111b1b'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit;
}
?>
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="theme-color" content="#111b1b"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="black-translucent"><link rel="manifest" href="?manifest=1"><title>Пивляндия — Империя пивоваров</title>
<style>
*{box-sizing:border-box}html,body{margin:0;width:100%;height:100%;overflow:hidden;background:#101918;color:#e8e4d7;font:14px system-ui,Arial,sans-serif;overscroll-behavior:none}body{position:fixed;inset:0;-webkit-user-select:none;user-select:none;-webkit-touch-callout:none;-webkit-tap-highlight-color:transparent}button,a{font:inherit;color:inherit;touch-action:manipulation}button{cursor:pointer;border:1px solid #6e76644f;background:#293833;color:#eee9d9;border-radius:8px;padding:10px 13px}button:hover{border-color:#d6b877}button:disabled{opacity:.42;cursor:not-allowed}button:active:not(:disabled){filter:brightness(.85)}a{text-decoration:none}#map{position:absolute;inset:0;width:100%;height:100%;touch-action:none;cursor:grab}#map.drag{cursor:grabbing}.glass{background:linear-gradient(145deg,#192722f5,#101c1bf5);border:1px solid #aeb38b38;box-shadow:0 12px 35px #06120d70;backdrop-filter:blur(12px);border-radius:13px}.top{position:absolute;top:max(10px,env(safe-area-inset-top));left:12px;right:12px;display:flex;gap:8px;align-items:stretch;pointer-events:none}.top>*{pointer-events:auto}.identity{padding:10px 15px;min-width:195px;display:flex;flex-direction:column;justify-content:center}.identity small,.overline{font-size:10px;letter-spacing:2px;text-transform:uppercase;color:#b8c2a8}.identity b{font:700 19px Georgia,serif;color:#f1d398}.resources{display:grid;grid-template-columns:repeat(6,minmax(75px,1fr));gap:5px;flex:1;padding:6px}.res{border:1px solid #ffffff0b;background:#ffffff05;border-radius:8px;padding:6px 9px;min-width:0}.res .label{font-size:10px;color:#c0c6b7;white-space:nowrap}.res strong{font-size:18px;font-variant-numeric:tabular-nums;display:block;color:#f2e7cb;line-height:1.15}.res small{font-size:10px;color:#9acb9b;display:block;white-space:nowrap}.res small.neg{color:#e0a289}.tools{display:flex;gap:5px;align-items:center;padding:6px}.tools button,.tools a{padding:8px;border:0;background:#ffffff0b;border-radius:7px;min-width:34px;text-align:center}.quest{position:absolute;top:97px;left:12px;width:246px;padding:14px;pointer-events:auto}.quest h3,.panel h2{margin:5px 0 7px;font:700 19px Georgia,serif;color:#eed399}.quest p,.muted{margin:5px 0;color:#b6c3b4;font-size:12px;line-height:1.45}.track{height:5px;background:#ffffff15;border-radius:8px;overflow:hidden;margin:11px 0 7px}.track i{display:block;height:100%;background:linear-gradient(90deg,#82975c,#e1bc6e);transition:width .3s}.quest button{width:100%;font-size:12px;margin-top:8px}.gold{background:linear-gradient(#e9c98b,#bd9450);color:#302719;border-color:#e4c28a;font-weight:700}.panel{position:absolute;right:12px;top:97px;width:300px;padding:15px;max-height:calc(100% - 112px);overflow-y:auto;overscroll-behavior:contain}.panel[hidden]{display:none}.panel h2{font-size:22px}.panel .head{display:flex;justify-content:space-between;align-items:flex-start}.panel .close{background:none;border:0;font-size:20px;padding:0 3px}.tilepic{width:100%;height:120px;object-fit:cover;border-radius:8px;margin:9px 0;border:1px solid #ffffff15;image-rendering:auto}.row{display:flex;justify-content:space-between;align-items:center;gap:6px;font-size:12px;padding:7px 0;border-bottom:1px solid #ffffff0b}.row b{color:#f0d7a2}.panel .action{width:100%;text-align:left;margin:5px 0;padding:10px;display:flex;justify-content:space-between;align-items:center;gap:6px}.action span{display:block}.action small{display:block;font-size:10px;color:inherit;opacity:.8;margin-top:4px}.coords{font-size:11px;color:#a6b0a1}.maptools{position:absolute;bottom:max(15px,env(safe-area-inset-bottom));left:12px;display:flex;gap:8px;align-items:flex-end}.mini{padding:8px;width:146px}.mini canvas{width:128px;height:128px;display:block;border:1px solid #ffffff18;cursor:crosshair;touch-action:none}.mini small{font-size:10px;color:#c1cbb3;display:block;margin-top:5px}.zoom{display:flex;flex-direction:column;gap:5px}.zoom button{font-size:21px;padding:4px 11px}.status{position:absolute;bottom:max(15px,env(safe-area-inset-bottom));left:50%;transform:translateX(-50%);padding:9px 14px;white-space:nowrap;font-size:11px;color:#cbd2c0;pointer-events:none}.toast{position:absolute;left:50%;top:105px;transform:translate(-50%,-10px);background:#263a2df2;border:1px solid #c9ab6a7a;color:#f7e5b7;padding:12px 20px;border-radius:10px;opacity:0;pointer-events:none;transition:opacity .2s,transform .2s;z-index:9;text-align:center;max-width:90%;font-size:13px}.toast.on{opacity:1;transform:translate(-50%,0)}.shade{position:absolute;inset:0;background:#101917c9;display:grid;place-items:center;z-index:12;padding:18px}.shade[hidden]{display:none}.dialog{width:min(490px,100%);padding:25px;border:1px solid #bcaa7166;border-radius:18px;background:linear-gradient(155deg,#304039,#15201d);box-shadow:0 25px 90px #0008;text-align:center;max-height:90dvh;overflow:auto}.dialog h1{font:700 clamp(28px,6vw,43px) Georgia,serif;color:#f4d59a;line-height:1.05;margin:12px 0}.dialog p{line-height:1.6;color:#c6d0be}.dialog .gold{width:100%;margin-top:8px;font-size:16px}.dialog .secondary{margin-top:9px;width:100%}.legend{display:grid;grid-template-columns:1fr 1fr;gap:7px;text-align:left;font-size:12px;color:#ddd9c7;margin:15px 0}.legend div{background:#ffffff08;padding:10px;border-radius:7px}.mobileQuest{display:none}
@media(max-width:850px){.top{left:6px;right:6px;top:max(5px,env(safe-area-inset-top));flex-wrap:wrap;gap:4px}.identity{min-width:0;padding:6px 9px;flex:1}.identity b{font-size:16px}.identity small{font-size:8px}.tools{padding:4px}.resources{order:3;flex:0 0 100%;grid-template-columns:repeat(6,minmax(0,1fr));gap:3px;padding:4px}.res{padding:4px 3px;text-align:center}.res strong{font-size:14px}.res .label,.res small{font-size:9px}.quest{display:none}.mobileQuest{display:block;position:absolute;top:115px;left:7px;max-width:calc(100% - 14px);padding:8px 11px;font-size:11px}.panel{top:auto;bottom:max(6px,env(safe-area-inset-bottom));left:6px;right:6px;width:auto;max-height:45%;padding:12px;border-radius:15px}.panel h2{font-size:19px}.tilepic{display:none}.maptools{left:7px;bottom:max(8px,env(safe-area-inset-bottom))}.mini{width:88px;padding:4px}.mini canvas{width:78px;height:78px}.mini small{font-size:8px}.zoom button{font-size:18px;padding:4px 9px}.status{display:none}.toast{top:150px}.panel .action{margin:3px 0;padding:8px}.panel .row{padding:4px 0}body.panel-open .maptools{display:none}}
@media(max-height:430px) and (orientation:landscape){.panel{left:auto;width:270px;top:112px;bottom:5px;max-height:none}.mobileQuest{top:113px}.top{flex-wrap:nowrap}.identity{flex:0 0 150px}.resources{order:0;flex:1}.tools{order:0}.panel{top:65px}.mobileQuest{top:70px}}
</style></head><body>
<canvas id="map" aria-label="Интерактивная карта пивной долины"></canvas>
<div class="top"><div class="identity glass"><small>PIVLAND · STRATEGY</small><b>Империя пивоваров</b></div><div class="resources glass" id="resources"></div><div class="tools glass"><button id="help" title="Правила">?</button><button id="full" title="На весь экран">⛶</button><a href="../index.php" title="На главную">⌂</a></div></div>
<section class="quest glass" id="quest"></section><button class="mobileQuest glass" id="mobileQuest"></button>
<aside class="panel glass" id="panel" hidden></aside>
<div class="maptools"><div class="mini glass"><canvas id="mini" width="144" height="144"></canvas><small id="miniLabel">Карта долины</small></div><div class="zoom"><button id="plus" title="Приблизить">+</button><button id="minus" title="Отдалить">−</button><button id="home" title="Главная пивоварня">⌖</button></div></div><div class="status glass" id="status">Перетащите карту · колесо мыши — масштаб</div><div class="toast" id="toast"></div>
<div class="shade" id="intro"><div class="dialog"><div class="overline">PIVLAND · ГЛАВА I</div><h1>Империя<br>пивоваров</h1><p>Среди забытых деревень и заросших полей сохранилась старая пивоварня. Начните с небольшого участка, исследуйте долину и восстановите её хозяйство.</p><div class="legend"><div>◈ Открывайте землю<br>за монеты</div><div>🌾 Выращивайте ячмень<br>и хмель</div><div>⚙ Развивайте производство<br>и склады</div><div>⌂ Открывайте трактиры<br>и получайте доход</div></div><button class="gold" id="begin">Начать развитие</button><button class="secondary" id="reset" hidden>Начать новую игру</button><p class="muted">Автосохранение на этом устройстве · можно играть без регистрации.</p></div></div>
<script>
(function(){
'use strict';
const $=id=>document.getElementById(id), map=$('map'), ctx=map.getContext('2d'), mini=$('mini'), mc=mini.getContext('2d'), N=48, C=24, SIZE=128, KEY='pivland_tycoon_v1';
const names={cash:'Монеты',grain:'Ячмень',hop:'Хмель',water:'Вода',beer:'Пиво',wood:'Материалы'};
const icons={cash:'◈',grain:'🌾',hop:'✿',water:'💧',beer:'🍺',wood:'▧'};
const terrainNames={field:'Плодородная равнина',forest:'Лесной массив',hill:'Каменистые холмы',water:'Река',village:'Заброшенная усадьба'};
const defs={
 farm:{name:'Ячменное поле',desc:'Даёт зерно для варки.',cost:{cash:85,wood:12},allowed:['field','village'],out:{grain:1.4}},
 hop:{name:'Хмельник',desc:'Выращивает ароматный хмель.',cost:{cash:95,wood:15},allowed:['field','village'],out:{hop:.75}},
 well:{name:'Колодец',desc:'Снабжает пивоварни чистой водой.',cost:{cash:90,wood:12},allowed:['field','hill','village'],out:{water:2.4}},
 brewery:{name:'Пивоварня',desc:'Перерабатывает ячмень, хмель и воду в пиво.',cost:{cash:260,wood:38},allowed:['field','village'],out:{beer:1.2},input:{grain:1,hop:.45,water:1.6}},
 tavern:{name:'Трактир',desc:'Продаёт пиво и приносит монеты.',cost:{cash:180,wood:24},allowed:['field','village'],out:{cash:8},input:{beer:.8}},
 lumber:{name:'Лесопилка',desc:'Заготавливает строительные материалы.',cost:{cash:125,wood:8},allowed:['forest','hill'],out:{wood:.8}},
 dock:{name:'Речная станция',desc:'Забирает воду из реки.',cost:{cash:130,wood:18},allowed:['water'],out:{water:4}},
 store:{name:'Склад',desc:'Увеличивает вместимость всех ресурсов.',cost:{cash:145,wood:22},allowed:['field','village','hill'],out:{}}
};
const missions=[
 {title:'Первые шаги',desc:'Откройте ещё 3 участка долины.',target:12,kind:'explore',reward:{cash:150,wood:25}},
 {title:'Собственная лесопилка',desc:'Постройте лесопилку в лесу или на холмах.',target:1,kind:'lumber',reward:{cash:220,wood:35}},
 {title:'Пивная дорога',desc:'Соедините 4 открытых участка дорогой.',target:4,kind:'road',reward:{cash:250,wood:35}},
 {title:'Новые трактиры',desc:'У вас должно работать 2 трактира.',target:2,kind:'tavern',reward:{cash:350,wood:50}},
 {title:'Расширение производства',desc:'Доведите суммарный уровень пивоварен до 4.',target:4,kind:'brewery',reward:{cash:500,wood:75}},
 {title:'Хозяин долины',desc:'Исследуйте 50 участков.',target:50,kind:'explore',reward:{cash:1200,wood:150}},
 {title:'Пивная империя',desc:'Исследуйте 150 участков.',target:150,kind:'explore',reward:{cash:2500,wood:250}}
];
const clamp=(v,a,b)=>Math.max(a,Math.min(b,v));
function hash(x,y,k=0){let a=Math.imul(x+711,374761393)+Math.imul(y+319,668265263)+Math.imul(k+7,2246822519);a=Math.imul(a^(a>>>13),1274126177);return ((a^(a>>>16))>>>0)/4294967296;}
function noise(x,y,k){let i=Math.floor(x),j=Math.floor(y),a=x-i,b=y-j;a=a*a*(3-2*a);b=b*b*(3-2*b);return (hash(i,j,k)*(1-a)+hash(i+1,j,k)*a)*(1-b)+(hash(i,j+1,k)*(1-a)+hash(i+1,j+1,k)*a)*b}
const id=(x,y)=>y*N+x, xy=i=>[i%N,Math.floor(i/N)];
function terrain(x,y){if(Math.abs(x-C)<=2&&Math.abs(y-C)<=2){if(x===C+2&&y===C)return 'forest';if(x===C-2&&y===C-1)return 'hill';return 'field';}
 let river=15+Math.sin(y*.19)*4+Math.sin(y*.08)*3;
 if(Math.abs(x-river)<1.1)return 'water';
 let h=noise(x/7,y/7,1)*.7+noise(x/2.5,y/2.5,2)*.3;
 if(h>.69)return 'hill';if(h<.43)return 'forest';if(hash(x,y,9)<.085)return 'village';return 'field';
}
const lands=Array.from({length:N*N},(_,i)=>terrain(...xy(i)));
function fresh(){let tiles={};for(let y=C-1;y<=C+1;y++)for(let x=C-1;x<=C+1;x++)tiles[id(x,y)]={type:null,level:0,road:false};[[0,0,'brewery'],[-1,0,'farm'],[0,-1,'hop'],[1,0,'well'],[0,1,'tavern']].forEach(([x,y,type])=>{tiles[id(C+x,C+y)]={type,level:1,road:false}});return{v:1,r:{cash:420,grain:55,hop:35,water:70,beer:28,wood:65},tiles,mission:0,last:Date.now(),started:false};}
function load(){try{let q=JSON.parse(localStorage.getItem(KEY));if(q&&q.v===1&&q.r&&q.tiles&&q.tiles[id(C,C)])return q;}catch(e){}return fresh()}
let S=load(),selected=null,zoom=86,cx=C+.5,cy=C+.5,w=innerWidth,h=innerHeight,dpr=1,dirty=true,rate={},capacity=200,toastId,saveFailed=false,cloudClock=0,lastPaint=0;
function save(){try{S.last=Date.now();localStorage.setItem(KEY,JSON.stringify(S));}catch(e){saveFailed=true;}}
function neighbors(i){let [x,y]=xy(i);return [[x-1,y],[x+1,y],[x,y-1],[x,y+1]].filter(([a,b])=>a>=0&&b>=0&&a<N&&b<N).map(([a,b])=>id(a,b));}
function available(i){return !S.tiles[i]&&neighbors(i).some(n=>S.tiles[n]);}
function distance(i){let [x,y]=xy(i);return Math.abs(x-C)+Math.abs(y-C);}
function revealCost(i){return {cash:Math.round(32+distance(i)*12+Math.pow(distance(i),1.35)*2),wood:Math.max(0,Math.floor((distance(i)-2)/3))};}
function can(cost){return Object.keys(cost).every(k=>S.r[k]+1e-8>=cost[k]);}
function pay(cost){Object.keys(cost).forEach(k=>S.r[k]-=cost[k]);}
function gain(o){Object.keys(o).forEach(k=>S.r[k]+=o[k]);}
function fmt(n){return Math.floor(n).toLocaleString('ru-RU');}
function costText(o){return Object.keys(o).filter(k=>o[k]>0).map(k=>icons[k]+' '+fmt(o[k])).join(' · ')||'Бесплатно';}
function count(k){if(k==='explore')return Object.keys(S.tiles).length;if(k==='road'){let ids=Object.keys(S.tiles).map(Number).filter(i=>S.tiles[i].road),seen=new Set(),max=0;for(let i of ids){if(seen.has(i))continue;let stack=[i],size=0;seen.add(i);while(stack.length){let n=stack.pop();size++;for(let j of neighbors(n))if(S.tiles[j]&&S.tiles[j].road&&!seen.has(j)){seen.add(j);stack.push(j)}}max=Math.max(max,size)}return max;}return Object.values(S.tiles).reduce((a,t)=>a+(t.type===k?t.level:0),0);}
function calc(dt,apply){
 let before={...S.r},r={...S.r};capacity=200+count('store')*180;
 if(dt<=0)dt=1;
 const add=(k,n)=>{r[k]=Math.max(0,r[k]+n)};
 add('cash',1.2*dt); // base settlement tax keeps exploration recoverable
 let groups={};Object.keys(defs).forEach(k=>groups[k]=0);
 for(let t of Object.values(S.tiles)){if(!t.type||!defs[t.type])continue;let mult=1+(t.level-1)*.68;if(t.road)mult*=1.2;groups[t.type]+=mult;}
 for(let k of ['farm','hop','well','dock','lumber','brewery','tavern']){
  let def=defs[k],units=groups[k]*dt;if(!units)continue;
  if(def.input)for(let a of Object.keys(def.input))units=Math.min(units,r[a]/def.input[a]);
  if(def.input)for(let a of Object.keys(def.input))add(a,-units*def.input[a]);
  for(let a of Object.keys(def.out))add(a,units*def.out[a]);
 }
 for(let k of Object.keys(r))if(k!=='cash')r[k]=Math.min(capacity,r[k]);
 let rr={};Object.keys(r).forEach(k=>rr[k]=(r[k]-before[k])/dt);
 if(apply)S.r=r;return rr;
}
const old=S.last;let offline=Math.min(4*3600,Math.max(0,(Date.now()-old)/1000));
if(S.started&&offline>90){let start=S.r.cash;for(let left=offline;left>0;left-=10)calc(Math.min(left,10),true);setTimeout(()=>notify('Пока вас не было: +'+fmt(S.r.cash-start)+' монет'),650);}
rate=calc(1,false);
function notify(t){let el=$('toast');el.textContent=t;el.classList.add('on');clearTimeout(toastId);toastId=setTimeout(()=>el.classList.remove('on'),2600);}
function actionDone(t){rate=calc(1,false);dirty=true;save();ui();if(t)notify(t)}
function explore(i){if(!available(i))return;let cost=revealCost(i);if(!can(cost)){notify('Не хватает ресурсов');return;}pay(cost);S.tiles[i]={type:null,level:0,road:false};let loot=lands[i]==='village'?{cash:65,wood:25}:lands[i]==='forest'?{wood:10}:{cash:12+Math.floor(hash(...xy(i),13)*16)};gain(loot);reveals.set(i,performance.now());actionDone('Участок исследован · '+costText(loot));}
function build(i,k){let t=S.tiles[i],def=defs[k];if(!t||t.type||!def.allowed.includes(lands[i])||!can(def.cost))return;pay(def.cost);t.type=k;t.level=1;actionDone(def.name+' построен(а)');}
function upgrade(i){let t=S.tiles[i];if(!t||!t.type||t.level>=10)return;let cost=upCost(t);if(!can(cost))return;pay(cost);t.level++;actionDone('Уровень '+t.level+' · производство увеличено');}
function upCost(t){let def=defs[t.type];return{cash:Math.round(def.cost.cash*.85*Math.pow(1.63,t.level-1)),wood:Math.ceil(def.cost.wood*.8*t.level)};}
function road(i){let t=S.tiles[i];if(!t||t.road||lands[i]==='water'||!can({cash:45,wood:8}))return;pay({cash:45,wood:8});t.road=true;actionDone('Дорога построена · +20% к местному производству');}
function claim(){let q=missions[S.mission];if(!q||count(q.kind)<q.target)return;gain(q.reward);S.mission++;actionDone('Награда получена · '+costText(q.reward));}
function btn(label,desc,cost,fn,primary=false){let b=document.createElement('button');b.className='action'+(primary?' gold':'');let l=document.createElement('span');l.textContent=label;if(desc){let sm=document.createElement('small');sm.textContent=desc;l.append(sm)}b.append(l);if(cost){let t=document.createElement('span');t.textContent=costText(cost);t.style.fontSize='11px';b.append(t);b.disabled=!can(cost);b.dataset.cost=JSON.stringify(cost);}b.onclick=fn;return b;}
function updatePanel(){let p=$('panel');if(selected===null){p.hidden=true;document.body.classList.remove('panel-open');return;}p.hidden=false;document.body.classList.add('panel-open');let i=selected,t=S.tiles[i],isAvail=available(i),[x,y]=xy(i);p.innerHTML='<div class="head"><div><div class="overline">'+(t?'ВАШИ ВЛАДЕНИЯ':isAvail?'ЭКСПЕДИЦИЯ':'НЕИЗВЕДАННЫЕ ЗЕМЛИ')+'</div><h2>'+ (t?(t.type?defs[t.type].name:terrainNames[lands[i]]):'Туман войны')+'</h2><div class="coords">Участок '+(x+1)+' : '+(y+1)+'</div></div><button class="close" aria-label="Закрыть">×</button></div>';p.querySelector('.close').onclick=()=>{selected=null;dirty=true;updatePanel()};let desc=document.createElement('p');desc.className='muted';p.append(desc);
 if(!t){desc.textContent=isAvail?'Отправьте разведчиков. Что скрывается под туманом, неизвестно.':'Сначала исследуйте один из соседних участков.';if(isAvail)p.append(btn('Исследовать участок','Разведка и находки',revealCost(i),()=>explore(i),true));return;}
 let pic=document.createElement('canvas');pic.width=SIZE;pic.height=SIZE;pic.className='tilepic';let pc=pic.getContext('2d');pc.drawImage(landSprite(i),0,0);drawObjects(pc,i,t,0);p.append(pic);
 if(t.type){let def=defs[t.type];desc.textContent=def.desc;let stats=document.createElement('div');let mult=(1+(t.level-1)*.68)*(t.road?1.2:1);stats.innerHTML='<div class="row">Уровень <b>'+t.level+' / 10</b></div>'+Object.entries(def.out).map(([k,v])=>'<div class="row">'+names[k]+' <b>+'+(v*mult).toFixed(2)+'/с</b></div>').join('')+Object.entries(def.input||{}).map(([k,v])=>'<div class="row">Расход '+names[k].toLowerCase()+' <b>−'+(v*mult).toFixed(2)+'/с</b></div>').join('');if(t.type==='store')stats.innerHTML+='<div class="row">Вместимость <b>+'+(t.level*180)+'</b></div>';p.append(stats);if(t.level<10)p.append(btn('Улучшить','Уровень '+(t.level+1),upCost(t),()=>upgrade(i),true));else desc.textContent+=' Максимальный уровень.';
 }else{desc.textContent='Выберите, что построить на этой земле.';for(let k of Object.keys(defs)){let d=defs[k];if(d.allowed.includes(lands[i]))p.append(btn(d.name,d.desc,d.cost,()=>build(i,k)));}}
 if(!t.road&&lands[i]!=='water')p.append(btn('Провести дорогу','+20% к производству',{cash:45,wood:8},()=>road(i)));else if(t.road){let d=document.createElement('div');d.className='row';d.textContent='✓ Дорога проложена';p.append(d);}
}
$('resources').innerHTML=Object.keys(names).map(k=>'<div class="res"><div class="label">'+icons[k]+' '+names[k]+'</div><strong id="val_'+k+'"></strong><small id="rate_'+k+'"></small></div>').join('');
function hud(){for(let k of Object.keys(names)){$('val_'+k).textContent=fmt(S.r[k]);let rr=rate[k]||0,el=$('rate_'+k);el.textContent=(rr>=0?'+':'')+rr.toFixed(1)+'/с';el.classList.toggle('neg',rr<0);}$('miniLabel').textContent=count('explore')+' / '+(N*N)+' участков';let q=missions[S.mission];if(q){let a=count(q.kind),v=Math.min(a,q.target);$('quest').innerHTML='<div class="overline">ЗАДАНИЕ '+(S.mission+1)+' / '+missions.length+'</div><h3>'+q.title+'</h3><p>'+q.desc+'</p><div class="track"><i style="width:'+100*v/q.target+'%"></i></div><div class="row"><span>'+v+' / '+q.target+'</span><b>'+costText(q.reward)+'</b></div><button class="gold" '+(a<q.target?'disabled':'')+'>Получить награду</button>';$('quest').querySelector('button').onclick=claim;$('mobileQuest').textContent=(a>=q.target?'✓ Награда: ':'Задание: ')+q.title+' · '+v+'/'+q.target;$('mobileQuest').classList.toggle('gold',a>=q.target);}else{$('quest').innerHTML='<h3>Империя основана!</h3><p>Продолжайте исследовать долину.</p>';$('mobileQuest').textContent='Империя основана';}}
function ui(){hud();updatePanel();}
$('mobileQuest').onclick=()=>{let q=missions[S.mission];if(!q)return;if(count(q.kind)>=q.target)claim();else notify(q.desc+' · Награда '+costText(q.reward));};
const sprites=new Map(),fogSprites=new Map(),reveals=new Map();
function canvasTile(){let c=document.createElement('canvas');c.width=c.height=SIZE;return c}
function rect(g,x,y,w,h,c){g.fillStyle=c;g.fillRect(x,y,w,h)}
function poly(g,p,c){g.beginPath();g.moveTo(p[0],p[1]);for(let i=2;i<p.length;i+=2)g.lineTo(p[i],p[i+1]);g.closePath();g.fillStyle=c;g.fill()}
function ellipse(g,x,y,a,b,c){g.beginPath();g.ellipse(x,y,a,b,0,0,Math.PI*2);g.fillStyle=c;g.fill()}
function line(g,x,y,a,b,c,z=1){g.strokeStyle=c;g.lineWidth=z;g.beginPath();g.moveTo(x,y);g.lineTo(a,b);g.stroke()}
function tree(g,x,y,r,k){ellipse(g,x+r*.55,y+r*.7,r*1.1,r*.48,'#18241c60');rect(g,x-1,y,2,r*.65,'#64503a');ellipse(g,x,y-r*.25,r,r*.86,'#344e33');for(let j=0;j<5;j++){let a=j*1.8,b=r*(.25+hash(k,j)*.4);ellipse(g,x+Math.cos(a)*b,y-r*.35+Math.sin(a)*b,r*.58,r*.5,['#58754b','#486744','#6d8754','#3d5d3c'][j%4]);}ellipse(g,x-r*.22,y-r*.65,r*.37,r*.25,'#88a16b70')}
function building(g,x,y,w,h,roof,wall,level=1){poly(g,[x+7,y+8,x+w+21,y+8,x+w+21,y+h+17,x+15,y+h+17],'#1b241d55');rect(g,x,y,w,h,wall);poly(g,[x+w,y,x+w+8,y-7,x+w+8,y+h-7,x+w,y+h],'#73634d');poly(g,[x-4,y+2,x+w+12,y-5,x+w*.55,y-24],roof);poly(g,[x-4,y+2,x+w*.55,y-24,x+w*.55,y-16,x+4,y+7],'#b4a07b');for(let j=0;j<4;j++)line(g,x+3+j*w/4,y+1-j*.7,x+w*.55,y-23,'#302b2525',1);for(let i=0;i<Math.floor(w/11);i++){rect(g,x+4+i*11,y+7,5,7,'#3f514d');rect(g,x+5+i*11,y+8,3,4,'#e4c982');}rect(g,x+w*.52,y+h-12,9,12,'#584838');rect(g,x+w*.76,y-14,6,12,'#746354');rect(g,x+w*.74,y-16,9,3,'#b1a08a');}
function landSprite(i){if(sprites.has(i))return sprites.get(i);let c=canvasTile(),g=c.getContext('2d'),[x,y]=xy(i),t=lands[i],p=g.createImageData(SIZE,SIZE),d=p.data;
 let colors={field:[119,130,80],forest:[71,99,66],hill:[132,125,105],water:[54,104,112],village:[141,132,91]},base=colors[t];
 for(let py=0;py<SIZE;py++)for(let px=0;px<SIZE;px++){let z=(py*SIZE+px)*4,wx=x+px/SIZE,wy=y+py/SIZE;let a=(noise(wx*3.2,wy*3.2,20)-.5)*31+(hash(px+x*SIZE,py+y*SIZE,21)-.5)*17; if(t==='water')a+=Math.sin(wy*42+Math.sin(wx*8)*3)*5; d[z]=base[0]+a;d[z+1]=base[1]+a;d[z+2]=base[2]+a*.7;d[z+3]=255;}
 g.putImageData(p,0,0);
 if(t==='forest'){for(let j=0;j<29;j++)tree(g,6+hash(i,j,1)*116,8+hash(i,j,2)*113,6+hash(i,j,3)*10,i+j);}
 else if(t==='hill'){for(let j=0;j<17;j++){let xx=hash(i,j,4)*128,yy=hash(i,j,5)*128,r=5+hash(i,j,6)*17;poly(g,[xx-r,yy+5,xx-r*.45,yy-r,xx+r*.3,yy-r*.75,xx+r,yy+6],'#98927d');poly(g,[xx-r*.45,yy-r,xx+r*.3,yy-r*.75,xx+r,yy+6,xx,yy+2],'#6b6e61');line(g,xx-r,yy+5,xx-r*.45,yy-r,'#b6ad91',2);}}
 else if(t==='water'){for(let j=0;j<22;j++){let xx=hash(i,j,5)*128,yy=hash(i,j,6)*128;line(g,xx,yy,xx+5+hash(i,j,7)*17,yy-1,'#a2c6bd35',1);}}
 else{for(let j=0;j<32;j++){let xx=hash(i,j,8)*128,yy=hash(i,j,9)*128;line(g,xx,yy,xx-2,yy-4,'#c7c59470',1);line(g,xx,yy,xx+2,yy-3,'#72854e',1);}if(t==='village'){rect(g,25,48,78,43,'#a59a7d');for(let j=0;j<7;j++)rect(g,29+j*10,50,6,30,'#706954');poly(g,[22,48,62,20,108,48],'#88715b');poly(g,[56,24,78,39,66,50,50,43],'#544f42');}}
 if(sprites.size>340)sprites.delete(sprites.keys().next().value);sprites.set(i,c);return c;
}
function drawObjects(g,i,t,time){let k=t.type;
 if(t.road){let dirs=neighbors(i).filter(n=>S.tiles[n]&&S.tiles[n].road);if(!dirs.length)dirs=neighbors(i).filter(n=>xy(n)[1]===xy(i)[1]);for(let n of dirs){let [x,y]=xy(i),[a,b]=xy(n);let tx=64+(a-x)*64,ty=64+(b-y)*64;line(g,64,64,tx,ty,'#74664f',19);line(g,64,64,tx,ty,'#c1aa7d',14);line(g,64,64,tx,ty,'#b7a074',2);}}
 if(!k)return;
 if(k==='farm'||k==='hop'){rect(g,13,16,102,96,k==='farm'?'#9b864e':'#64784a');for(let j=0;j<11;j++){let yy=22+j*8;line(g,17,yy,111,yy,k==='farm'?'#615b3c':'#46573d',3);for(let x=21;x<111;x+=8){let bend=Math.sin(time*1.3+x*.1+j)*1.5;line(g,x,yy,x+bend,yy-6,k==='farm'?'#d9b567':'#9db66b',2);if(k==='hop')ellipse(g,x+bend,yy-4,2.4,2.8,'#b4c485');}}}
 else if(k==='brewery'){rect(g,16,57,99,55,'#a6a18b');building(g,20,43,69,46,'#59645e','#c5b99d',t.level);for(let j=0;j<3;j++){let x=96-j*13;ellipse(g,x+4,102,10,5,'#38463f55');rect(g,x-7,75,14,24,'#888f83');ellipse(g,x,75,7,4,'#d7dace');ellipse(g,x,99,7,3,'#757d73');line(g,x-3,78,x-3,95,'#c6cbbd',2);}rect(g,78,24,9,26,'#786e5c');ellipse(g,82,24,5,2,'#b4b1a0');if(time)for(let j=0;j<3;j++){let f=(time*.24+j*.33)%1;ellipse(g,82+f*10,23-f*20,3+f*5,2+f*4,'rgba(221,226,217,'+(1-f)*.32+')');}}
 else if(k==='tavern'){building(g,23,49,80,48,'#87543d','#ddc5a0',t.level);rect(g,47,59,32,12,'#543c2b');g.font='bold 8px Arial';g.fillStyle='#ffe2a1';g.textAlign='center';g.fillText('BAR',63,68);for(let j=0;j<3;j++){ellipse(g,31+j*12,105,6,8,'#8e653d');line(g,25+j*12,104,37+j*12,104,'#514b40',2);}}
 else if(k==='well'||k==='dock'){ellipse(g,64,71,30,18,'#454e45');ellipse(g,64,65,27,19,'#b9b6a2');ellipse(g,64,65,20,13,'#406d72');rect(g,39,39,4,30,'#765c40');rect(g,86,39,4,30,'#765c40');poly(g,[32,43,65,19,97,43],'#866147');line(g,37,43,93,43,'#c2a475',3);}
 else if(k==='lumber'){rect(g,11,45,106,65,'#9b8a67');building(g,16,45,51,39,'#6f5946','#b6a080',t.level);for(let j=0;j<4;j++){rect(g,74,63+j*10,34,8,'#966f45');ellipse(g,108,67+j*10,4,4,'#d3ae79');ellipse(g,108,67+j*10,2,2,'#9d754a');}}
 else if(k==='store'){building(g,15,45,95,53,'#646d66','#b4b4a6',t.level);rect(g,43,66,40,31,'#646657');for(let j=0;j<5;j++)line(g,45,68+j*5,80,68+j*5,'#93998a',2);}
 if(t.level>1){rect(g,91,5,32,17,'#20352ce0');g.fillStyle='#f6d69d';g.font='bold 11px Arial';g.textAlign='center';g.fillText('Ур.'+t.level,107,17);}
}
function fogSprite(i,front){let key=front?i%17:17+i%17;if(fogSprites.has(key))return fogSprites.get(key);let c=canvasTile(),g=c.getContext('2d'),p=g.createImageData(SIZE,SIZE);for(let y=0;y<SIZE;y++)for(let x=0;x<SIZE;x++){let v=noise(x/26,y/26,key)*19+noise(x/8,y/8,key+15)*8;let z=(y*SIZE+x)*4;p.data[z]=(front?31:17)+v;p.data[z+1]=(front?43:25)+v;p.data[z+2]=(front?39:25)+v;p.data[z+3]=255;}g.putImageData(p,0,0);fogSprites.set(key,c);return c;}
function screen(i){let [x,y]=xy(i);return [(x-cx)*zoom+w/2,(y-cy)*zoom+h/2]}
function pick(x,y){let a=Math.floor(cx+(x-w/2)/zoom),b=Math.floor(cy+(y-h/2)/zoom);return a>=0&&a<N&&b>=0&&b<N?id(a,b):null;}
function resize(){w=map.clientWidth||innerWidth;h=map.clientHeight||innerHeight;dpr=Math.min(devicePixelRatio||1,2);map.width=Math.round(w*dpr);map.height=Math.round(h*dpr);dirty=true;}
function clampCam(){cx=clamp(cx,.5,N-.5);cy=clamp(cy,.5,N-.5);}
function draw(){
 ctx.setTransform(dpr,0,0,dpr,0,0);ctx.fillStyle='#121f1d';ctx.fillRect(0,0,w,h);
 let left=Math.max(0,Math.floor(cx-w/2/zoom)),right=Math.min(N-1,Math.ceil(cx+w/2/zoom)),top=Math.max(0,Math.floor(cy-h/2/zoom)),bottom=Math.min(N-1,Math.ceil(cy+h/2/zoom));
 let now=performance.now(),seconds=now/1000;
 for(let y=top;y<=bottom;y++)for(let x=left;x<=right;x++){let i=id(x,y),[sx,sy]=screen(i),t=S.tiles[i],fr=available(i);
  if(t){ctx.drawImage(landSprite(i),sx,sy,zoom+.4,zoom+.4);ctx.save();ctx.translate(sx,sy);ctx.scale(zoom/SIZE,zoom/SIZE);drawObjects(ctx,i,t,seconds);ctx.restore();ctx.strokeStyle='#20332630';ctx.lineWidth=.6;ctx.strokeRect(sx,sy,zoom,zoom);}
  else{ctx.drawImage(fogSprite(i,fr),sx,sy,zoom+.3,zoom+.3);ctx.strokeStyle=fr?'#b8b07b50':'#00000012';ctx.lineWidth=fr?1.2:.5;ctx.strokeRect(sx+.7,sy+.7,zoom-1.4,zoom-1.4);
   if(fr&&zoom>=48){ctx.fillStyle='#cbbd88b0';ctx.font='500 '+Math.min(21,zoom*.24)+'px system-ui';ctx.textAlign='center';ctx.fillText('＋',sx+zoom/2,sy+zoom*.48);ctx.font='600 '+Math.min(12,zoom*.14)+'px system-ui';ctx.fillText('◈ '+revealCost(i).cash,sx+zoom/2,sy+zoom*.73);}
  }
  if(reveals.has(i)){let f=(now-reveals.get(i))/700;if(f>=1)reveals.delete(i);else{ctx.fillStyle='rgba(236,215,151,'+(1-f)*.5+')';ctx.fillRect(sx,sy,zoom,zoom);}}
  if(selected===i){ctx.strokeStyle='#ffe1a0';ctx.lineWidth=3;ctx.strokeRect(sx+1.5,sy+1.5,zoom-3,zoom-3);}
 }
 // drifting soft mist, restricted to unexplored territory
 for(let j=0;j<18;j++){let x=(Math.sin(j*13.4+seconds*.035)*.5+.5)*w,y=(Math.cos(j*7.7+seconds*.024)*.5+.5)*h,ii=pick(x,y);if(ii===null||S.tiles[ii]||available(ii))continue;let r=45+hash(j,3)*90,gr=ctx.createRadialGradient(x,y,0,x,y,r);gr.addColorStop(0,'#a5b3a010');gr.addColorStop(1,'#a5b3a000');ctx.fillStyle=gr;ctx.fillRect(x-r,y-r,r*2,r*2);}
 let shade=ctx.createRadialGradient(w/2,h/2,Math.min(w,h)*.35,w/2,h/2,Math.max(w,h)*.75);shade.addColorStop(0,'#00000000');shade.addColorStop(1,'#0b151b55');ctx.fillStyle=shade;ctx.fillRect(0,0,w,h);
 mc.fillStyle='#172522';mc.fillRect(0,0,144,144);for(let k of Object.keys(S.tiles)){let i=+k,[x,y]=xy(i);mc.fillStyle=({field:'#a0a56b',forest:'#5a8657',water:'#5d9fa8',hill:'#a59f91',village:'#bcb17d'})[lands[i]];mc.fillRect(x*3,y*3,3,3);}mc.strokeStyle='#f0d5a5';mc.lineWidth=.8;mc.strokeRect((cx-w/zoom/2)*3,(cy-h/zoom/2)*3,w/zoom*3,h/zoom*3);
}
function tick(t){if(dirty||t-lastPaint>70){draw();lastPaint=t;dirty=false;}requestAnimationFrame(tick);}
function focus(i){selected=i;dirty=true;updatePanel();}
function scaleAt(f,x=w/2,y=h/2){let z=clamp(zoom*f,25,155);cx+=(x-w/2)*(1/zoom-1/z);cy+=(y-h/2)*(1/zoom-1/z);zoom=z;clampCam();dirty=true;}
map.addEventListener('wheel',e=>{e.preventDefault();scaleAt(Math.exp(-e.deltaY*.0012),e.clientX,e.clientY)},{passive:false});
let drag=null,touches=new Map(),moved=false,pinch=null;
function touchStart(e){e.preventDefault();for(let t of e.changedTouches)touches.set(t.identifier,{x:t.clientX,y:t.clientY});if(touches.size===1){let t=[...touches.values()][0];drag={x:t.x,y:t.y,sx:t.x,sy:t.y};moved=false;pinch=null;}else if(touches.size>=2){let [a,b]=[...touches.values()];pinch={d:Math.max(1,Math.hypot(a.x-b.x,a.y-b.y)),x:(a.x+b.x)/2,y:(a.y+b.y)/2};moved=true;}}
function moveOne(x,y){if(!drag)return;if(Math.hypot(x-drag.sx,y-drag.sy)>5)moved=true;if(moved){cx-=(x-drag.x)/zoom;cy-=(y-drag.y)/zoom;clampCam();dirty=true;}drag.x=x;drag.y=y;}
function touchMove(e){e.preventDefault();for(let t of e.changedTouches)if(touches.has(t.identifier))touches.set(t.identifier,{x:t.clientX,y:t.clientY});if(touches.size>=2&&pinch){let [a,b]=[...touches.values()],d=Math.max(1,Math.hypot(a.x-b.x,a.y-b.y)),x=(a.x+b.x)/2,y=(a.y+b.y)/2;cx-=(x-pinch.x)/zoom;cy-=(y-pinch.y)/zoom;scaleAt(d/pinch.d,x,y);pinch={d,x,y};}else if(touches.size===1){let t=[...touches.values()][0];moveOne(t.x,t.y);}}
function touchEnd(e){e.preventDefault();for(let t of e.changedTouches)touches.delete(t.identifier);if(!touches.size){if(!moved&&e.type!=='touchcancel'&&drag){let i=pick(drag.x,drag.y);if(i!==null)focus(i);}drag=null;pinch=null;}else if(touches.size===1){let t=[...touches.values()][0];drag={x:t.x,y:t.y,sx:t.x,sy:t.y};pinch=null;moved=true;}}
map.addEventListener('touchstart',touchStart,{passive:false});map.addEventListener('touchmove',touchMove,{passive:false});map.addEventListener('touchend',touchEnd,{passive:false});map.addEventListener('touchcancel',touchEnd,{passive:false});
map.addEventListener('pointerdown',e=>{if(e.pointerType==='touch'||e.button!==0)return;e.preventDefault();drag={x:e.clientX,y:e.clientY,sx:e.clientX,sy:e.clientY};moved=false;map.classList.add('drag');try{map.setPointerCapture(e.pointerId)}catch(ex){}});
map.addEventListener('pointermove',e=>{if(e.pointerType!=='touch'&&drag)moveOne(e.clientX,e.clientY)});
function endMouse(e){if(e.pointerType==='touch')return;if(drag&&!moved&&e.type==='pointerup'){let i=pick(e.clientX,e.clientY);if(i!==null)focus(i);}drag=null;map.classList.remove('drag');}
['pointerup','pointercancel','lostpointercapture'].forEach(ev=>map.addEventListener(ev,endMouse));
['contextmenu','selectstart','dragstart','gesturestart','gesturechange'].forEach(ev=>map.addEventListener(ev,e=>e.preventDefault(),{passive:false}));
mini.onclick=e=>{let r=mini.getBoundingClientRect();cx=clamp((e.clientX-r.left)/r.width*N,.5,N-.5);cy=clamp((e.clientY-r.top)/r.height*N,.5,N-.5);dirty=true};
$('plus').onclick=()=>scaleAt(1.25);$('minus').onclick=()=>scaleAt(.8);$('home').onclick=()=>{cx=cy=C+.5;zoom=86;dirty=true};
$('full').onclick=()=>{try{if(document.fullscreenElement){document.exitFullscreen();return;}let f=document.documentElement.requestFullscreen||document.documentElement.webkitRequestFullscreen;if(f){let p=f.call(document.documentElement);if(p&&p.catch)p.catch(()=>notify('На iPhone: Поделиться → На экран Домой.'));}else notify('На iPhone: Поделиться → На экран Домой.');}catch(e){notify('Полноэкранный режим ограничен браузером.');}};
$('help').onclick=()=>{$('intro').hidden=false;$('begin').textContent='Продолжить';$('reset').hidden=false};
$('begin').onclick=()=>{S.started=true;save();$('intro').hidden=true;notify('Выберите соседний участок со знаком +');};
$('reset').onclick=()=>{if(confirm('Удалить сохранение этой игры и начать заново?')){S=fresh();S.started=true;selected=null;cx=cy=C+.5;zoom=86;reveals.clear();save();ui();dirty=true;$('intro').hidden=true;}};
if(S.started)$('intro').hidden=true;else $('begin').textContent='Начать развитие';
window.addEventListener('resize',resize);window.addEventListener('pagehide',save);document.addEventListener('visibilitychange',()=>{if(document.hidden)save();});
let simTime=Date.now(),saveTime=simTime;
setInterval(()=>{let now=Date.now(),dt=Math.min(4*3600,Math.max(0,(now-simTime)/1000));simTime=now;if(S.started){for(let left=dt;left>0;left-=10)calc(Math.min(left,10),true);rate=calc(1,false);hud();if(selected!==null){$('panel').querySelectorAll('button[data-cost]').forEach(b=>b.disabled=!can(JSON.parse(b.dataset.cost)));}if(now-saveTime>5000){save();saveTime=now;}}},1000);
resize();ui();requestAnimationFrame(tick);
})();
</script></body></html>