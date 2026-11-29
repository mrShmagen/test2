<?php
// Game database only. Optional local constants GAME_DB_HOST, GAME_DB_USER, GAME_DB_PASS.
// Keep game_db.local.php on hosting outside git; otherwise reuse site's credentials.
function empire_defaults(){static $v=null;if($v===null)$v=json_decode(file_get_contents(__DIR__.'/defaults.json'),true,512,JSON_THROW_ON_ERROR);return $v;}
function empire_db(){
 static $db=null;if($db)return $db;
 require_once __DIR__.'/../pass.php';
 if(is_file(__DIR__.'/game_db.local.php'))require_once __DIR__.'/game_db.local.php';
 mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
 $db=mysqli_init();mysqli_options($db,MYSQLI_OPT_CONNECT_TIMEOUT,4);
 try{mysqli_real_connect($db,defined('GAME_DB_HOST')?GAME_DB_HOST:DB_HOST,defined('GAME_DB_USER')?GAME_DB_USER:DB_USER,defined('GAME_DB_PASS')?GAME_DB_PASS:DB_PASS,'u1677858_game_empire',3306);$db->set_charset('utf8mb4');return $db;}catch(Throwable $e){$db=null;throw $e;}
}
function empire_install($db){
 $db->query("CREATE TABLE IF NOT EXISTS empire_config (id TINYINT PRIMARY KEY, config LONGTEXT NOT NULL, revision INT UNSIGNED NOT NULL DEFAULT 1, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $db->query("CREATE TABLE IF NOT EXISTS empire_demo_saves (token_hash CHAR(64) CHARACTER SET ascii PRIMARY KEY, state LONGTEXT NOT NULL, revision INT UNSIGNED NOT NULL DEFAULT 1, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $db->query("CREATE TABLE IF NOT EXISTS empire_config_audit (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, actor_id INT UNSIGNED NOT NULL, revision INT UNSIGNED NOT NULL, config LONGTEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $json=json_encode(empire_defaults(),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$s=$db->prepare("INSERT IGNORE INTO empire_config(id,config) VALUES(1,?)");$s->bind_param('s',$json);$s->execute();
}
function empire_config($db){$r=$db->query("SELECT config,revision FROM empire_config WHERE id=1")->fetch_assoc();if(!$r)throw new RuntimeException('Run setup in the economy admin');$stored=json_decode($r['config'],true,512,JSON_THROW_ON_ERROR);$config=array_replace_recursive(empire_defaults(),$stored);return ['config'=>empire_check($config),'revision'=>(int)$r['revision']];}
function empire_admin_id(){
 if(session_status()===PHP_SESSION_NONE)session_start();
 $id=(int)($_SESSION['user']['id']??0);if($id<=0||($_SESSION['user']['role']??'')!=='admin')return 0;
 require_once __DIR__.'/../pass.php';mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
 $db=new mysqli(DB_HOST,DB_USER,DB_PASS,DB_NAME,3306);$db->set_charset('utf8mb4');
 $s=$db->prepare("SELECT id FROM users WHERE id=? AND role='admin'");$s->bind_param('i',$id);$s->execute();return $s->get_result()->num_rows===1?$id:0;
}
// Strict shape validation for balance values. Strings are escaped at rendering and cannot be scripts.
function empire_validate($v,$base,$path=''){
 if(is_array($base)){
  if(!is_array($v)||count($v)!==count($base)||array_diff_key($v,$base)||array_diff_key($base,$v))throw new RuntimeException('Неверные поля: '.$path);
  foreach($base as $k=>$b)$v[$k]=empire_validate($v[$k],$b,$path.'/'.$k);return $v;
 }
 if(is_bool($base)){if(!is_bool($v))throw new RuntimeException('Ожидается true/false: '.$path);return $v;}
 if(is_int($base)||is_float($base)){
  if(!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>1000000000)throw new RuntimeException('Недопустимое число: '.$path);
  if(is_int($base)&&!preg_match('~/(input|out)/~',$path)&&floor((float)$v)!=(float)$v)throw new RuntimeException('Ожидается целое: '.$path);return is_int($base)&&!preg_match('~/(input|out)/~',$path)?(int)$v:(float)$v;
 }
 if(!is_string($v)||strlen($v)>1000||preg_match('/[<>&]/u',$v))throw new RuntimeException('Недопустимый текст: '.$path);
 if(preg_match('~/(roof|wall)$~',$path)&&!preg_match('/^#[0-9a-fA-F]{6}$/D',$v))throw new RuntimeException('Цвет: #RRGGBB');
 if(preg_match('~/allowed/|/kind$|/tier$|/id$~',$path)&&$v!==$base)throw new RuntimeException('Системное поле: '.$path);
 return $v;
}
function empire_check($v){
 $base=empire_defaults();$v=empire_validate($v,$base);$e=$v['economy'];
 foreach(['tickSeconds','offlineHours','clickStep','cityRegion','marketMinutes','beerLot','queueLimit','batchLimit','skillScale','skillMax','maxLevel','cityRadius','resourceSpacing','citySpacing'] as $k)if($e[$k]<1)throw new RuntimeException('Минимум 1: '.$k);
 if($e['tickSeconds']>3600||$e['offlineHours']>24||$e['batchLimit']>100||$e['queueLimit']>5||$e['maxLevel']>10||$e['skillMax']>100||$e['resourceSpacing']<3||$e['resourceSpacing']>12||$e['cityRegion']<8||$e['cityRegion']>100||$e['cityRadius']>10||$e['marketMin']<1||$e['marketMax']<$e['marketMin']||$e['marketMax']>10000||$e['critMax']>100||$e['critBase']>100||$e['successBase']>100)throw new RuntimeException('Проверьте диапазоны экономики.');
 foreach($v['market'] as $a)if($a['lot']<1||$a['price']<1)throw new RuntimeException('Лот и цена должны быть положительными.');
 foreach($v['recipes'] as $k=>$r)if($r['seconds']<1||$r['seconds']>86400||($k!=='training'&&($r['price']<1||$r['yield']<1||$r['value']<1)))throw new RuntimeException('Проверьте рецепт '.$k);
 foreach(['forest','hill','village'] as $k)if($e[$k.'LootMin']>$e[$k.'LootMax'])throw new RuntimeException('Минимум добычи превышает максимум.');
 foreach($v['rewards'] as $r)if($r['qty']<1||$r['limit']<1||!isset($v['recipes'][$r['recipe']])||$r['recipe']==='training'||!in_array($r['quality'],['normal','great'],true))throw new RuntimeException('Количество и лимит награды должны быть положительными.');
 return $v;
}
function empire_boot(){try{$r=empire_config(empire_db());return ['config'=>$r['config'],'database'=>true,'revision'=>$r['revision'],'demo'=>empire_demo_load(empire_db(),empire_demo_token(true))];}catch(Throwable $e){return ['config'=>empire_defaults(),'database'=>false,'revision'=>0];}}

// Opaque, HttpOnly browser identity for DEMO snapshots; not customer identity.
function empire_demo_token($create=false){
 $token=$_COOKIE['empire_demo']??'';
 if(is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token))return $token;
 if(!$create)return null;$token=bin2hex(random_bytes(32));
 setcookie('empire_demo',$token,['expires'=>time()+86400*365,'path'=>rtrim(dirname($_SERVER['SCRIPT_NAME']),'/').'/','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','httponly'=>true,'samesite'=>'Strict']);
 return $token;
}
function empire_demo_load($db,$token){$hash=hash('sha256',$token);$s=$db->prepare("SELECT state,revision FROM empire_demo_saves WHERE token_hash=?");$s->bind_param('s',$hash);$s->execute();$r=$s->get_result()->fetch_assoc();return ['key'=>substr($hash,0,24),'csrf'=>hash('sha256','save:'.$token),'revision'=>$r?(int)$r['revision']:0,'state'=>$r?json_decode($r['state'],true,512,JSON_THROW_ON_ERROR):null];}
