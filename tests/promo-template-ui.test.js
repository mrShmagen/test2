const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const source=fs.readFileSync(require.resolve('../lottery_view.php'),'utf8');
test('unavailable prizes do not claim that earned attempts are absent',()=>{
  const expr=source.match(/button\.textContent=(busy\?[^;]+);/)[1];
  const label=(state,busy=false,pending=false)=>vm.runInNewContext(expr,{state,busy,pending});
  assert.equal(label({left:19,available:false}),'Временно недоступно');
  assert.equal(label({left:0,available:false}),'Попыток нет');
  assert.equal(label({left:19,available:true}),'Крутить колесо');
  assert.equal(label({left:19,available:false},false,true),'Повторить запрос');
});
test('template selectors distinguish same-name templates by GUID suffix',()=>{
  assert.match(fs.readFileSync(require.resolve('../lottery_admin_view.php'),'utf8'),/substr\(\$option\['template_guid'\],-8\)/);
  assert.match(fs.readFileSync(require.resolve('../loyalty_welcome_admin.php'),'utf8'),/substr\(\$row\['template_guid'\],-8\)/);
});
