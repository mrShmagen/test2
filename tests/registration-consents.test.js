const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

test('explicit unchecked choices, modal text and focus without changing form', () => {
    const choices = [
        {dataset:{consentKey:'terms',consentHash:'a'},checked:false},
        {dataset:{consentKey:'advertising',consentHash:'b'},checked:false}
    ];
    const registration = {phone:'+7 (999) 123-45-67',password:'test-password'};
    const listeners = {};
    const dialog = {open:false, showModal(){this.open=true;},close(){this.open=false;listeners.close();},
        addEventListener(name,fn){listeners[name]=fn;}};
    let closeFocused=false, restored=false;
    const close = {focus(){closeFocused=true;},addEventListener(name,fn){listeners.closeClick=fn;}};
    const body = {scrollTop:99,textContent:''};
    const elements = {
        'pv-registration-consents':{querySelectorAll:()=>choices},
        'pv-legal-dialog':dialog,
        'pv-legal-documents':{textContent:JSON.stringify({terms:{title:'Title',version:'v1',text:'<script>unsafe</script>'}})},
        'pv-legal-title':{}, 'pv-legal-version':{}, 'pv-legal-body':body, 'pv-legal-close':close
    };
    const window={};
    const document={getElementById:id=>elements[id],addEventListener(name,fn){listeners[name]=fn;}};
    vm.runInNewContext(fs.readFileSync(require.resolve('../registration-consents.js'),'utf8'),{window,document});
    const collect=()=>JSON.parse(JSON.stringify(window.PVRegistrationConsents.collect()));
    assert.deepEqual(collect(),{terms:{hash:'a',accepted:false},advertising:{hash:'b',accepted:false}});
    choices[0].checked=true;
    const opener={dataset:{pvDocument:'terms'},isConnected:true,focus(){restored=true;}};
    listeners.click({target:{closest:()=>opener}});
    assert.equal(dialog.open,true);
    assert.equal(body.textContent,'<script>unsafe</script>');
    assert.equal(body.scrollTop,0);
    assert.equal(closeFocused,true);
    listeners.closeClick();
    assert.equal(dialog.open,false);
    assert.equal(restored,true);
    assert.equal(registration.phone,'+7 (999) 123-45-67');
    assert.equal(registration.password,'test-password');
    assert.deepEqual(collect(),{terms:{hash:'a',accepted:true},advertising:{hash:'b',accepted:false}});
});

test('disabled module keeps existing registration payload empty', () => {
    const window={},document={getElementById:()=>null};
    vm.runInNewContext(fs.readFileSync(require.resolve('../registration-consents.js'),'utf8'),{window,document});
    assert.equal(JSON.stringify(window.PVRegistrationConsents.collect()),'{}');
});
