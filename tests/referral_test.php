<?php
require_once __DIR__.'/../referral_core.php';
function ref_eq($actual,$expected,string $name): void {
    if($actual!==$expected)throw new RuntimeException($name.' expected '.var_export($expected,true).' actual '.var_export($actual,true));
    echo "PASS: $name\n";
}
function ref_members(array $parents): array {
    $out=[];foreach($parents as $id=>$p)$out[$id]=['sponsor_id'=>$p,'has_card'=>true];return $out;
}
$config=pv_ref_config(['personal'=>100,'thresholds'=>[100,200,300,400,500,600,700],'categories'=>[1]]);
ref_eq(pv_ref_month('2026-12-01'),'2026-12-01','month valid');
ref_eq(pv_ref_next_month('2026-12-01'),'2027-01-01','calendar year boundary');
try {pv_ref_config(['personal'=>1,'thresholds'=>[1,2,3,4,5,6,6],'categories'=>[1]]);throw new LogicException('invalid tier accepted');} catch(InvalidArgumentException $expected){}
$receipt=['total_amount'=>'1000.00','bonus_spent'=>'50.00','tobacco_amount'=>'0.00','is_return'=>0,'lottery_items_json'=>json_encode([['code'=>'draft','quantity'=>2]])];
ref_eq(pv_ref_receipt_amount($receipt,['draft'=>true]),95000,'pure draft receipt minus redeemed points');
$receipt['lottery_items_json']=json_encode([['code'=>'draft','quantity'=>2],['code'=>'snack','quantity'=>1]]);
ref_eq(pv_ref_receipt_amount($receipt,['draft'=>true]),null,'mixed legacy receipt not estimated');
$receipt['lottery_items_json']=json_encode([['code'=>'draft','quantity'=>2,'line_amount'=>'800.00'],['code'=>'snack','quantity'=>1,'line_amount'=>'200.00']]);
ref_eq(pv_ref_receipt_amount($receipt,['draft'=>true]),75000,'mixed receipt with actual line amounts');
$receipt['is_return']=1;
ref_eq(pv_ref_receipt_amount($receipt,['draft'=>true]),-75000,'return subtracts net amount');
$receipt['total_amount']='1200';
ref_eq(pv_ref_receipt_amount($receipt,['draft'=>true]),null,'line sum mismatch excluded');
$members=ref_members([1=>0,2=>1,3=>2]);
$data=pv_ref_calculate($members,[1=>10000,2=>10000,3=>10000],$config)['members'];
ref_eq($data[1]['rate'],900,'root rate from group');
ref_eq($data[2]['rate'],600,'child rate from group');
ref_eq($data[3]['rate'],300,'buyer rate for their future team');
ref_eq($data[2]['bonus'],600,'nearest qualified sponsor on buyer purchase');
ref_eq($data[1]['bonus'],1200,'root receives own branch differential plus first-line purchase');
ref_eq($data[3]['bonus'],0,'no own referral reward');
$data=pv_ref_calculate($members,[1=>10000,2=>9999,3=>10000],$config)['members'];
ref_eq($data[2]['bonus'],0,'unqualified sponsor earns zero');
ref_eq($data[1]['bonus'],1199,'inactive sponsor compressed, root receives own rate');
$members=ref_members([1=>0,2=>1,3=>2,4=>3,5=>4,6=>5]);
$data=pv_ref_calculate($members,array_fill_keys(array_keys($members),100000),$config)['members'];
// In a chain, every buyer (other than root) has an eligible 18% sponsor.
// For deepest buyer, 18+1+0.6+0.4 = 20%; fifth director receives nothing further.
ref_eq($data[5]['bonus'],18000,'nearest director base');
ref_eq($data[4]['leadership'],1000,'first leadership generation');
ref_eq($data[3]['leadership'],1600,'first and second leadership generation across 2 buyers');
ref_eq($data[1]['director_branches'],1,'one deep branch is one director leg');
ref_eq($data[1]['rank'],'Старший директор','director title requires independent legs');
$members=ref_members([1=>0,2=>1,3=>1,4=>1,5=>1]);
$data=pv_ref_calculate($members,array_fill_keys(array_keys($members),100000),$config)['members'];
ref_eq($data[1]['rank'],'Сапфировый директор','four independent director legs');
ref_eq($data[1]['personal_group'],100000,'independent director groups detach from ordinary qualification turnover');
$members[1]['has_card']=false;
$data=pv_ref_calculate($members,array_fill_keys(array_keys($members),100000),$config)['members'];
ref_eq($data[1]['bonus'],0,'inactive card cannot qualify');
// Compare optimized tree calculation against a straightforward per-buyer walk.
mt_srand(26);
for($iteration=0;$iteration<80;$iteration++){
    $parents=[];$spend=[];
    for($i=1;$i<=150;$i++) {$parents[$i]=mt_rand(0,$i-1);$spend[$i]=mt_rand(0,200000);}
    $members=ref_members($parents);
    foreach($members as &$member) $member['has_card']=mt_rand(0,5)!==0;
    unset($member);
    $d=pv_ref_calculate($members,$spend,$config)['members'];
    $expected=array_fill_keys(array_keys($members),0);
    foreach($d as $id=>$row){
        $highest=0;$leader=0;$budget=0;$ancestor=$row['parent'];
        while($ancestor){
            $rate=$d[$ancestor]['rate'];
            if($rate>$highest){$a=pv_ref_fraction($row['personal'],$rate-$highest);$expected[$ancestor]+=$a;$budget+=$a;$highest=$rate;}
            if($rate===1800){
                if($leader>=1&&$leader<=3){$a=pv_ref_fraction($row['personal'],PV_REF_LEADER_RATES[$leader-1]);$expected[$ancestor]+=$a;$budget+=$a;}
                $leader++;
            }
            $ancestor=$d[$ancestor]['parent'];
        }
        if($budget>pv_ref_fraction($row['personal'],2000))throw new RuntimeException('20% fund exceeded');
    }
    foreach($d as $id=>$row)if($expected[$id]!==$row['bonus'])throw new RuntimeException('Tree mismatch');
}
echo "PASS: 80 randomized trees; differential and generation awards match reference and each purchase stays within 20%\n";
