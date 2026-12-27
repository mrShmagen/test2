<?php
// The same customer cabinet menu is used by all navigation surfaces.
require_once __DIR__.'/cabinet_access.php';

function pv_cabinet_sections($db, bool $includeWebOnly = true): array {
    $sections = [
        'loyalty'=>['Карта и достижения','chart-line'],
        'promos'=>['Мои промокоды','ticket'],
        'drink'=>['Любимый напиток','beer-mug-empty'],
        'lottery'=>['Розыгрыш','gift'],
        'receipts'=>['Мои баллы','coins'],
        'team'=>['Моя команда','users'],
        'gold'=>['Золото и биржа','scale-balanced'],
        'brewery'=>['Пивзавод','industry'],
        'favorites'=>['Избранное','heart'],
        'profile'=>['Профиль','id-card'],
        'security'=>['Безопасность','key'],
    ];
    if (!pv_site_feature_enabled($db, 'cabinet_progress_enabled')) $sections['loyalty'] = ['Моя карта','credit-card'];
    foreach (['drink'=>'cabinet_drink_enabled','lottery'=>'cabinet_lottery_enabled','receipts'=>'cabinet_receipts_enabled'] as $tab=>$key) {
        if (!pv_site_feature_enabled($db, $key)) unset($sections[$tab]);
    }
    // The existing native app does not yet have these web interfaces.
    if (!$includeWebOnly || !pv_site_feature_enabled($db, 'cabinet_referrals_enabled')) unset($sections['team']);
    if (!$includeWebOnly || !pv_site_feature_enabled($db, 'cabinet_economy_enabled')) unset($sections['gold'], $sections['brewery']);
    return $sections;
}
function pv_cabinet_menu_links($db, string $class='', string $active=''): string {
    $out='';
    foreach(pv_cabinet_sections($db) as $tab=>$item){
        $current=$tab===$active;
        $cls=trim($class.($current?' active':''));
        $out.='<a href="cabinet.php?tab='.$tab.'"'.($cls!==''?' class="'.htmlspecialchars($cls,ENT_QUOTES,'UTF-8').'"':'').($current?' aria-current="page"':'').'><i class="fa-solid fa-'.$item[1].'"></i> <span>'.htmlspecialchars($item[0],ENT_QUOTES,'UTF-8').'</span></a>'."\n";
    }
    return $out;
}
