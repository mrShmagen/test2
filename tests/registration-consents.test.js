const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

test('explicit unchecked choices, modal text and focus without changing form', () => {
    const choices = [
        {dataset:{consentKey:'loyalty',consentHash:'a'},checked:false},
        {dataset:{consentKey:'personal_data',consentHash:'b'},checked:false}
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
        'pv-legal-documents':{textContent:JSON.stringify({loyalty:{title:'Title',version:'v1',text:'<script>unsafe</script>'}})},
        'pv-legal-title':{}, 'pv-legal-version':{}, 'pv-legal-body':body, 'pv-legal-close':close
    };
    const window={};
    const document={getElementById:id=>elements[id],addEventListener(name,fn){listeners[name]=fn;}};
    vm.runInNewContext(fs.readFileSync(require.resolve('../registration-consents.js'),'utf8'),{window,document});
    const collect=()=>JSON.parse(JSON.stringify(window.PVRegistrationConsents.collect()));
    assert.deepEqual(collect(),{loyalty:{hash:'a',accepted:false},personal_data:{hash:'b',accepted:false}});
    choices[0].checked=true;
    const opener={dataset:{pvDocument:'loyalty'},isConnected:true,focus(){restored=true;}};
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
    assert.deepEqual(collect(),{loyalty:{hash:'a',accepted:true},personal_data:{hash:'b',accepted:false}});
    choices[1].checked=true;
    assert.deepEqual(collect(),{loyalty:{hash:'a',accepted:true},personal_data:{hash:'b',accepted:true}});
});

test('disabled module keeps existing registration payload empty', () => {
    const window={},document={getElementById:()=>null};
    vm.runInNewContext(fs.readFileSync(require.resolve('../registration-consents.js'),'utf8'),{window,document});
    assert.equal(JSON.stringify(window.PVRegistrationConsents.collect()),'{}');
});



test('registration collects mandatory name and gender, single six-character password', () => {
    const php=fs.readFileSync(require.resolve('../index.php'),'utf8');
    const form=php.match(/<form id="register-form"[\s\S]*?<\/form>/)[0];
    assert.match(form, /id="reg-name"[^>]+required/);
    assert.match(form, /id="reg-gender"[^>]+required/);
    assert.match(form, /id="reg-password"[^>]+minlength="6"/);
    assert.doesNotMatch(form, /reg-confirm/);
    const submit=php.match(/async function handleRegisterSubmit\(e\) \{[\s\S]*?\/\* ---------- 26\.4/)[0];
    assert.match(submit, /JSON\.stringify\(\{ login, phone, birth_date, name, gender, password, registration_token, website, captcha_answer, consents \}\)/);
    assert.doesNotMatch(submit, /reg-confirm/);
    const toggle=php.match(/function toggleRegistrationPassword\(forceHidden = false\) \{[\s\S]*?\n        \}/)[0];
    const field={type:'password'}, icon={}, attrs={};
    const button={setAttribute(k,v){attrs[k]=v;},querySelector(){return icon;}};
    const ctx={document:{getElementById(id){return id==='reg-password'?field:button;}}};
    vm.runInNewContext(toggle+';toggleRegistrationPassword();',ctx);
    assert.equal(field.type,'text');assert.equal(attrs['aria-pressed'],'true');
    vm.runInNewContext('toggleRegistrationPassword(true);',ctx);
    assert.equal(field.type,'password');assert.equal(attrs['aria-pressed'],'false');
});
