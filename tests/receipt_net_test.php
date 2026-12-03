<?php
// Run from the repository root: php tests/receipt_net_test.php
define('DB_NAME','receipt_test');
require dirname(__DIR__).'/lottery.php';
function row(string $id,float $amount,int $return=0,int $cancel=0,?string $original=null,array $items=[],string $store='a'): array {
    $payload=[];foreach($items as $code=>$quantity)$payload[]=['code'=>$code,'quantity'=>$quantity];
    return ['receipt_guid'=>$id,'store_guid'=>$store,'eligible_amount'=>$amount,'is_return'=>$return,'is_cancelled'=>$cancel,'original_receipt_guid'=>$original,'lottery_items_json'=>json_encode($payload)];
}
function check(string $name,array $rows,int $units,float $amount,int $boost=0,int $unresolved=0): void {
    $r=lottery_receipt_net($rows,500,['X']);
    if ($r['units']!==$units||abs($r['amount']-$amount)>0.001||$r['boost']!==$boost||$r['unresolved']!==$unresolved) {
        throw new RuntimeException($name.': '.json_encode($r));
    }
    echo "OK $name\n";
}
$a=row('a',1800,0,0,null,['X'=>3]);
$b=row('b',500,1,0,'a',['X'=>1]);
$c=row('c',400,1,0,'a',['X'=>1]);
check('sale',[$a],3,1800,3);
check('partial return',[$a,$b],2,1300,2);
check('multiple returns',[$a,$b,$c],1,900,1);
$c['is_cancelled']=1;
check('cancel return',[$a,$b,$c],2,1300,2);
check('full return',[$a,row('d',1800,1,0,'a',['X'=>3])],0,0);
$a['is_cancelled']=1;
check('cancel sale',[$a,$b],0,0);
check('per receipt rounding',[row('a',510),row('b',990),row('c',1500)],5,3000);
check('below threshold after return',[row('a',500,0,0,null,['X'=>2]),row('b',1,1,0,'a')],0,499);
check('only tobacco returned',[row('a',800,0,0,null,['X'=>2]),row('b',0,1,0,'a')],1,800,2);
check('unlinked single sale',[row('a',1000),row('b',500,1)],1,500);
check('ambiguous unlinked return',[row('a',1000),row('b',500),row('c',500,1)],0,1000,0,1);
check('explicit missing original',[row('a',1000),row('b',500,1,0,'missing')],0,500,0,1);
check('other store unaffected',[row('a',1000),row('b',500),row('c',500,1),row('d',500,0,0,null,[],'b')],1,1500,0,1);
echo "All receipt net tests passed.\n";
