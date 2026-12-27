'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {pushUiPresentation}=require('../push-ui.js');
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
    assert.equal(view({state:{enabled:true,subscribed:true},permission:'denied'}).canToggle,true);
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
