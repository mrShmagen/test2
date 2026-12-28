<?php
declare(strict_types=1);
// Only the disposable CI database. No production config, registration API or push transport.
require_once __DIR__.'/../registration_consents.php';
function ccheck(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
function rejected(callable $fn): bool {
    try { $fn(); return false; } catch (InvalidArgumentException $e) { return true; }
}
$fixture = ['enabled'=>true,'documents'=>[]];
foreach (pv_consent_definitions() as $key=>$def) {
    $fixture['documents'][$key] = ['version'=>'test-1','text'=>'Тестовый документ '.$key.' </script><script>bad</script>'];
}
$docs = pv_consent_documents($fixture);
$choices = [];
foreach ($docs as $key=>$doc) $choices[$key] = ['accepted'=>$doc['required'],'hash'=>$doc['hash']];
ccheck(pv_consent_documents(['enabled'=>false])===null,'explicit disabled configuration preserves legacy registration');
try { pv_consent_documents(['enabled'=>true,'documents'=>[]]); throw new LogicException('invalid config accepted'); }
catch (RuntimeException $e) { ccheck(true,'enabled incomplete config rejected'); }
ccheck(rejected(fn()=>pv_consent_validate($docs,null)), 'missing choices rejected');
$bad=$choices; $bad['terms']['accepted']=false;
ccheck(rejected(fn()=>pv_consent_validate($docs,$bad)), 'mandatory choice rejected');
$bad=$choices; $bad['personal_data']['accepted']='true';
ccheck(rejected(fn()=>pv_consent_validate($docs,$bad)), 'string boolean rejected');
$bad=$choices; $bad['advertising']['accepted']=1;
ccheck(rejected(fn()=>pv_consent_validate($docs,$bad)), 'numeric marketing choice rejected');
$bad=$choices; unset($bad['advertising']);
ccheck(rejected(fn()=>pv_consent_validate($docs,$bad)), 'explicit optional choice required');
$changed=$fixture; $changed['documents']['privacy']['text'].=' Changed';
ccheck(rejected(fn()=>pv_consent_validate(pv_consent_documents($changed),$choices)), 'stale text rejected even if version reused');
$accepted=pv_consent_validate($docs,$choices);
ccheck($accepted['advertising']===false,'registration can proceed without advertising');
$yes=$choices; $yes['advertising']['accepted']=true;
ccheck(pv_consent_validate($docs,$yes)['advertising']===true,'explicit advertising consent supported');
ob_start();pv_consent_form($docs);pv_consent_dialog($docs);$html=ob_get_clean();
ccheck(substr_count($html,'type="checkbox"')===5 && !preg_match('/<input[^>]*\schecked(?:\s|=|>)/i',$html),'all checkboxes rendered unchecked');
ccheck(substr_count($html,' required')===4,'four required and one optional');
ccheck(!str_contains($html,'</script><script>bad'), 'document cannot inject HTML or scripts');

mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$db=new mysqli('127.0.0.1','brewery_test','brewery_test_password','brewery_test',3306);
$db->set_charset('utf8mb4');
$db->query("CREATE TABLE IF NOT EXISTS users(id INT PRIMARY KEY,role VARCHAR(20)) ENGINE=InnoDB");
pv_consent_schema($db);pv_consent_schema($db);
$userId=920001;
$db->begin_transaction();
$db->query("INSERT INTO users(id,role) VALUES ($userId,'user')");
pv_consent_record($db,$userId,$docs,$accepted);
$db->rollback();
ccheck((int)$db->query("SELECT COUNT(*) FROM users WHERE id=$userId")->fetch_row()[0]===0,'user rolled back');
ccheck((int)$db->query("SELECT COUNT(*) FROM pv_registration_consents WHERE user_id=$userId")->fetch_row()[0]===0,'consent history rolled back with user');
$db->begin_transaction();
$db->query("INSERT INTO users(id,role) VALUES ($userId,'user')");
pv_consent_record($db,$userId,$docs,$accepted);
$db->commit();
$rows=$db->query("SELECT document_key,document_version,document_hash,document_text,accepted,recorded_at FROM pv_registration_consents WHERE user_id=$userId")->fetch_all(MYSQLI_ASSOC);
ccheck(count($rows)===5,'all five choices stored');
foreach ($rows as $row) {
    $key=$row['document_key'];
    ccheck($row['document_version']==='test-1' && $row['document_hash']===$docs[$key]['hash'] &&
        $row['document_text']===$docs[$key]['text'] && (int)$row['accepted']===(int)$accepted[$key] &&
        abs(strtotime($row['recorded_at'].' UTC')-time())<60, 'version, text, choice and UTC timestamp: '.$key);
}
try {
    pv_consent_record($db,$userId,$docs,$accepted);
    throw new LogicException('history overwritten');
} catch (mysqli_sql_exception $e) { ccheck($e->getCode()===1062,'immutable history rejects duplicate record'); }
$db->query("DELETE FROM pv_registration_consents WHERE user_id=$userId");
$db->query("DELETE FROM users WHERE id=$userId");
