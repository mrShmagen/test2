<?php
require_once __DIR__.'/loyalty_1c.php';
require_once __DIR__.'/registration_card.php';
function profile_fields(): array {return ['last_name'=>'Фамилия','first_name'=>'Имя','middle_name'=>'Отчество','phone'=>'Телефон','birth_date'=>'Дата рождения'];}
// Keep full stored/admin field definitions for legacy requests and 1C reconciliation.
function profile_customer_fields(): array {
 return array_intersect_key(profile_fields(),array_flip(['first_name','phone','birth_date']));
}
function profile_csrf(): string {return $_SESSION['profile_csrf']??=bin2hex(random_bytes(32));}
function profile_check_csrf(): void {if (!is_string($_POST['profile_csrf']??null)||!hash_equals(profile_csrf(),$_POST['profile_csrf'])) throw new RuntimeException('Обновите страницу.');}
function profile_query(PDO $p,string $sql,array $args=[]): PDOStatement {$q=$p->prepare($sql);$q->execute($args);return $q;}
function profile_site_db(): PDO {
 static $pdo;
 if (!$pdo) $pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
 return $pdo;
}
function profile_site_schema(PDO $p): void {
 static $ready=false;
 if ($ready) return;
 if (!$p->query("SHOW TABLES LIKE 'pv_site_profile_requests'")->fetchColumn()) {
  $p->exec("CREATE TABLE IF NOT EXISTS pv_site_profile_requests (
   id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT NOT NULL,
   card_guid CHAR(36) NOT NULL,owner_guid CHAR(36) NULL,
   old_data JSON NOT NULL,new_data JSON NOT NULL,
   status ENUM('pending','approved','rejected','applied') NOT NULL DEFAULT 'pending',
   open_user_id INT DEFAULT NULL,admin_id INT DEFAULT NULL,
   created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,decided_at DATETIME NULL,applied_at DATETIME NULL,
   UNIQUE KEY one_open_request (open_user_id),KEY user_history (user_id,id),KEY status_idx (status,id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 }
 $ready=true;
}
function profile_current(int $uid): ?array {
 $q=loyalty1c_db()->prepare('SELECT * FROM loyalty_cards_1c WHERE user_id=? AND is_active=1');
 $q->execute([$uid]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function profile_values(array $r): array { $out=[];foreach(profile_fields() as $k=>$label) $out[$k]=(string)($r[$k]??'');return $out;}
function profile_person_values(array $r): array {$v=profile_values($r);unset($v['birth_date']);return $v;}
function profile_display(int $uid,array $card,array $user): array {
 $values=profile_values($card);
 if ($values['birth_date']==='0000-00-00') $values['birth_date']='';
 // An ownerless card is issued and linked, but has no personal record in 1C.
 // Its approved contact data lives exclusively in the website database.
 if (!pv_reg_guid($card['owner_guid']??null)) {
  $p=profile_site_db();
  profile_site_schema($p);
  $q=profile_query($p,"SELECT new_data FROM pv_site_profile_requests WHERE user_id=? AND card_guid=? AND owner_guid IS NULL AND status='applied' ORDER BY id DESC LIMIT 1",[$uid,$card['card_guid']]);
  $data=$q->fetchColumn();
  if ($data!==false) $values=array_replace($values,profile_person_values(json_decode($data,true,512,JSON_THROW_ON_ERROR)));
 }
 if (!$values['first_name']) $values['first_name']=(string)($user['name']??'');
 if (!$values['phone']) $values['phone']=(string)($user['registration_phone']??'');
 if (!empty($user['birth_date'])&&$user['birth_date']!=='0000-00-00') $values['birth_date']=$user['birth_date'];
 return $values;
}
function profile_latest(int $uid): ?array {
 $p=profile_site_db();profile_site_schema($p);
 $site=profile_query($p,"SELECT *, 'site' AS request_source FROM pv_site_profile_requests WHERE user_id=? ORDER BY id DESC LIMIT 1",[$uid])->fetch(PDO::FETCH_ASSOC)?:null;
 $legacy=profile_query(loyalty1c_db(),"SELECT *, 'legacy' AS request_source FROM loyalty_profile_requests WHERE user_id=? ORDER BY id DESC LIMIT 1",[$uid])->fetch(PDO::FETCH_ASSOC)?:null;
 if ($legacy&&in_array($legacy['status'],['pending','approved'],true)) return $legacy;
 return $site??$legacy;
}
function profile_save_missing_birth(int $uid): void {
 profile_check_csrf();
 $birth=pv_reg_birth_date($_POST['birth_date']??null);
 if (!profile_current($uid)) throw new RuntimeException('Сначала привяжите карту.');
 $q=profile_query(profile_site_db(),"UPDATE users SET birth_date=? WHERE id=? AND (birth_date IS NULL OR CAST(birth_date AS CHAR)='0000-00-00')",[$birth,$uid]);
 if ($q->rowCount()!==1) throw new RuntimeException('Дата уже указана. Для изменения отправьте заявку.');
}
function profile_submit(int $uid): void {
 profile_check_csrf();
 $new=[];
 foreach(profile_customer_fields() as $k=>$label) {
  $v=$_POST[$k]??null;
  if(!is_string($v)||mb_strlen(trim($v))>100||preg_match('/\p{C}/u',$v)) throw new RuntimeException('Проверьте поле: '.$label);
  $new[$k]=trim($v);
 }
 if(!$new['first_name']) throw new RuntimeException('Укажите имя.');
 $phone=preg_replace('/\D/','',$new['phone']);
 if(strlen($phone)===11 && in_array($phone[0],['7','8'],true)) $phone=substr($phone,1);
 if(strlen($phone)!==10) throw new RuntimeException('Укажите корректный телефон.');
 $new['phone']='+7'.$phone;
 $new['birth_date']=pv_reg_birth_date($new['birth_date']);
 $p=profile_site_db();profile_site_schema($p);$p->beginTransaction();
 try {
  $user=profile_query($p,'SELECT id,name,birth_date,registration_phone FROM users WHERE id=? FOR UPDATE',[$uid])->fetch(PDO::FETCH_ASSOC);
  $card=profile_current($uid);
  if(!$user||!$card||!pv_reg_guid($card['card_guid'])) throw new RuntimeException('Сначала привяжите карту.');
  $old=profile_display($uid,$card,$user);
  // Preserve hidden names from trusted stored data, never from a browser POST.
  $new=array_replace($old,$new);
  if($old===$new) throw new RuntimeException('Данные не изменились.');
  $latest=profile_latest($uid);
  if($latest&&in_array($latest['status'],['pending','approved'],true)) throw new RuntimeException('У вас уже есть заявка на рассмотрении или исполнении.');
  // Never write new personal data (including DOB) to the exchange database.
  profile_query($p,'INSERT INTO pv_site_profile_requests(user_id,card_guid,owner_guid,old_data,new_data,open_user_id) VALUES(?,?,?,?,?,?)',
      [$uid,$card['card_guid'],pv_reg_guid($card['owner_guid']??null)?$card['owner_guid']:null,json_encode($old,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),json_encode($new,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$uid]);
  $p->commit();
 }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
function profile_same_card(array $req,?array $card): bool {
 return $card&&$req['card_guid']===$card['card_guid']&&($req['owner_guid']??null)===(pv_reg_guid($card['owner_guid']??null)?$card['owner_guid']:null);
}
function profile_decide(int $admin): void {
 profile_check_csrf();$id=filter_var($_POST['profile_request_id']??null,FILTER_VALIDATE_INT);$action=$_POST['profile_decision']??'';
 if(!$id||!in_array($action,['approved','rejected'],true))throw new RuntimeException('Некорректная заявка.');
 if (($_POST['profile_source']??'legacy')==='legacy') {
  // Retain already-existing legacy requests; new ones are only on the site.
  $q=loyalty1c_db()->prepare("UPDATE loyalty_profile_requests SET status=?,admin_id=?,decided_at=NOW(),open_user_id=IF(?='rejected',NULL,open_user_id) WHERE id=? AND status='pending'");
  $q->execute([$action,$admin,$action,$id]);if($q->rowCount()!==1)throw new RuntimeException('Заявка уже рассмотрена.');
  return;
 }
 if (($_POST['profile_source']??'')!=='site') throw new RuntimeException('Некорректная заявка.');
 $p=profile_site_db();profile_site_schema($p);$p->beginTransaction();
 try {
  $req=profile_query($p,"SELECT * FROM pv_site_profile_requests WHERE id=? AND status='pending' FOR UPDATE",[$id])->fetch(PDO::FETCH_ASSOC);
  if (!$req) throw new RuntimeException('Заявка уже рассмотрена.');
  $uid=(int)$req['user_id'];$status=$action;
  if ($action==='approved') {
   $card=profile_current($uid);
   if (!profile_same_card($req,$card)) throw new RuntimeException('Карта изменилась. Отклоните заявку и попросите клиента отправить новую.');
   $new=json_decode($req['new_data'],true,512,JSON_THROW_ON_ERROR);
   $birth=pv_reg_birth_date($new['birth_date']??null);
   if (!profile_query($p,'SELECT id FROM users WHERE id=? FOR UPDATE',[$uid])->fetchColumn()) throw new RuntimeException('Клиент не найден.');
   profile_query($p,'UPDATE users SET birth_date=? WHERE id=?',[$birth,$uid]);
   // For legacy named cards, other fields retain the existing manual 1C
   // approval/export process. Ownerless cards need no 1C operation.
   if ($req['owner_guid']===null||profile_person_values($card)===profile_person_values($new)
       ||profile_person_values(json_decode($req['old_data'],true,512,JSON_THROW_ON_ERROR))===profile_person_values($new)) $status='applied';
  }
  profile_query($p,"UPDATE pv_site_profile_requests SET status=?,admin_id=?,decided_at=NOW(),open_user_id=IF(?='approved',open_user_id,NULL),applied_at=IF(?='applied',NOW(),NULL) WHERE id=?",[$status,$admin,$status,$status,$id]);
  $p->commit();
 }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
function profile_reconcile(): void {
 $p=profile_site_db();profile_site_schema($p);
 $rows=$p->query("SELECT * FROM pv_site_profile_requests WHERE status='approved'")->fetchAll(PDO::FETCH_ASSOC);
 foreach($rows as $r) {
  $card=profile_current((int)$r['user_id']);
  if(profile_same_card($r,$card)&&profile_person_values($card)===profile_person_values(json_decode($r['new_data'],true,512,JSON_THROW_ON_ERROR)))
   profile_query($p,"UPDATE pv_site_profile_requests SET status='applied',open_user_id=NULL,applied_at=NOW() WHERE id=? AND status='approved'",[$r['id']]);
 }
 // Do not require or initiate a DOB update in 1C for older outstanding requests.
 $pdo=loyalty1c_db();
 $rows=$pdo->query("SELECT * FROM loyalty_profile_requests WHERE status='approved'")->fetchAll(PDO::FETCH_ASSOC);
 foreach($rows as $r) {
  $card=profile_current((int)$r['user_id']);
  $new=json_decode($r['new_data'],true,512,JSON_THROW_ON_ERROR);
  if(profile_same_card($r,$card)&&profile_person_values($card)===profile_person_values($new)) {
   if (!empty($new['birth_date'])) {
    try {$birth=pv_reg_birth_date($new['birth_date']);profile_query($p,'UPDATE users SET birth_date=? WHERE id=?',[$birth,$r['user_id']]);}catch(InvalidArgumentException $e){}
   }
   profile_query($pdo,"UPDATE loyalty_profile_requests SET status='applied',open_user_id=NULL,applied_at=NOW() WHERE id=? AND status='approved'",[$r['id']]);
  }
 }
}
function profile_admin_rows(bool $all): array {
 $p=profile_site_db();profile_site_schema($p);
 $legacy=loyalty1c_db();
 $count=(int)$p->query("SELECT COUNT(*) FROM pv_site_profile_requests WHERE status='pending'")->fetchColumn()
       +(int)$legacy->query("SELECT COUNT(*) FROM loyalty_profile_requests WHERE status='pending'")->fetchColumn();
 $rows=[];
 if ($all) {
  foreach ([[$p,'pv_site_profile_requests','site'],[$legacy,'loyalty_profile_requests','legacy']] as [$db,$table,$source]) {
   $part=$db->query("SELECT *, '$source' AS request_source FROM $table ORDER BY FIELD(status,'pending','approved','rejected','applied'),id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
   $rows=array_merge($rows,$part);
  }
  $order=['pending'=>0,'approved'=>1,'rejected'=>2,'applied'=>3];
  usort($rows,static fn($a,$b)=>($order[$a['status']]<=>$order[$b['status']])?:strcmp($b['created_at'],$a['created_at']));
  $rows=array_slice($rows,0,200);
 }
 return [$count,$rows];
}
function profile_e($v): string {return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
