'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {pushUiPresentation,pushItemType,pushVisibleItems,pushMergeItems,pushTime}=require('../push-ui.js');
const base={signedIn:true,state:{enabled:true,publicKey:'key',subscribed:false},loading:false,loadError:'',busy:false,ios:true,standalone:true,supported:true,permission:'default'};
const view=(overrides={})=>pushUiPresentation({...base,...overrides});
test('iPhone Home Screen: bell and activation are available',()=>{
    assert.equal(view().visible,true);
    assert.equal(view().canToggle,true);
});
test('Safari tab and unsupported browsers show the bell and instructions',()=>{
    assert.equal(view({standalone:false}).visible,true);
    assert.equal(view({standalone:false}).canToggle,false);
    assert.match(view({standalone:false}).hint,/На экран Домой/);
    assert.equal(view({supported:false}).visible,true);
    assert.equal(view({supported:false}).canToggle,false);
});
test('disabled, API error, missing VAPID, blocked permission and loading do not hide an authenticated bell',()=>{
    for(const overrides of [{state:{enabled:false}},{state:null,loadError:'HTTP 503'},{state:{enabled:true}},{permission:'denied'},{state:null,loading:true}]){
        const result=view(overrides);assert.equal(result.visible,true);assert.equal(result.canToggle,false);assert.ok(result.hint);
    }
    assert.equal(view({signedIn:false}).visible,false);
    assert.equal(view({state:{enabled:true,subscribed:true},permission:'denied'}).canToggle,false);
    assert.equal(view({ios:false,standalone:false}).canToggle,true);
});
test('mobile header allowlist includes the bell, and PHP renders it between gold and phone',()=>{
    const read=p=>fs.readFileSync(path.resolve(__dirname,'..',p),'utf8');
    const mobileRule=read('style.css').split('\n').find(l=>l.includes('.site-header .header-actions>*:not('));
    assert.ok(mobileRule);
    assert.match(mobileRule,/:not\(\.pv-gold-balance\):not\(\.pv-push-bell\)/);
    assert.match(read('push-ui.css'),/\.pv-push-bell:not\(\[hidden\]\)/);
    for(const file of ['index.php','cabinet.php']){
        const html=read(file);
        assert.match(html,/<\?php pv_gold_badge\([^>]+\?>\s*<\?php pv_push_render_bell\([^\n]+\?>\s*<a[^>]+class="header-phone"/);
    }
    assert.match(read('push-ui.php'),/push-ui\.js\?v=/);
    assert.match(read('push-ui.php'),/push-ui\.css\?v=/);
});

test('subscription is not an available toggle once connected',()=>{
    assert.equal(view({state:{enabled:true,subscribed:true}}).canToggle,false);
    assert.equal(view({state:{enabled:true,subscribed:true}}).hint,'');
});
test('read messages expire exactly 24h after reading; unread persist',()=>{
    const now=Date.parse('2026-12-28T12:00:00Z');
    const items=[{id:'1',read_at:null,scheduled_at:'2020-01-01 00:00:00'},{id:'2',read_at:'2026-12-27 12:00:00'},{id:'3',read_at:'2026-12-27 12:00:01'},{id:'4',read_at:'2026-12-26 12:00:00'}];
    assert.deepEqual(pushVisibleItems(items,now).map(x=>x.id),['1','3']);
    assert.equal(pushTime('2026-12-28 11:55:00',now),'5 мин. назад');
});
test('cursor pages merge uniquely in descending ID order, preserving newest row state',()=>{
    const merged=pushMergeItems([{id:'9',read_at:null},{id:'100'},{id:'9007199254740993'}],[{id:'9',read_at:'now'},{id:'10'}]);
    assert.deepEqual(merged.map(x=>x.id),['9007199254740993','100','10','9']);
    assert.equal(merged[3].read_at,'now');
});
test('type icons and new interface controls',()=>{
    assert.deepEqual(pushItemType({link:'cabinet.php?tab=gold'}),['gold','coins']);
    assert.deepEqual(pushItemType({link:'cabinet.php?tab=promos'}),['gift','gift']);
    assert.deepEqual(pushItemType({link:'__proto__'}),['general','bell']);
    const js=fs.readFileSync(path.resolve(__dirname,'../push-ui.js'),'utf8');
    assert.doesNotMatch(js,/Отключить push|data-prev|data-next|action:'unsubscribe'/);
    assert.match(js,/scroll\.addEventListener\('scroll',maybeLoadMore/);
    const css=fs.readFileSync(path.resolve(__dirname,'../push-ui.css'),'utf8');
    assert.match(css,/pv-push-slide/);
});
