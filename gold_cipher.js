(() => {
    'use strict';
    const root=document.getElementById('pv-cipher');
    if (!root) return;
    const find=name=>root.querySelector('[data-cipher-'+name+']');
    const card=root.querySelector('.pv-cipher-card'), status=find('status'), action=find('action'), play=find('play');
    const grid=find('grid'), target=find('target'), undo=find('undo'), submit=find('submit');
    let game=null, path=[], busy=false, offset=0, lastRound='', expired=false, retryAfter=0;
    const now=()=>Date.now()/1000+offset;
    const timer=s=>{s=Math.max(0,Math.ceil(s));return [Math.floor(s/3600),Math.floor(s/60)%60,s%60].map(n=>String(n).padStart(2,'0')).join(':');};
    function neighbor(a,b,n){return Math.abs(Math.floor(a/n)-Math.floor(b/n))+Math.abs(a%n-b%n)===1;}
    function setBalance(balance){
        if(!/^\d+$/.test(balance||''))return;
        document.querySelectorAll('.pv-gold-balance').forEach(el=>{
            const val=el.querySelector('.pv-gold-value'); if(val)val.textContent=balance;
            el.title='Золотые монеты: '+balance;el.setAttribute('aria-label',el.title);
        });
    }
    function drawGrid(){
        if(!game||game.state!=='active')return;
        const p=game.puzzle;
        target.replaceChildren();
        p.target.forEach((value,i)=>{
            const el=document.createElement('span');el.textContent=value;
            if(path[i]!==undefined)el.className=p.grid[path[i]]===value?'matched':'wrong';
            target.append(el);
        });
        grid.style.setProperty('--cipher-size',p.size);
        grid.replaceChildren();
        p.grid.forEach((value,i)=>{
            const el=document.createElement('button'); el.type='button'; el.textContent=value;
            const step=path.indexOf(i);
            el.disabled=busy||expired||step!==-1||path.length>=p.target.length||(path.length>0&&!neighbor(path[path.length-1],i,p.size));
            el.setAttribute('aria-label',value+', строка '+(Math.floor(i/p.size)+1)+', столбец '+(i%p.size+1));
            if(step!==-1){el.className='selected';el.dataset.step=step+1;}
            el.addEventListener('click',()=>{path.push(i);drawGrid();});
            grid.append(el);
        });
        undo.disabled=busy||expired||!path.length;
        submit.disabled=busy||expired||path.length!==p.target.length;
    }
    function render(){
        if(!game)return;
        root.hidden=game.state==='disabled';
        card.dataset.state=game.state;
        find('schedule').textContent='Каждый день '+game.start_label+' - '+game.end_label+' (МСК)';
        find('reward').textContent=game.state==='won'?game.awarded:game.reward;
        action.hidden=true;play.hidden=true;
        switch(game.state){
            case 'waiting': status.textContent='До нового испытания: '+timer(game.next-now());break;
            case 'login': status.textContent='Испытание открыто! Войдите в личный кабинет.';action.textContent='Войти';action.hidden=false;break;
            case 'blocked': status.textContent='Для участия необходим доступ к личному кабинету.';break;
            case 'ready': status.textContent='Осталось попыток: '+game.left+'. На решение '+game.seconds+' сек.';action.textContent='Начать испытание';action.hidden=false;break;
            case 'active':
                status.textContent='Найдите путь к награде.';
                if(lastRound!==game.round){lastRound=game.round;path=[];expired=false;}
                play.hidden=false;drawGrid();break;
            case 'failed': status.textContent='Сегодня все попытки использованы. Возвращайтесь завтра!';break;
            case 'won': status.textContent='Шифр разгадан! +'+game.awarded+' золотых начислено. Приходите завтра.';setBalance(game.balance);break;
        }
        action.disabled=busy;
    }
    async function request(op){
        if(busy)return;
        retryAfter=Date.now()+5000;
        busy=true;action.disabled=true;if(game?.state==='active')drawGrid();
        try{
            const opts={credentials:'same-origin',cache:'no-store'};
            if(op){opts.method='POST';opts.headers={'Content-Type':'application/json','X-PV-CSRF':game.csrf};opts.body=JSON.stringify({action:op,round:game.round,path});}
            const res=await fetch('index.php?api=gold_cipher',opts);
            const data=await res.json();
            if(!res.ok||!data.success)throw Error(data.message||'Не удалось выполнить запрос.');
            game=data.game;offset=game.server_now-Date.now()/1000;
            if(game.state!=='active'){path=[];expired=false;lastRound='';}
            busy=false;delete action.dataset.refresh;render();tick();
        }catch(e){
            busy=false;root.hidden=false;status.textContent=e.message||'Нет соединения. Повторите попытку.';
            action.textContent='Обновить';action.hidden=false;action.disabled=false;
            action.dataset.refresh='1';if(game?.state==='active')drawGrid();
        }
    }
    action.addEventListener('click',()=>{
        if(action.dataset.refresh){delete action.dataset.refresh;request();return;}
        if(game?.state==='login'){window.pvCipherLogin=true;if(typeof window.openModal==='function')window.openModal('auth-modal');else document.getElementById('auth-btn')?.click();return;}
        if(game?.state==='ready')request('start');
    });
    undo.addEventListener('click',()=>{path.pop();drawGrid();});
    submit.addEventListener('click',()=>request('submit'));
    function tick(){
        if(!game)return;
        if(game.state==='active'){
            const left=Math.max(0,game.deadline-now());find('clock').textContent=Math.ceil(left)+' сек.';
            find('progress').style.width=Math.max(0,Math.min(100,left/game.seconds*100))+'%';
            if(left<=0&&!expired){expired=true;drawGrid();request();}
        }else if(game.state==='waiting'){
            status.textContent='До нового испытания: '+timer(game.next-now());
            if(now()>=game.next&&Date.now()>=retryAfter)request();
        }else if(game.open&&now()>=game.end&&game.state!=='won'&&Date.now()>=retryAfter){request();}
    }
    setInterval(tick,250);
    setInterval(()=>{if((game?.state!=='active'||expired)&&!busy)request();},30000);
    window.addEventListener('focus',()=>{if(game?.state!=='active')request();});
    request();
})();
