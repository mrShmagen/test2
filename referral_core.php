<?php
/** Pure referral calculation. Amounts are integer kopecks, rates are basis points. */
const PV_REF_BASE_RATES = [300,600,900,1200,1500,1700,1800];
const PV_REF_LEADER_RATES = [100,60,40];
const PV_REF_RANKS = ['Участник','Бронзовый','Серебряный','Золотой','Платиновый','Рубиновый','Изумрудный','Директор'];
const PV_REF_DIRECTOR_TITLES = [0=>'Директор',1=>'Старший директор',2=>'Золотой директор',3=>'Старший золотой директор',4=>'Сапфировый директор',6=>'Бриллиантовый директор',8=>'Старший бриллиантовый директор',10=>'Двойной бриллиантовый директор',12=>'Исполнительный директор',15=>'Золотой исполнительный директор',18=>'Сапфировый исполнительный директор',21=>'Бриллиантовый исполнительный директор',24=>'Президент'];

function pv_ref_now(): string {return (new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->format('Y-m-d H:i:s');}
function pv_ref_month(string $value): string {
    if (!preg_match('/\A(20\d{2})-(0[1-9]|1[0-2])-01\z/D',$value)) throw new InvalidArgumentException('Некорректный месяц.');
    return $value;
}
function pv_ref_next_month(string $month): string {
    return (new DateTimeImmutable(pv_ref_month($month),new DateTimeZone('Europe/Moscow')))->modify('+1 month')->format('Y-m-d');
}
function pv_ref_defaults(): array {
    return ['personal'=>1500, 'thresholds'=>[5000,15000,30000,60000,100000,150000,250000], 'categories'=>[]];
}
function pv_ref_config(array $input): array {
    $integer = static function($v,int $min,int $max): int {
        $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
        if($n===false) throw new InvalidArgumentException('Укажите целые суммы и корректные категории.');
        return $n;
    };
    $personal=$integer($input['personal']??null,1,1000000);
    $raw=$input['thresholds']??null;
    if(!is_array($raw)||count($raw)!==count(PV_REF_BASE_RATES)) throw new InvalidArgumentException('Укажите все пороги.');
    $thresholds=[];$last=0;
    foreach($raw as $v) {
        $n=$integer($v,1,100000000);
        if($n<=$last) throw new InvalidArgumentException('Пороги должны строго возрастать.');
        $thresholds[]=$last=$n;
    }
    $categories=[];
    if(!is_array($input['categories']??null)) throw new InvalidArgumentException('Выберите категории.');
    foreach($input['categories'] as $v) $categories[]=$integer($v,1,2147483647);
    $categories=array_values(array_unique($categories));sort($categories,SORT_NUMERIC);
    return compact('personal','thresholds','categories');
}
function pv_ref_cents($v): ?int {
    if(!is_numeric($v)||!is_finite((float)$v)||abs((float)$v)>1000000000000) return null;
    return (int)round(abs((float)$v)*100);
}
function pv_ref_fraction(int $cents,int $bp): int {
    // Floor each contribution, so rounding never breaks the total fund cap.
    return intdiv($cents,10000)*$bp+intdiv(($cents%10000)*$bp,10000);
}
/** Return null for an unclassifiable receipt, never use today's catalog prices. */
function pv_ref_receipt_amount(array $row,array $draftSkus): ?int {
    $total=pv_ref_cents($row['total_amount']??null);$bonus=pv_ref_cents($row['bonus_spent']??null);
    if($total===null||$bonus===null) return null;
    $items=json_decode($row['lottery_items_json']??'',true);
    if(!is_array($items)||!$items) return null;
    $draft=0;$allDraft=true;$anyDraft=false;$allPriced=true;$sum=0;
    foreach($items as $item) {
        if(!is_array($item)||!is_string($item['code']??null)||trim($item['code'])===''||!is_numeric($item['quantity']??null)||(float)$item['quantity']<=0) return null;
        $matches=isset($draftSkus[trim($item['code'])]);
        $allDraft=$allDraft&&$matches;$anyDraft=$anyDraft||$matches;
        $line=pv_ref_cents($item['line_amount']??null);
        if($line===null) $allPriced=false;
        else {$sum+=$line;if($matches)$draft+=$line;}
    }
    if(!$anyDraft) return 0;
    if($allDraft && !$allPriced && pv_ref_cents($row['tobacco_amount']??null)===0) {
        $amount=max(0,$total-$bonus);
    } elseif($allPriced && (abs($sum-$total)<=1 || abs($sum-$total-$bonus)<=1)) {
        // Exact position sums; conservatively deduct all redeemed points from the eligible part.
        $amount=max(0,min($draft-$bonus,$total-$bonus));
    } else return null;
    return !empty($row['is_return'])?-$amount:$amount;
}
/**
 * Every buyer's eligible turnover is split among qualified sponsors by increasing
 * differential rates (max 18%) + up to 2% for three independent director generations.
 * Own purchases qualify but never generate own referral bonuses.
 * No arbitrary depth limit; processing is linear in tree size + rate-change events.
 */
function pv_ref_calculate(array $members,array $personal,array $config): array {
    $data=[];$children=[];
    ksort($members,SORT_NUMERIC);
    foreach($members as $id=>$m) {
        $id=(int)$id;$parent=(int)($m['sponsor_id']??0);
        // A sponsor existed before a new member: immutable and strictly lower ID.
        if($parent>0&&($parent>=$id||!isset($members[$parent]))) $parent=0;
        $p=max(0,(int)($personal[$id]??0));
        $data[$id]=['parent'=>$parent,'personal'=>$p,'group'=>$p,'personal_group'=>$p,'members'=>0,'active_members'=>0,'qualified'=>$p>=$config['personal']*100 && !empty($m['has_card']),'rate'=>0,'director_branches'=>0,'rank'=>'Участник','bonus'=>0,'leadership'=>0];
        if($parent) $children[$parent][]=$id;
    }
    foreach(array_reverse(array_keys($data)) as $id) {
        $d=&$data[$id];
        // Independent director groups detach from the personal group. The team
        // turnover still contains them, but the normal differential qualification doesn't.
        foreach($children[$id]??[] as $child) {
            if($data[$child]['contains_director']) $d['director_branches']++;
            if($data[$child]['rate']!==1800) $d['personal_group']+=$data[$child]['personal_group'];
        }
        if($d['qualified']) {
            foreach($config['thresholds'] as $i=>$n) if($d['personal_group']>=$n*100) {$d['rate']=PV_REF_BASE_RATES[$i];$d['rank']=PV_REF_RANKS[$i+1];}
            // A senior director needs a separate director branch and at least 20%
            // of the top personal-group threshold, or two independent director branches.
            $seniorMinimum=intdiv($config['thresholds'][count($config['thresholds'])-1]*100+4,5);
            if($d['director_branches']>=2||($d['director_branches']===1&&$d['personal_group']>=$seniorMinimum)) {$d['rate']=1800;$d['rank']='Директор';}
        }
        $d['contains_director']=$d['rate']===1800||$d['director_branches']>0;
        if($d['rate']===1800) foreach(PV_REF_DIRECTOR_TITLES as $n=>$title) if($d['director_branches']>=$n) $d['rank']=$title;
        if($d['parent']) {
            $p=&$data[$d['parent']];
            $p['group']+=$d['group'];$p['members']+=1+$d['members'];$p['active_members']+=($d['personal']>0?1:0)+$d['active_members'];
            unset($p);
        }
        unset($d);
    }
    // Precompute nearest qualified sponsors at each differential step and up to three
    // director ancestors. Each buyer starts with zero (no personal team payout).
    $paths=[];$directors=[];
    foreach($data as $id=>$d) {
        $parent=$d['parent'];
        $path=$parent?($paths[$parent]??[]):[];
        $heads=$parent?($directors[$parent]??[]):[];
        if($parent && $data[$parent]['rate']>0) {
            $rate=$data[$parent]['rate'];
            $higher=[];foreach($path as $ancestor) if($data[$ancestor]['rate']>$rate) $higher[]=$ancestor; $path=$higher;
            array_unshift($path,$parent);
            if($rate===1800) {array_unshift($heads,$parent);$heads=array_slice($heads,0,4);}
        }
        $paths[$id]=$path;$directors[$id]=$heads;
        $volume=$d['personal'];if(!$volume) continue;
        $paidRate=0;
        foreach($path as $ancestor) {
            $rate=$data[$ancestor]['rate'];
            $data[$ancestor]['bonus']+=pv_ref_fraction($volume,$rate-$paidRate);$paidRate=$rate;
        }
        // Director nearest the buyer earns the normal differential. Higher qualified
        // directors receive leadership from successive independent director groups.
        foreach(array_slice($heads,1,3) as $i=>$ancestor) {
            $amount=pv_ref_fraction($volume,PV_REF_LEADER_RATES[$i]);
            $data[$ancestor]['bonus']+=$amount;$data[$ancestor]['leadership']+=$amount;
        }
    }
    return ['members'=>$data,'children'=>$children];
}
