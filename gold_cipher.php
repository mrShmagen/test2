<?php
/** Daily Golden Cipher. All awards and attempt limits are enforced in MySQL. */
require_once __DIR__.'/brewery_market.php';
require_once __DIR__.'/cabinet_access.php';

function pv_cipher_config(array $input): array {
    $out = ['enabled'=>!empty($input['enabled']), 'start'=>$input['start']??'14:00', 'end'=>$input['end']??'14:30'];
    foreach (['start','end'] as $key) {
        if (!is_string($out[$key]) || !preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $out[$key])) throw new InvalidArgumentException('Укажите время в формате ЧЧ:ММ.');
    }
    if ($out['start'] >= $out['end']) throw new InvalidArgumentException('Окончание должно быть позже начала в тот же день.');
    foreach (['reward'=>[10,1,1000],'size'=>[5,4,7],'seconds'=>[30,10,180],'attempts'=>[1,1,3]] as $key=>$bounds) {
        $value = filter_var($input[$key]??$bounds[0], FILTER_VALIDATE_INT, ['options'=>['min_range'=>$bounds[1],'max_range'=>$bounds[2]]]);
        if ($value===false) throw new InvalidArgumentException('Недопустимое значение: '.$key);
        $out[$key]=$value;
    }
    return $out;
}
function pv_cipher_settings(mysqli $db): array {
    $rows = pv_brewery_rows($db, "SELECT setting_value FROM settings WHERE setting_key='gold_cipher_config'");
    if (!$rows) return pv_cipher_config(['enabled'=>true]);
    $value = json_decode($rows[0]['setting_value'], true);
    if (!is_array($value)) throw new RuntimeException('Invalid cipher settings');
    return pv_cipher_config($value);
}
function pv_cipher_window(array $config, int $now): array {
    $local = (new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Europe/Moscow'));
    $day = $local->format('Y-m-d');
    $begin = new DateTimeImmutable($day.' '.$config['start'], $local->getTimezone());
    $end = new DateTimeImmutable($day.' '.$config['end'], $local->getTimezone());
    $open = $now >= $begin->getTimestamp() && $now < $end->getTimestamp();
    return ['day'=>$day,'open'=>$open,'end'=>$end->getTimestamp(),'next'=>($now < $begin->getTimestamp() ? $begin : $begin->modify('+1 day'))->getTimestamp()];
}
function pv_cipher_migrate(mysqli $db): void {
    // Deployed SQL files are excluded from FTP; create only missing tables before transactions.
    foreach ([
        'user_gold_coins'=>"CREATE TABLE IF NOT EXISTS user_gold_coins (user_id INT NOT NULL PRIMARY KEY,balance BIGINT UNSIGNED NOT NULL DEFAULT 0,updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'gold_cipher_days'=>"CREATE TABLE IF NOT EXISTS gold_cipher_days (
            user_id INT NOT NULL, game_day DATE NOT NULL, attempts INT UNSIGNED NOT NULL DEFAULT 0,
            state ENUM('idle','active','failed','won') NOT NULL DEFAULT 'idle',
            round_id CHAR(32) NOT NULL DEFAULT '', puzzle TEXT, expires_at BIGINT UNSIGNED NOT NULL DEFAULT 0,
            reward INT UNSIGNED NOT NULL DEFAULT 0, awarded INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (user_id,game_day), KEY cipher_day (game_day)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    ] as $table=>$ddl) {
        $check = $db->query("SHOW TABLES LIKE '".$table."'");
        if (!$check) throw new RuntimeException('Schema check failed');
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$db->query($ddl)) throw new RuntimeException('Cipher migration failed');
    }
}
function pv_cipher_neighbors(int $index, int $size): array {
    $out=[];
    if ($index >= $size) $out[]=$index-$size;
    if ($index < $size*($size-1)) $out[]=$index+$size;
    if ($index % $size > 0) $out[]=$index-1;
    if ($index % $size < $size-1) $out[]=$index+1;
    return $out;
}
function pv_cipher_generate(int $size): array {
    // Six-symbol self-avoiding walk planted into a shuffled-looking field.
    $symbols=['A','K','M','R','S','T'];
    do {
        $path=[random_int(0,$size*$size-1)];
        while (count($path)<6) {
            $choices=array_values(array_diff(pv_cipher_neighbors(end($path),$size),$path));
            if (!$choices) break;
            $path[]=$choices[random_int(0,count($choices)-1)];
        }
    } while (count($path)<6);
    $grid=[];
    for ($i=0;$i<$size*$size;$i++) $grid[]=$symbols[random_int(0,count($symbols)-1)];
    $target=[];
    foreach ($path as $index) $target[]=$grid[$index];
    return ['size'=>$size,'grid'=>$grid,'target'=>$target];
}
function pv_cipher_valid_path(array $puzzle, $path): bool {
    if (!is_array($path) || array_values($path)!==$path || count($path)!==count($puzzle['target'])) return false;
    $used=[]; $last=null;
    foreach ($path as $i=>$index) {
        if (!is_int($index) || !isset($puzzle['grid'][$index]) || isset($used[$index]) ||
            ($last!==null && !in_array($index,pv_cipher_neighbors($last,$puzzle['size']),true)) ||
            $puzzle['grid'][$index]!==$puzzle['target'][$i]) return false;
        $used[$index]=true; $last=$index;
    }
    return true;
}
function pv_cipher_read(mysqli $db,int $uid,string $day,bool $lock=false): ?array {
    return pv_brewery_rows($db,'SELECT * FROM gold_cipher_days WHERE user_id=? AND game_day=?'.($lock?' FOR UPDATE':''),'is',$uid,$day)[0]??null;
}
function pv_cipher_state(array $config,array $window,?array $row,int $now,bool $allowed): array {
    $result=['state'=>'waiting','server_now'=>$now,'next'=>$window['next'],'end'=>$window['end'],'open'=>$window['open'],
        'start_label'=>$config['start'],'end_label'=>$config['end'],'reward'=>$config['reward'],'seconds'=>$config['seconds'],
        'left'=>max(0,$config['attempts']-(int)($row['attempts']??0))];
    if (!$config['enabled']) $result['state']='disabled';
    elseif (($row['state']??'')==='won') { $result['state']='won'; $result['awarded']=(int)$row['awarded']; }
    elseif (!$window['open']) $result['state']='waiting';
    elseif (!$allowed) $result['state']='login';
    elseif (($row['state']??'')==='active' && $now < (int)$row['expires_at']) {
        $result['state']='active'; $result['round']=$row['round_id']; $result['puzzle']=json_decode($row['puzzle'],true);
        $result['deadline']=min((int)$row['expires_at'],$window['end']); $result['reward']=(int)$row['reward'];
    } elseif ($result['left']>0) $result['state']='ready';
    else $result['state']='failed';
    return $result;
}
function pv_cipher_play(mysqli $db,int $uid,array $config,string $action,array $input=[],?int $testNow=null): array {
    if ($uid<=0 || !$config['enabled'] || !in_array($action,['start','submit'],true)) throw new InvalidArgumentException('Игра недоступна.');
    $now=$testNow??time(); $window=pv_cipher_window($config,$now);
    if (!$window['open']) throw new InvalidArgumentException('Время испытания закончилось.');
    $day=$window['day'];
    if (!$db->begin_transaction()) throw new RuntimeException('Begin failed');
    try {
        pv_brewery_execute($db,"INSERT INTO gold_cipher_days (user_id,game_day) VALUES (?,?) ON DUPLICATE KEY UPDATE user_id=user_id",'is',$uid,$day);
        $row=pv_cipher_read($db,$uid,$day,true);
        // Recheck the real clock after acquiring the lock, not when the request was queued.
        $now=$testNow??time(); $window=pv_cipher_window($config,$now);
        if (!$window['open'] || $window['day']!==$day) throw new InvalidArgumentException('Время испытания закончилось.');
        if ($row['state']!=='won') {
            if ($action==='start') {
                if (!($row['state']==='active' && $now<(int)$row['expires_at']) && (int)$row['attempts']<$config['attempts']) {
                    $round=bin2hex(random_bytes(16)); $puzzle=json_encode(pv_cipher_generate($config['size']));
                    $deadline=min($now+$config['seconds'],$window['end']);
                    pv_brewery_execute($db,"UPDATE gold_cipher_days SET attempts=attempts+1,state='active',round_id=?,puzzle=?,expires_at=?,reward=? WHERE user_id=? AND game_day=?",'ssiiis',$round,$puzzle,$deadline,$config['reward'],$uid,$day);
                }
            } elseif ($row['state']==='active' && is_string($input['round']??null) && hash_equals($row['round_id'],$input['round'])) {
                $win=$now<(int)$row['expires_at'] && pv_cipher_valid_path(json_decode($row['puzzle'],true),$input['path']??null);
                if ($win) {
                    $reward=(int)$row['reward'];
                    if (pv_brewery_execute($db,'INSERT INTO user_gold_coins (user_id,balance) VALUES (?,?) ON DUPLICATE KEY UPDATE balance=balance+VALUES(balance)','ii',$uid,$reward)<1) throw new RuntimeException('Award failed');
                    if (pv_brewery_execute($db,"UPDATE gold_cipher_days SET state='won',awarded=? WHERE user_id=? AND game_day=? AND state='active'",'iis',$reward,$uid,$day)!==1) throw new RuntimeException('Result failed');
                } else {
                    pv_brewery_execute($db,"UPDATE gold_cipher_days SET state='failed' WHERE user_id=? AND game_day=?",'is',$uid,$day);
                }
            }
        }
        $row=pv_cipher_read($db,$uid,$day,true);
        if (!$db->commit()) throw new RuntimeException('Commit failed');
        return pv_cipher_state($config,$window,$row,$now,true);
    } catch (Throwable $e) { $db->rollback(); throw $e; }
}
