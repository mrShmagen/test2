'use strict';
(() => {
    const header = document.querySelector('.header-actions');
    if (!header) return;
    const bell = document.createElement('button');
    bell.type='button'; bell.className='pv-push-bell'; bell.hidden=true;
    bell.setAttribute('aria-label','Уведомления');
    const icon=document.createElement('i');icon.className='fa-solid fa-bell';icon.setAttribute('aria-hidden','true');
    const badge=document.createElement('span');badge.className='pv-push-badge';badge.hidden=true;
    bell.append(icon,badge);header.prepend(bell);
    const dialog=document.createElement('dialog');dialog.className='pv-push-dialog';
    dialog.innerHTML='<header><h2>Уведомления</h2><button type="button" data-close aria-label="Закрыть">✕</button></header><p class="pv-push-hint" aria-live="polite"></p><div class="pv-push-actions"><button type="button" data-sub>Включить push</button><button type="button" data-read>Прочитать все</button></div><div class="pv-push-list"></div><div class="pv-push-actions"><button type="button" data-prev>Назад</button><button type="button" data-next>Ещё</button></div>';
    document.body.append(dialog);
    const hint=dialog.querySelector('.pv-push-hint'), list=dialog.querySelector('.pv-push-list'), sub=dialog.querySelector('[data-sub]');
    const prev=dialog.querySelector('[data-prev]'),next=dialog.querySelector('[data-next]');
    const allowedLinks=new Set(['cabinet.php?tab=loyalty','cabinet.php?tab=promos','cabinet.php?tab=receipts','cabinet.php?tab=team','cabinet.php?tab=gold','index.php']);
    let state=null,page=1,busy=false;
    const api='index.php?api=webpush';
    async function request(data) {
        const options={credentials:'same-origin',cache:'no-store'};
        if(data){options.method='POST';options.headers={'Content-Type':'application/json','X-PV-CSRF':state?.csrf||''};options.body=JSON.stringify(data);}
        const r=await fetch(api+'&page='+page,options), result=await r.json();
        if(!r.ok||!result.success)throw new Error(result.message||'Уведомления недоступны.');
        return result;
    }
    function supported(){return window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;}
    function ios(){return /iPhone|iPad|iPod/.test(navigator.userAgent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1);}
    function standalone(){return matchMedia('(display-mode: standalone)').matches||navigator.standalone===true;}
    function draw() {
        bell.hidden=!state?.enabled;badge.hidden=!state?.unread;badge.textContent=state?.unread>99?'99+':String(state?.unread||0);
        if(!state?.enabled){list.replaceChildren();if(dialog.open)dialog.close();return;}
        sub.disabled=busy||!supported()||!state.publicKey||Notification.permission==='denied';
        sub.textContent=state.subscribed?'Отключить push':'Включить push';
        hint.textContent=ios()&&!standalone()?'На iPhone/iPad откройте меню «Поделиться» и выберите «На экран Домой», затем откройте сайт оттуда.':
            !supported()?'Этот браузер не поддерживает Web Push. Сообщения доступны здесь.':
            Notification.permission==='denied'?'Уведомления заблокированы в настройках браузера.':
            !state.publicKey?'Push пока не настроен.':state.subscribed?'Push подключён на этом устройстве.':'Получайте сообщения даже при закрытом сайте.';
        list.replaceChildren();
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
        prev.disabled=page<=1;next.disabled=!state.more;
    }
    async function refresh(){try{state=await request();draw();}catch(_){state=null;draw();}}
    async function mutate(data){try{state=await request(data);draw();}catch(e){hint.textContent=e.message;}}
    function keyBytes(key){const s=atob(key.replace(/-/g,'+').replace(/_/g,'/').padEnd(Math.ceil(key.length/4)*4,'='));return Uint8Array.from(s,c=>c.charCodeAt(0));}
    sub.onclick=async()=>{
        if(busy||!state?.enabled)return;
        busy=true;sub.disabled=true;
        try{
            if(state.subscribed){
                await request({action:'unsubscribe'});
                const reg=await navigator.serviceWorker.getRegistration();
                const current=await reg?.pushManager.getSubscription();
                if(current)await current.unsubscribe();
            }else{
                // Permission prompt must be directly initiated by a user gesture (iOS).
                if(await Notification.requestPermission()!=='granted')throw new Error('Разрешите уведомления в настройках.');
                await navigator.serviceWorker.register('push-sw.js',{scope:'./'});
                const reg=await navigator.serviceWorker.ready;
                let current=await reg.pushManager.getSubscription();
                // Recreate a stale subscription after logout or account switch.
                if(current)await current.unsubscribe();
                current=await reg.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:keyBytes(state.publicKey)});
                try{await request({action:'subscribe',...current.toJSON()});}catch(e){await current.unsubscribe();throw e;}
            }
            await refresh();
        }catch(e){hint.textContent=e.message||'Не удалось подключить push.';}finally{busy=false;sub.disabled=false;}
    };
    bell.onclick=()=>{page=1;dialog.showModal();refresh();};
    dialog.querySelector('[data-close]').onclick=()=>dialog.close();
    dialog.querySelector('[data-read]').onclick=()=>mutate({action:'read_all'});
    prev.onclick=()=>{if(page>1){page--;refresh();}};next.onclick=()=>{page++;refresh();};
    refresh().then(async()=>{
        const id=new URL(location.href).searchParams.get('push_open');
        if(state?.enabled&&id&&/^\d+$/.test(id)){dialog.showModal();await mutate({action:'read',id,clicked:true});const u=new URL(location.href);u.searchParams.delete('push_open');history.replaceState(null,'',u);}
    });
    setInterval(()=>{if(!document.hidden&&!busy)refresh();},45000);
    window.addEventListener('focus',()=>{if(!busy)refresh();});
})();
