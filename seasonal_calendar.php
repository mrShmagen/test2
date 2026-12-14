<?php
// Annual public-storefront holiday calendar. No credentials or public writes.
function pv_holiday_today(): DateTimeImmutable {
    return new DateTimeImmutable('today', new DateTimeZone('Europe/Simferopol'));
}
function pv_holiday_themes(): array {
    return [
        'newyear'=>['Новый год','❄','#255f49','#a32f43','#f2ca78','❄','✦'],
        'love'=>['День влюблённых','♡','#782a4e','#b34969','#f7bacf','♥','♡'],
        'defender'=>['23 февраля','✯','#414f32','#685235','#e6bd77','✦','★'],
        'spring'=>['Весенние цветы','✿','#375f48','#a34470','#f2b9cb','✿','❀'],
        'easter'=>['Пасха','✿','#54734b','#79618c','#f5d782','✿','✧'],
        'may'=>['Весна и труд','❋','#346349','#557b3c','#e7d28d','❋','✿'],
        'victory'=>['День Победы','✦','#392e25','#703537','#e6bd77','✦','✧'],
        'russia'=>['День России','✧','#24446b','#963c47','#e8eefb','✦','✧'],
        'unity'=>['Народное единство','✦','#214a58','#705437','#f0cd89','✦','✧'],
        'custom'=>['Праздничный золотой','✦','#3b5547','#745031','#f5ce79','✦','✧'],
    ];
}
function pv_holiday_defaults(): array {
    $rows=[
        'newyear'=>['Новый год','14.12','13.01','newyear','С Новым {year} годом!','С наступающим Новым годом!',100,2],
        'love'=>['День влюблённых','12.02','14.02','love','С Днём влюблённых!','',50,1],
        'defender'=>['День защитника Отечества','20.02','23.02','defender','С Днём защитника Отечества!','',50,1],
        'women'=>['Международный женский день','05.03','08.03','spring','С Международным женским днём!','',50,2],
        'easter'=>['Пасха','01.04','01.04','easter','Со Светлой Пасхой!','',60,1],
        'may'=>['Праздник Весны и Труда','29.04','01.05','may','С Праздником Весны и Труда!','',50,1],
        'victory'=>['День Победы','07.05','09.05','victory','С Днём Победы! Помним. Гордимся.','',90,0],
        'russia'=>['День России','10.06','12.06','russia','С Днём России!','',50,1],
        'unity'=>['День народного единства','03.11','04.11','unity','С Днём народного единства!','',50,1],
    ];
    $out=[];
    foreach($rows as $id=>$v) $out[$id]=[
        'name'=>$v[0],'start'=>$v[1],'end'=>$v[2],'theme'=>$v[3],'greeting'=>$v[4],
        'before'=>$v[5],'priority'=>$v[6],'motion'=>$v[7],'enabled'=>1,
        'rule'=>$id==='easter'?'easter':'fixed','offset_start'=>-2,'offset_end'=>0,
    ];
    return $out;
}
function pv_holiday_int($v,int $min,int $max): int {
    if ((!is_int($v)&&!is_string($v))||!preg_match('/\A-?\d{1,5}\z/',(string)$v)) throw new InvalidArgumentException('Некорректное число.');
    $n=(int)$v;
    if($n<$min||$n>$max) throw new InvalidArgumentException('Число вне допустимого диапазона.');
    return $n;
}
function pv_holiday_text($v,int $max,bool $required=false): string {
    if(!is_string($v)||!preg_match('//u',$v)) throw new InvalidArgumentException('Некорректный текст.');
    $v=trim($v);
    if(preg_match('/[\x00-\x1f\x7f]/u',$v)||mb_strlen($v,'UTF-8')>$max||($required&&$v==='')) throw new InvalidArgumentException('Проверьте длину текста и обязательные поля.');
    return $v;
}
function pv_holiday_day($v): string {
    if(!is_string($v)||!preg_match('/\A(\d{2})\.(\d{2})\z/',$v,$m)||!checkdate((int)$m[2],(int)$m[1],2001)) throw new InvalidArgumentException('Дата должна быть в формате ДД.ММ, например 08.03. 29.02 не поддерживается.');
    return $v;
}
function pv_holiday_validate(array $v): array {
    $theme=$v['theme']??'';
    $rule=$v['rule']??'';
    if(!is_string($theme)||!isset(pv_holiday_themes()[$theme])||!in_array($rule,['fixed','easter'],true)) throw new InvalidArgumentException('Выберите дизайн и тип даты.');
    $a=pv_holiday_int($v['offset_start']??-2,-30,30);
    $b=pv_holiday_int($v['offset_end']??0,-30,30);
    if($rule==='easter'&&$a>$b) throw new InvalidArgumentException('Начало периода не может быть позже окончания.');
    return [
        'name'=>pv_holiday_text($v['name']??'',80,true),
        'start'=>pv_holiday_day($v['start']??'01.01'),
        'end'=>pv_holiday_day($v['end']??'01.01'),
        'theme'=>$theme,'greeting'=>pv_holiday_text($v['greeting']??'',160,true),
        'before'=>pv_holiday_text($v['before']??'',160),
        'priority'=>pv_holiday_int($v['priority']??50,0,1000),
        'motion'=>pv_holiday_int($v['motion']??1,0,2),
        'enabled'=>pv_holiday_int($v['enabled']??0,0,1),
        'rule'=>$rule,'offset_start'=>$a,'offset_end'=>$b,
    ];
}
function pv_holiday_easter(int $year): DateTimeImmutable {
    // Orthodox Easter by Julian computus, converted to Gregorian calendar.
    $a=$year%4;$b=$year%7;$c=$year%19;
    $d=(19*$c+15)%30;$e=(2*$a+4*$b-$d+34)%7;
    // Keep the remainder nonnegative.
    $e=($e+7)%7;
    $month=intdiv($d+$e+114,31);$day=($d+$e+114)%31+1;
    $delta=intdiv($year,100)-intdiv($year,400)-2;
    return pv_holiday_today()->setDate($year,$month,$day)->modify('+'.$delta.' days');
}
function pv_holiday_range(array $v,int $year): array {
    if($v['rule']==='easter'){
        $e=pv_holiday_easter($year);
        return [$e->modify(sprintf('%+d days',$v['offset_start'])),$e->modify(sprintf('%+d days',$v['offset_end']))];
    }
    [$sd,$sm]=array_map('intval',explode('.',$v['start']));
    [$ed,$em]=array_map('intval',explode('.',$v['end']));
    $wrap=($sm*100+$sd)>($em*100+$ed);
    return [pv_holiday_today()->setDate($year,$sm,$sd),pv_holiday_today()->setDate($year+($wrap?1:0),$em,$ed)];
}
function pv_holiday_period(array $v,DateTimeImmutable $today): array {
    $y=(int)$today->format('Y');
    foreach([$y-1,$y,$y+1] as $year){
        [$a,$b]=pv_holiday_range($v,$year);
        if($b >= $today) return [$a,$b];
    }
    return pv_holiday_range($v,$y+1);
}
function pv_holiday_load($db): array {
    $out=['enabled'=>true,'events'=>pv_holiday_defaults(),'available'=>false];
    if(!$db instanceof mysqli) return $out;
    try {
        $table=mysqli_query($db,"SHOW TABLES LIKE 'pv_holiday_calendar'");
        if(!$table) return $out;
        $exists=mysqli_num_rows($table)>0;mysqli_free_result($table);
        if(!$exists){$out['available']=true;return $out;}
        $q=mysqli_query($db,'SELECT event_id, config_json FROM pv_holiday_calendar ORDER BY event_id');
        if(!$q) return $out;
        while($row=mysqli_fetch_assoc($q)){
            $id=$row['event_id'];$v=json_decode($row['config_json'],true);
            if($id==='master'){$out['enabled']=($v===true);continue;}
            if(!is_array($v)||!preg_match('/\A(?:[a-z][a-z0-9_]{0,30}|custom_[a-f0-9]{16})\z/',$id)) continue;
            try {$out['events'][$id]=pv_holiday_validate($v);} catch(InvalidArgumentException $e){error_log('Pivland: invalid holiday setting '.$id);}
        }
        mysqli_free_result($q);$out['available']=true;
    } catch(Throwable $e){error_log('Pivland: holiday calendar read failed');}
    return $out;
}
function pv_holiday_admin_allowed($db): bool {
    if(!$db instanceof mysqli||empty($_SESSION['pv_auth_v2'])||($_SESSION['user']['role']??'')!=='admin'||empty($_SESSION['user']['cabinet_password_verified'])) return false;
    $id=(int)($_SESSION['user']['id']??0);
    if($id<=0) return false;
    try {
        $s=mysqli_prepare($db,"SELECT id FROM users WHERE id=? AND role='admin'");
        if(!$s) return false;
        mysqli_stmt_bind_param($s,'i',$id);
        $ok=mysqli_stmt_execute($s);
        $r=$ok?mysqli_stmt_get_result($s):false;
        $allowed=$r&&mysqli_fetch_assoc($r);
        mysqli_stmt_close($s);return (bool)$allowed;
    }catch(Throwable $e){return false;}
}
function pv_holiday_select(array $data,DateTimeImmutable $today,?string $preview=null): ?array {
    if($preview==='none') return null;
    if($preview!==null && isset($data['events'][$preview])){
        $v=$data['events'][$preview];$v['id']=$preview;$v['preview']=true;return $v;
    }
    if(!$data['enabled']) return null;
    $best=null;
    foreach($data['events'] as $id=>$v){
        if(!$v['enabled']) continue;
        [$a,$b]=pv_holiday_period($v,$today);
        if($today<$a||$today>$b) continue;
        if($best===null||$v['priority']>$best['priority']||($v['priority']===$best['priority']&&strcmp($id,$best['id'])<0)){
            $best=$v;$best['id']=$id;$best['preview']=false;
        }
    }
    return $best;
}
function pv_holiday_current($db): ?array {
    $data=pv_holiday_load($db);$preview=$_GET['holiday_preview']??null;
    if(!is_string($preview)||!pv_holiday_admin_allowed($db)) $preview=null;
    return pv_holiday_select($data,pv_holiday_today(),$preview);
}
function pv_holiday_greeting(array $v,DateTimeImmutable $today): string {
    $year=(int)$today->format('Y');$text=$v['greeting'];
    if($v['theme']==='newyear'&&(int)$today->format('n')===12){
        $year++;
        if($v['before']!=='') $text=$v['before'];
    }
    return str_replace('{year}',(string)$year,$text);
}
function pv_holiday_e($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function pv_holiday_save($db,string $id,$value): void {
    if(!mysqli_query($db,"CREATE TABLE IF NOT EXISTS pv_holiday_calendar (event_id VARCHAR(40) PRIMARY KEY, config_json TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) throw new RuntimeException('Не удалось создать таблицу календаря.');
    $json=json_encode($value,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $s=mysqli_prepare($db,'INSERT INTO pv_holiday_calendar(event_id,config_json) VALUES(?,?) ON DUPLICATE KEY UPDATE config_json=VALUES(config_json)');
    if(!$s) throw new RuntimeException('Не удалось сохранить настройки.');
    mysqli_stmt_bind_param($s,'ss',$id,$json);
    $ok=mysqli_stmt_execute($s);mysqli_stmt_close($s);
    if(!$ok) throw new RuntimeException('Не удалось сохранить настройки.');
}
