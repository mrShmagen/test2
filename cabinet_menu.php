<?php
// The same customer cabinet menu is used by all navigation surfaces.
function pv_cabinet_sections(): array {
    return [
        'loyalty'=>['Прогресс и промокоды','chart-line'],
        'drink'=>['Любимый напиток','beer-mug-empty'],
        'lottery'=>['Розыгрыш','gift'],
        'receipts'=>['Мои баллы','coins'],
        'favorites'=>['Избранное','heart'],
        'profile'=>['Профиль','id-card'],
        'security'=>['Безопасность','key'],
    ];
}
function pv_cabinet_menu_links(string $class='', string $active=''): string {
    $out='';
    foreach(pv_cabinet_sections() as $tab=>$item){
        $current=$tab===$active;
        $cls=trim($class.($current?' active':''));
        $out.='<a href="cabinet.php?tab='.$tab.'"'.($cls!==''?' class="'.htmlspecialchars($cls,ENT_QUOTES,'UTF-8').'"':'').($current?' aria-current="page"':'').'><i class="fa-solid fa-'.$item[1].'"></i> <span>'.htmlspecialchars($item[0],ENT_QUOTES,'UTF-8').'</span></a>'."\n";
    }
    return $out;
}
