'use strict';
// Kept independent of the browser so eligibility and error states can be tested.
function pushUiPresentation({signedIn,state,loading,loadError,busy,ios,standalone,supported,permission}) {
    const visible=!!signedIn;
    if(!visible)return {visible,canToggle:false,hint:''};
    if(loadError)return {visible,canToggle:false,hint:loadError};
    if(loading&&!state)return {visible,canToggle:false,hint:'Загрузка уведомлений…'};
    if(!state?.enabled)return {visible,canToggle:false,hint:'Система уведомлений отключена администратором.'};
    if(ios&&!standalone)return {visible,canToggle:false,hint:'На iPhone/iPad откройте меню «Поделиться» и выберите «На экран Домой», затем откройте сайт оттуда.'};
    if(state.subscribed)return {visible,canToggle:false,hint:permission==='denied'?'Уведомления заблокированы в настройках устройства.':''};
    if(!supported)return {visible,canToggle:false,hint:'Этот браузер не поддерживает Web Push. Сообщения доступны здесь.'};
    if(permission==='denied')return {visible,canToggle:false,hint:'Уведомления заблокированы в настройках устройства.'};
    if(!state.publicKey)return {visible,canToggle:false,hint:'Push пока не настроен.'};
    return {visible,canToggle:!busy,hint:'Получайте сообщения даже при закрытом сайте.'};
}
function pushItemType(item) {
    switch(item.link){
        case 'cabinet.php?tab=loyalty':return ['bonus','wallet'];
        case 'cabinet.php?tab=receipts':return ['receipt','receipt'];
        case 'cabinet.php?tab=promos':return ['gift','gift'];
        case 'cabinet.php?tab=gold':return ['gold','coins'];
        case 'cabinet.php?tab=team':return ['team','users'];
        default:return ['general','bell'];
    }
}
function pushDate(value){return new Date(String(value).replace(' ','T')+'Z');}
function pushVisibleItems(items,now=Date.now()){
    return items.filter(item=>!item.read_at||now-pushDate(item.read_at).getTime()<86400000);
}
function pushCompareIds(a,b){
    a=String(a);b=String(b);
    return a.length-b.length||(a>b?1:a<b?-1:0);
}
function pushMergeItems(a,b){
    const map=new Map(a.map(x=>[String(x.id),x]));
    for(const x of b)map.set(String(x.id),x);
    return [...map.values()].sort((x,y)=>pushCompareIds(y.id,x.id));
}
function pushTime(value,now=Date.now()){
    const date=pushDate(value),minutes=Math.max(0,Math.floor((now-date.getTime())/60000));
    if(!Number.isFinite(minutes))return '';
    if(minutes<1)return 'Только что';
    if(minutes<60)return minutes+' мин. назад';
    if(minutes<1440)return Math.floor(minutes/60)+' ч. назад';
    return date.toLocaleDateString('ru-RU',{day:'numeric',month:'short'})+' · '+date.toLocaleTimeString('ru-RU',{hour:'2-digit',minute:'2-digit'});
}
if(typeof module!=='undefined'&&module.exports)module.exports={pushUiPresentation,pushItemType,pushVisibleItems,pushMergeItems,pushTime};
if(typeof document!=='undefined')(()=>{
    const bell=document.querySelector('[data-push-bell]');
    if(!bell)return;
    const badge=bell.querySelector('.pv-push-badge');
    const serverSignedIn=!bell.hidden;
    let signedIn=serverSignedIn,loading=true,loadError='',actionError='';
    let state=null,items=[],nextCursor=null,busy=false,loadingMore=false,moreError='',refreshId=0,clockOffset=0,refreshing=false;
    const dialog=document.createElement('dialog');
    dialog.className='pv-push-dialog';dialog.setAttribute('aria-labelledby','pv-push-title');
    dialog.innerHTML='<div class="pv-push-handle" aria-hidden="true"></div><header class="pv-push-heading"><div class="pv-push-heading-icon"><i class="fa-solid fa-bell" aria-hidden="true"></i></div><div class="pv-push-heading-copy"><h2 id="pv-push-title">Уведомления</h2><span class="pv-push-count" hidden></span></div><button type="button" class="pv-push-close" data-close aria-label="Закрыть"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header><div class="pv-push-settings" hidden><div class="pv-push-hint" aria-live="polite"></div><button type="button" class="pv-push-enable" data-sub hidden><i class="fa-solid fa-bell" aria-hidden="true"></i> Включить уведомления</button></div><div class="pv-push-toolbar"><span>Входящие</span><button type="button" data-read hidden>Прочитать все</button></div><div class="pv-push-scroll" tabindex="0" aria-label="Список уведомлений"><div class="pv-push-list"></div><div class="pv-push-tail" aria-live="polite"></div></div>';
    document.body.append(dialog);
    const q=s=>dialog.querySelector(s);
    const hint=q('.pv-push-hint'),settings=q('.pv-push-settings'),list=q('.pv-push-list'),scroll=q('.pv-push-scroll'),tail=q('.pv-push-tail'),sub=q('[data-sub]'),markAll=q('[data-read]'),count=q('.pv-push-count'),toolbar=q('.pv-push-toolbar');
    const allowedLinks=new Set(['cabinet.php?tab=loyalty','cabinet.php?tab=promos','cabinet.php?tab=receipts','cabinet.php?tab=team','cabinet.php?tab=gold','index.php']);
    const api='index.php?api=webpush';
    async function request(data,before=null){
        const options={credentials:'same-origin',cache:'no-store'};
        if(data){options.method='POST';options.headers={'Content-Type':'application/json','X-PV-CSRF':state?.csrf||''};options.body=JSON.stringify(data);}
        const r=await fetch(api+(before?'&before='+encodeURIComponent(before):''),options);
        let result;try{result=await r.json();}catch(_){}
        if(!r.ok||!result?.success){const err=new Error(result?.message||('Уведомления недоступны (HTTP '+r.status+').'));err.status=r.status;throw err;}
        return result;
    }
    function supported(){return window.isSecureContext&&'serviceWorker' in navigator&&'PushManager' in window&&'Notification' in window;}
    function ios(){return /iPhone|iPad|iPod/.test(navigator.userAgent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1);}
    function standalone(){return matchMedia('(display-mode: standalone)').matches||navigator.standalone===true;}
    function now(){return Date.now()+clockOffset;}
    function setMetadata(result){state=result;const t=pushDate(result.serverNow).getTime();if(Number.isFinite(t))clockOffset=t-Date.now();}
    function firstPage(result,preserve){
        const fresh=result.items||[];
        if(!result.enabled){items=[];nextCursor=null;return;}
        const last=fresh[fresh.length-1];
        // Preserve the already loaded tail only when it overlaps the refreshed page.
        // On a very large burst, reset the cursor rather than leave an unseen gap.
        const overlap=last&&items.some(x=>String(x.id)===String(last.id));
        if(preserve&&result.more&&overlap&&items.length>fresh.length){
            const older=items.filter(x=>pushCompareIds(x.id,last.id)<0);
            items=pushMergeItems(older,fresh);
        }else{items=fresh;nextCursor=result.nextCursor||null;}
    }
    function emptyState(icon,title,text){
        const el=document.createElement('div');el.className='pv-push-empty';
        const i=document.createElement('i');i.className='fa-solid fa-'+icon;i.setAttribute('aria-hidden','true');
        const strong=document.createElement('strong');strong.textContent=title;
        const p=document.createElement('p');p.textContent=text;
        el.append(i,strong,p);return el;
    }
    function dateGroup(value){
        const d=pushDate(value),today=new Date(now()),yesterday=new Date(today);
        yesterday.setDate(yesterday.getDate()-1);
        if(d.toDateString()===today.toDateString())return 'Сегодня';
        if(d.toDateString()===yesterday.toDateString())return 'Вчера';
        return 'Ранее';
    }
    function renderItem(item){
        const linked=allowedLinks.has(item.link),unread=!item.read_at,interactive=linked||unread;
        const box=document.createElement(interactive?'button':'article');
        if(interactive)box.type='button';
        box.className='pv-push-item'+(unread?' unread':' read');
        box.dataset.id=String(item.id);
        const [type,icon]=pushItemType(item);
        const symbol=document.createElement('span');symbol.className='pv-push-symbol pv-push-'+type;
        const i=document.createElement('i');i.className='fa-solid fa-'+icon;i.setAttribute('aria-hidden','true');symbol.append(i);
        const copy=document.createElement('span');copy.className='pv-push-copy';
        const title=document.createElement('strong');title.textContent=item.title;
        const body=document.createElement('span');body.className='pv-push-message';body.textContent=item.body;
        const date=document.createElement('small');date.textContent=pushTime(item.scheduled_at,now())+(linked?' · Открыть':'');
        copy.append(title,body,date);box.append(symbol,copy);
        if(unread){const dot=document.createElement('span');dot.className='pv-push-dot';dot.setAttribute('aria-label','Непрочитано');box.append(dot);}
        else if(linked){const chevron=document.createElement('i');chevron.className='fa-solid fa-chevron-right pv-push-chevron';chevron.setAttribute('aria-hidden','true');box.append(chevron);}
        if(interactive){box.disabled=busy;box.onclick=async()=>{
            if(busy)return;
            if(linked){await mutate({action:'read',id:String(item.id),clicked:true});location.href=item.link;}
            else await mutate({action:'read',id:String(item.id)});
        };}
        return box;
    }
    function draw(preserve=true){
        const status=pushUiPresentation({signedIn,state,loading,loadError,busy,ios:ios(),standalone:standalone(),supported:supported(),permission:window.Notification?.permission});
        bell.hidden=!status.visible;badge.hidden=!state?.unread;badge.textContent=state?.unread>99?'99+':String(state?.unread||0);
        count.hidden=!state?.unread;count.textContent=state?.unread?String(state.unread)+(state.unread%10===1&&state.unread%100!==11?' новое':' новых'):'';
        const showEnable=!!state?.enabled&&!state.subscribed&&(status.canToggle||busy&&supported()&&(!ios()||standalone())&&!!state.publicKey&&window.Notification?.permission!=='denied');
        sub.hidden=!showEnable;sub.disabled=!status.canToggle||busy;
        hint.textContent=actionError||status.hint;settings.hidden=!hint.textContent&&sub.hidden;
        markAll.hidden=!state?.unread;markAll.disabled=busy||!state?.enabled;
        toolbar.hidden=!state?.enabled;
        const oldTop=scroll.scrollTop;
        const anchor=preserve&&oldTop>5?[...list.querySelectorAll('[data-id]')].find(el=>el.getBoundingClientRect().bottom>=scroll.getBoundingClientRect().top):null;
        const anchorId=anchor?.dataset.id,anchorTop=anchor?.getBoundingClientRect().top;
        list.replaceChildren();tail.replaceChildren();
        if(!status.visible){if(dialog.open)dialog.close();return;}
        if(!state?.enabled){if(loading)list.append(emptyState('bell','Загрузка',''));return;}
        items=pushVisibleItems(items,now());
        let group='';
        for(const item of items){
            const label=dateGroup(item.scheduled_at);
            if(label!==group){group=label;const h=document.createElement('div');h.className='pv-push-date';h.textContent=label;list.append(h);}
            list.append(renderItem(item));
        }
        if(!items.length&&!nextCursor)list.append(emptyState('bell-slash','Пока нет уведомлений','Здесь появятся ваши новые сообщения.'));
        if(moreError){const retry=document.createElement('button');retry.type='button';retry.className='pv-push-retry';retry.textContent='Повторить загрузку';retry.onclick=()=>loadMore(true);tail.append(retry);}
        else if(loadingMore){tail.textContent='Загрузка…';}
        else if(!nextCursor&&items.length){tail.textContent='Больше уведомлений нет';}
        if(anchorId){const replacement=[...list.querySelectorAll('[data-id]')].find(el=>el.dataset.id===anchorId);if(replacement)scroll.scrollTop+=replacement.getBoundingClientRect().top-anchorTop;else scroll.scrollTop=oldTop;}
        else if(!preserve)scroll.scrollTop=0;
        if(dialog.open&&!moreError)requestAnimationFrame(maybeLoadMore);
    }
    function failure(e){state=null;items=[];nextCursor=null;loadError=e.message||'Не удалось загрузить уведомления.';if(e.status===401){signedIn=serverSignedIn;loadError='Не удалось подтвердить вход. Обновите страницу или войдите заново.';}}
    async function refresh(preserve=false){
        if(refreshing||loadingMore)return;
        refreshing=true;const id=++refreshId;
        try{const result=await request();if(id!==refreshId)return;setMetadata(result);signedIn=true;loadError='';moreError='';firstPage(result,preserve);}
        catch(e){if(id===refreshId)failure(e);}
        finally{refreshing=false;if(id===refreshId){loading=false;draw(preserve);}}
    }
    async function loadMore(retry=false){
        if(!dialog.open||!state?.enabled||!nextCursor||busy||refreshing||loadingMore||(moreError&&!retry))return;
        loadingMore=true;moreError='';tail.textContent='Загрузка…';
        const cursor=nextCursor,id=refreshId;
        try{
            const result=await request(null,cursor);
            if(id!==refreshId)return;
            setMetadata(result);
            if(!result.enabled){items=[];nextCursor=null;}
            else {items=pushMergeItems(items,result.items||[]);nextCursor=result.nextCursor&&result.nextCursor!==cursor?result.nextCursor:null;}
        }catch(e){if(id===refreshId){if(e.status===401)failure(e);else moreError=e.message||'Не удалось загрузить сообщения.';}}
        finally{loadingMore=false;if(id===refreshId||!busy&&dialog.open)draw();}
    }
    function maybeLoadMore(){if(scroll.scrollHeight-scroll.scrollTop-scroll.clientHeight<140)loadMore();}
    async function mutate(data){
        if(busy||!state?.enabled)return;
        busy=true;actionError='';++refreshId;draw();
        try{
            const result=await request(data);
            setMetadata(result);
            if(result.enabled){
                const readAt=result.serverNow||new Date().toISOString().slice(0,19).replace('T',' ');
                for(const item of items)if(!item.read_at&&(data.action==='read_all'||(data.action==='read'&&String(item.id)===String(data.id))))item.read_at=readAt;
            }
            firstPage(result,true);loadError='';
        }catch(e){actionError=e.message||'Не удалось выполнить действие.';if(e.status===401)failure(e);}
        finally{busy=false;draw();}
    }
    function keyBytes(key){const s=atob(key.replace(/-/g,'+').replace(/_/g,'/').padEnd(Math.ceil(key.length/4)*4,'='));return Uint8Array.from(s,c=>c.charCodeAt(0));}
    sub.onclick=async()=>{
        if(busy||!state?.enabled||state.subscribed||sub.disabled||sub.hidden)return;
        busy=true;actionError='';++refreshId;draw();
        try{
            if(await Notification.requestPermission()!=='granted')throw new Error('Разрешите уведомления в настройках.');
            const registered=await navigator.serviceWorker.register('push-sw.js',{scope:'./'});
            const reg=registered.active?registered:await Promise.race([navigator.serviceWorker.ready,new Promise((_,reject)=>setTimeout(()=>reject(new Error('Не удалось запустить службу уведомлений. Попробуйте ещё раз.')),12000))]);
            let current=await reg.pushManager.getSubscription();
            if(current)await current.unsubscribe();
            current=await reg.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:keyBytes(state.publicKey)});
            try{const result=await request({action:'subscribe',...current.toJSON()});setMetadata(result);firstPage(result,true);}catch(e){await current.unsubscribe();throw e;}
            // The new HttpOnly device cookie is available only on the next request.
            if(state?.enabled)state.subscribed=true;
            const fresh=await request();setMetadata(fresh);firstPage(fresh,true);
        }catch(e){actionError=e.message||'Не удалось подключить push.';}finally{busy=false;draw();}
    };
    bell.onclick=()=>{if(!dialog.open){dialog.showModal();bell.setAttribute('aria-expanded','true');scroll.scrollTop=0;}actionError='';draw(false);if(!busy)refresh(false);};
    q('[data-close]').onclick=()=>dialog.close();
    dialog.addEventListener('close',()=>{bell.setAttribute('aria-expanded','false');bell.focus({preventScroll:true});});
    dialog.addEventListener('click',e=>{if(e.target===dialog){const r=dialog.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)dialog.close();}});
    markAll.onclick=()=>mutate({action:'read_all'});
    scroll.addEventListener('scroll',maybeLoadMore,{passive:true});
    draw(false);
    refresh().then(async()=>{
        const id=new URL(location.href).searchParams.get('push_open');
        if(state?.enabled&&id&&/^\d+$/.test(id)){if(!dialog.open){dialog.showModal();bell.setAttribute('aria-expanded','true');}await mutate({action:'read',id,clicked:true});const u=new URL(location.href);u.searchParams.delete('push_open');history.replaceState(null,'',u);}
    });
    setInterval(()=>{if(!document.hidden&&!busy)refresh(dialog.open);},45000);
    window.addEventListener('focus',()=>{if(!busy)refresh(dialog.open);});
})();
