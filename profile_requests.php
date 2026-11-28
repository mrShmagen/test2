<?php
require_once __DIR__.'/loyalty_1c.php';
function profile_fields(): array {return ['last_name'=>'Фамилия','first_name'=>'Имя','middle_name'=>'Отчество','phone'=>'Телефон','birth_date'=>'Дата рождения'];}
function profile_csrf(): string {return $_SESSION['profile_csrf']??=bin2hex(random_bytes(32));}
function profile_check_csrf(): void {if (!is_string($_POST['profile_csrf']??null)||!hash_equals(profile_csrf(),$_POST['profile_csrf'])) throw new RuntimeException('Обновите страницу.');}
function profile_current(int $uid): ?array {
 $q=loyalty1c_db()->prepare('SELECT * FROM loyalty_cards_1c WHERE user_id=? AND is_active=1');
 $q->execute([$uid]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function profile_values(array $r): array { $out=[];foreach(profile_fields() as $k=>$label) $out[$k]=(string)($r[$k]??'');return $out;}
function profile_latest(int $uid): ?array {
 $q=loyalty1c_db()->prepare('SELECT * FROM loyalty_profile_requests WHERE user_id=? ORDER BY id DESC LIMIT 1');$q->execute([$uid]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function profile_submit(int $uid): void {
 profile_check_csrf();
 $new=[];
 foreach(profile_fields() as $k=>$label) {
  $v=$_POST[$k]??null;
  if(!is_string($v)||mb_strlen(trim($v))>100||preg_match('/\p{C}/u',$v)) throw new RuntimeException('Проверьте поле: '.$label);
  $new[$k]=trim($v);
 }
 if(!$new['last_name']||!$new['first_name']) throw new RuntimeException('Укажите фамилию и имя.');
 $phone=preg_replace('/\D/','',$new['phone']);
 if(strlen($phone)===11 && in_array($phone[0],['7','8'],true)) $phone=substr($phone,1);
 if(strlen($phone)!==10) throw new RuntimeException('Укажите корректный телефон.');
 $new['phone']='+7'.$phone;
 $date=DateTimeImmutable::createFromFormat('!Y-m-d',$new['birth_date']);
 if(!$date||$date->format('Y-m-d')!==$new['birth_date']||$date>new DateTimeImmutable('-18 years')||$date<new DateTimeImmutable('1900-01-01')) throw new RuntimeException('Проверьте дату рождения.');
 $pdo=loyalty1c_db();$pdo->beginTransaction();
 try {
  $q=$pdo->prepare('SELECT * FROM loyalty_cards_1c WHERE user_id=? AND is_active=1 FOR UPDATE');$q->execute([$uid]);$card=$q->fetch(PDO::FETCH_ASSOC);
  if(!$card||!$card['owner_guid']) throw new RuntimeException('Сначала привяжите карту.');
  $old=profile_values($card);
  if($old===$new) throw new RuntimeException('Данные не изменились.');
  $q=$pdo->prepare('SELECT id FROM loyalty_profile_requests WHERE open_user_id=?');$q->execute([$uid]);if($q->fetchColumn()) throw new RuntimeException('У вас уже есть заявка на рассмотрении или исполнении.');
  $q=$pdo->prepare('INSERT INTO loyalty_profile_requests(user_id,card_guid,owner_guid,old_data,new_data,open_user_id) VALUES(?,?,?,?,?,?)');
  $q->execute([$uid,$card['card_guid'],$card['owner_guid'],json_encode($old,JSON_UNESCAPED_UNICODE),json_encode($new,JSON_UNESCAPED_UNICODE),$uid]);$pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function profile_decide(int $admin): void {
 profile_check_csrf();$id=filter_var($_POST['profile_request_id']??null,FILTER_VALIDATE_INT);$action=$_POST['profile_decision']??'';
 if(!$id||!in_array($action,['approved','rejected'],true))throw new RuntimeException('Некорректная заявка.');
 $q=loyalty1c_db()->prepare("UPDATE loyalty_profile_requests SET status=?,admin_id=?,decided_at=NOW(),open_user_id=IF(?='rejected',NULL,open_user_id) WHERE id=? AND status='pending'");
 $q->execute([$action,$admin,$action,$id]);if($q->rowCount()!==1)throw new RuntimeException('Заявка уже рассмотрена.');
}
function profile_reconcile(): void {
 $pdo=loyalty1c_db();
 $rows=$pdo->query("SELECT r.id,r.new_data,c.last_name,c.first_name,c.middle_name,c.phone,c.birth_date FROM loyalty_profile_requests r JOIN loyalty_cards_1c c ON c.card_guid=r.card_guid AND c.owner_guid=r.owner_guid AND c.user_id=r.user_id AND c.is_active=1 WHERE r.status='approved'")->fetchAll(PDO::FETCH_ASSOC);
 $q=$pdo->prepare("UPDATE loyalty_profile_requests SET status='applied',open_user_id=NULL,applied_at=NOW() WHERE id=? AND status='approved'");
 foreach($rows as $r) if(profile_values($r)===json_decode($r['new_data'],true))$q->execute([$r['id']]);
}
function profile_e($v): string {return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
