<?php
// Included only after the cabinet session and feature-access checks.
if (!isset($native_v3,$user_id,$db)||!$native_v3) {http_response_code(404);exit;}
if ($_SERVER['REQUEST_METHOD']==='POST') pv_native_reply($error?400:200,['success'=>!$error,'message'=>$error?:($message?:'Готово')]);
$pick=static function(array $row,array $keys): array {return array_intersect_key($row,array_flip($keys));};
$out=['success'=>true,'native_csrf'=>$_SESSION['native_v3_csrf'],'sections'=>pv_cabinet_sections($db, false),'tab'=>$active_tab];
switch($active_tab) {
case 'loyalty':
    $out['card_status']=$loyalty_unavailable?'error':(!$real_card?'unlinked':((int)$real_card['is_active']===1&&!empty($real_card['barcode'])?'ok':'inactive'));
    // Keep nullable fields for installed clients, but never transmit live wallet values.
    $out['card']=$out['card_status']==='ok'?['barcode'=>$real_card['barcode'],'cashback_percent'=>null,'bonus_balance'=>null]:null;
    $out['wallet_values_visible']=false;
    $out['cashback_levels']=pv_cashback_levels();
    $out['link_csrf']=$_SESSION['loyalty_csrf'];
    $out['categories']=$loyalty_categories;
    $out['promos']=array_map(static function($p)use($pick){
        $r=$pick($p,['title','description','reward_value','reward_type','starts_at','expires_at','display_status','show_qr']);
        if(!empty($p['show_qr'])) $r['code']=(string)$p['code'];
        return $r;
    },$loyalty_active_promos);
    $out['archive']=array_map(static function($p)use($pick){
        $r=$pick($p,['title','description','reward_value','reward_type','archive_label']);
        $r['archive_date']=$p['archive_date']?$p['archive_date']->format('d.m.Y'):null;
        return $r;
    },$loyalty_archived_promos);
    break;
case 'drink':
    $out['drink']=$favorite_drink?$pick($favorite_drink,['product_id','product_name','image','discount_percent','change_available_at']):null;
    $out['can_change']=!$favorite_drink||empty($favorite_drink['change_available_at'])||strtotime($favorite_drink['change_available_at'])<=time();
    $out['products']=$favorite_drink_products;
    $out['rewards']=$favorite_drink_rewards;
    break;
case 'lottery':
    try{$state=lottery_ui_state(lottery_state($user_id));unset($state['test'],$state['gift']);$out['lottery']=$state;$out['lottery_csrf']=lottery_csrf();}
    catch(Throwable $e){error_log('Native lottery: '.get_class($e));$out['lottery']=['available'=>false,'reason'=>'Розыгрыш временно недоступен.','left'=>0];}
    break;
case 'receipts':
    $out['receipts']=$receipt_rows;$out['more']=$receipt_more;$out['page']=$receipt_page;$out['receipt_error']=$receipt_error;
    break;
case 'favorites':
    foreach($favorites_list as &$f){if(!$prices_enabled)unset($f['price']);$f['stock_count']=$favorites_stock_summary[(int)$f['id']]['cnt']??0;$f['low_stock_count']=$favorites_stock_summary[(int)$f['id']]['low_cnt']??0;}unset($f);
    $out['favorites']=$favorites_list;
    break;
case 'profile':
    $out['profile']=$real_card&&(int)$real_card['is_active']===1?$profile_display:null;
    $out['profile_csrf']=profile_csrf();
    $out['request_status']=$profile_request['status']??null;
    $out['can_submit']=$profile_available&&$out['profile']&&!in_array($out['request_status'],['pending','approved'],true);
    break;
case 'security': break;
}
pv_native_reply(200,$out);
