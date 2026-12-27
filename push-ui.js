'use strict';
// Kept independent of the browser so eligibility and error states can be tested.
function pushUiPresentation({signedIn,state,loading,loadError,busy,ios,standalone,supported,permission}) {
    const visible=!!signedIn;
    if(!visible)return {visible,canToggle:false,hint:''};
    if(loadError)return {visible,canToggle:false,hint:loadError};
    if(loading&&!state)return {visible,canToggle:false,hint:'Загрузка уведомлений…'};
    if(!state?.enabled)return {visible,canToggle:false,hint:'Система уведомлений отключена администратором.'};
    if(ios&&!standalone)return {visible,canToggle:false,hint:'На iPhone/iPad откройте меню «Поделиться» и выберите «На экран Домой», затем откройте сайт оттуда.'};
    if(state.subscribed)return {visible,canToggle:!busy,hint:permission==='denied'?'Уведомления заблокированы в настройках устройства.':'Push подключён на этом устройстве.'};
    if(!supported)return {visible,canToggle:false,hint:'Этот браузер не поддерживает Web Push. Сообщения доступны здесь.'};
    if(permission==='denied')return {visible,canToggle:false,hint:'Уведомления заблокированы в настройках устройства.'};
    if(!state.publicKey)return {visible,canToggle:false,hint:'Push пока не настроен.'};
    return {visible,canToggle:!busy,hint:'Получайте сообщения даже при закрытом сайте.'};
}
if(typeof module!=='undefined'&&module.exports)module.exports={pushUiPresentation};
if(typeof document!=='undefined')(()=>{
    const bell = document.querySelector('[data-push-bell]');
    if (!bell) return;
    const badge=bell.querySelector('.pv-push-badge');
    const serverSignedIn=!bell.hidden;
    let signedIn=serverSignedIn, loadError='', loading=true;
    const dialog=document.createElement('dialog');dialog.className='pv-push-dialog';
    dialog.innerHTML='<header><h2>Уведомления</h2><button type="button" data-close aria-label="Закрыть">✕</button></header><p class="pv-push-hint" aria-live="polite"></p><div class="pv-push-actions"><button type="button" data-sub>Включить push</button><button type="button" data-read>Прочитать все</button></div><div class="pv-push-list"></div><div class="pv-push-actions"><button type="button" data-prev>Назад</button><button type="button" data-next>Ещё</button></div>';
    document.body.append(dialog);
    const hint=dialog.querySelector('.pv-push-hint'), list=dialog.querySelector('.pv-push-list'), sub=dialog.querySelector('[data-sub]');
    const prev=dialog.querySelector('[data-prev]'),next=dialog.querySelector('[data-next]');
    const allowedLinks=new Set(['cabinet.php?tab=loyalty','cabinet.php?tab=promos','cabinet.php?tab=receipts','cabinet.php?tab=team','cabinet.php?tab=gold','index.php']);
    let state=null,page=1,busy=false, refreshId=0;
    const api='index.php?api=webpush';
    async function request(data) {
        const options={credentials:'same-origin',cache:'no-store'};
        if(data){options.method='POST';options.headers={'Content-Type':'application/json','X-PV-CSRF':state?.csrf||''};options.body=JSON.stringify(data);}
        const r=await fetch(api+'&page='+page,options);
        let result;
        try {result=await r.json();} catch (_) {}
        if(!r.ok||!result?.success){const err=new Error(result?.message||('Уведомления недоступны (HTTP '+r.status+').'));err.status=r.status;throw err;}
        return result;
    }
    function supported(){return window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;}
    function ios(){return /iPhone|iPad|iPod/.test(navigator.userAgent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1);}
    function standalone(){return matchMedia('(display-mode: standalone)').matches||navigator.standalone===true;}
    function draw() {
        const status=pushUiPresentation({signedIn,state,loading,loadError,busy,ios:ios(),standalone:standalone(),supported:supported(),permission:window.Notification?.permission});
        bell.hidden=!status.visible;badge.hidden=!state?.unread;badge.textContent=state?.unread>99?'99+':String(state?.unread||0);
        sub.disabled=!status.canToggle;sub.textContent=state?.subscribed?'Отключить push':'Включить уведомления';
        hint.textContent=status.hint;
        dialog.querySelector('[data-read]').disabled=busy||!state?.enabled||!state.unread;
        prev.disabled=busy||page<=1||!state?.enabled;next.disabled=busy||!state?.more;
        list.replaceChildren();
        if(!status.visible){if(dialog.open)dialog.close();return;}
        if(!state?.enabled)return;
        for(const item of state.items||[]) {
            const box=document.createElement('article');box.className='pv-push-item'+(item.read_at?'':' unread');
            const title=document.createElement('strong');title.textContent=item.title;
            const body=document.createElement('p');body.textContent=item.body;
            const date=document.createElement('small');date.textContent=new Date(item.scheduled_at.replace(' ','T')+'Z').toLocaleString('ru-RU');
            box.append(title,body,date);
            if(!item.read_at){const read=document.createElement('button');read.type='button';read.textContent='Прочитано';read.style.marginLeft='8px';read.onclick=()=>mutate({action:'read',id:String(item.id)});box.append(read);}
            if(allowedLinks.has(item.link)){const a=document.createElement('a');a.href=item.link;a.textContent='Открыть';a.style.marginLeft='8px';a.onclick=async e=>{e.preventDefault();try{await request({action:'read',id:String(item.id),clicked:true});}catch(_){}location.href=item.link;};box.append(a);}
            list.append(box);
        }
        if(!state.items?.length)list.textContent='Нет сообщений.';
        prev.disabled=busy||page<=1;next.disabled=busy||!state.more;
    }
    async function refresh(){
        const id=++refreshId;
        try {
            const result=await request();
            if(id!==refreshId)return;
            state=result;signedIn=true;loadError='';
        }catch(e){
            if(id!==refreshId)return;
            state=null;loadError=e.message||'Не удалось загрузить уведомления.';
            if(e.status===401){signedIn=serverSignedIn;loadError='Не удалось подтвердить вход. Обновите страницу или войдите заново.';}
        }finally{if(id===refreshId){loading=false;draw();}}
    }
    async function mutate(data){if(busy||!state?.enabled)return;const id=++refreshId;try{const result=await request(data);if(id===refreshId){state=result;draw();}}catch(e){hint.textContent=e.message;}}
    function keyBytes(key){const s=atob(key.replace(/-/g,'+').replace(/_/g,'/').padEnd(Math.ceil(key.length/4)*4,'='));return Uint8Array.from(s,c=>c.charCodeAt(0));}
    sub.onclick=async()=>{
        if(busy||!state?.enabled||sub.disabled)return;
        busy=true;draw();let actionError='';
        try{
            if(state.subscribed){
                await request({action:'unsubscribe'});
                const reg=supported()?await navigator.serviceWorker.getRegistration():null;
                const current=await reg?.pushManager.getSubscription();
                if(current)await current.unsubscribe();
            }else{
                // Permission prompt must be directly initiated by a user gesture (iOS).
                if(await Notification.requestPermission()!=='granted')throw new Error('Разрешите уведомления в настройках.');
                const registered=await navigator.serviceWorker.register('push-sw.js',{scope:'./'});
                const reg=registered.active?registered:await Promise.race([navigator.serviceWorker.ready,new Promise((_,reject)=>setTimeout(()=>reject(new Error('Не удалось запустить службу уведомлений. Попробуйте ещё раз.')),12000))]);
                let current=await reg.pushManager.getSubscription();
                // Recreate a stale subscription after logout or account switch.
                if(current)await current.unsubscribe();
                current=await reg.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:keyBytes(state.publicKey)});
                try{await request({action:'subscribe',...current.toJSON()});}catch(e){await current.unsubscribe();throw e;}
            }
            await refresh();
        }catch(e){actionError=e.message||'Не удалось подключить push.';await refresh();}finally{busy=false;draw();if(actionError)hint.textContent=actionError;}
    };
    bell.onclick=()=>{page=1;if(!dialog.open)dialog.showModal();draw();if(!busy)refresh();};
    dialog.querySelector('[data-close]').onclick=()=>dialog.close();
    dialog.querySelector('[data-read]').onclick=()=>mutate({action:'read_all'});
    prev.onclick=()=>{if(!busy&&page>1){page--;refresh();}};next.onclick=()=>{if(!busy){page++;refresh();}};
    draw();
    refresh().then(async()=>{
        const id=new URL(location.href).searchParams.get('push_open');
        if(state?.enabled&&id&&/^\d+$/.test(id)){if(!dialog.open)dialog.showModal();await mutate({action:'read',id,clicked:true});const u=new URL(location.href);u.searchParams.delete('push_open');history.replaceState(null,'',u);}
    });
    setInterval(()=>{if(!document.hidden&&!busy)refresh();},45000);
    window.addEventListener('focus',()=>{if(!busy)refresh();});
})();
