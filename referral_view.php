<?php
if (!isset($user_id,$active_tab,$db)||$active_tab!=='team'||!pv_site_feature_enabled($db,'cabinet_referrals_enabled'))return;
require_once __DIR__.'/referral.php';
$teamError=false;$teamMember=null;$team=null;
try {
    $teamDb=pv_ref_db();
    $teamMember=pv_ref_query($teamDb,'SELECT * FROM referral_members WHERE user_id=?',[$user_id])->fetch(PDO::FETCH_ASSOC);
    $teamCurrent=substr(pv_ref_now(),0,7).'-01';
    $teamMonth=pv_ref_month(is_string($_GET['month']??null)?$_GET['month']:$teamCurrent);
    if($teamMonth>$teamCurrent)$teamMonth=$teamCurrent;
    if($teamMember) {
        $teamReport=pv_ref_report($teamDb,loyalty1c_db(),$teamMonth);
        $team=$teamReport['members'][$user_id]??null;
    }
} catch(Throwable $e){$teamError=true;error_log('Referral cabinet: '.get_class($e));}
?>
<div class="cabinet-panel active">
    <div class="cabinet-panel-header"><h2><i class="fa-solid fa-users" style="color:var(--gold-primary,#f59e0b)"></i> Моя команда</h2><p>Приглашайте друзей и получайте командные бонусы за покупки.</p></div>
    <style>
    .pv-team-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:12px;margin:16px 0}
    .pv-team-card{padding:16px;border:1px solid rgba(145,145,145,.28);border-radius:16px;background:var(--bg-card,rgba(145,145,145,.06));min-width:0}
    .pv-team-card small{display:block;color:var(--text-secondary,#888);font-size:.82rem;margin-bottom:5px}
    .pv-team-card strong{font-size:clamp(1.15rem,4vw,1.7rem);overflow-wrap:anywhere}
    .pv-team-rank{border:1px solid rgba(217,163,52,.5);border-radius:18px;padding:18px;background:linear-gradient(120deg,rgba(217,163,52,.15),transparent)}
    .pv-team-bar{height:9px;background:rgba(145,145,145,.24);border-radius:10px;overflow:hidden;margin:12px 0}
    .pv-team-bar span{height:100%;display:block;background:linear-gradient(90deg,#d9a334,#f5c65d);border-radius:10px}
    .pv-team-branch{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:12px 0;border-bottom:1px solid rgba(145,145,145,.22);flex-wrap:wrap}
    .pv-team-note{font-size:.84rem;color:var(--text-secondary,#888)}
    </style>
    <?php if($teamError): ?><div class="alert alert-warning">Данные команды временно недоступны. Попробуйте позже.</div>
    <?php elseif(!$teamMember): ?>
        <div class="pv-team-rank"><h3>Создайте свою команду</h3><p>Участие бесплатное. Приглашённые клиенты закрепляются за вами при регистрации. Бонусы зависят от оборота всей структуры, личной квалификации и ставок участников.</p>
        <?php if(($_SESSION['user']['role']??'')==='user'): ?><form method="post" action="cabinet.php?tab=team"><?=pv_csrf_input()?><button class="btn btn-primary" name="referral_join" value="1">Вступить в программу</button></form>
        <?php else: ?><p>Для участия используйте клиентский аккаунт.</p><?php endif; ?></div>
    <?php else: ?>
        <div class="pv-team-card">
            <h3>Пригласить друга</h3>
            <button type="button" class="loyalty-qr-open" style="margin:10px 0" data-qr="<?=pv_ref_e('https://app.pivland.ru/new4/?ref='.$teamMember['invite_code'])?>" aria-label="Увеличить QR приглашения"></button>
            <label class="form-label" for="pv-team-invite">Ваша персональная ссылка</label>
            <div style="display:flex;gap:8px;flex-wrap:wrap"><input readonly class="form-control" id="pv-team-invite" style="flex:1;min-width:140px" value="<?=pv_ref_e('https://app.pivland.ru/new4/?ref='.$teamMember['invite_code'])?>"><button class="btn btn-primary" type="button" id="pv-team-copy">Копировать</button></div>
            <script>document.getElementById('pv-team-copy').addEventListener('click',async function(){const input=document.getElementById('pv-team-invite');try{await navigator.clipboard.writeText(input.value);this.textContent='Скопировано';}catch(e){input.select();this.textContent='Выделено';}});</script>
        </div>
        <form method="get" action="cabinet.php" style="display:flex;align-items:end;gap:8px;flex-wrap:wrap;margin:15px 0"><input type="hidden" name="tab" value="team"><label class="form-label">Месяц <input class="form-control" type="month" value="<?=pv_ref_e(substr($teamMonth,0,7))?>" max="<?=substr($teamCurrent,0,7)?>" onchange="this.form.elements.month.value=this.value+'-01'"></label><input type="hidden" name="month" value="<?=pv_ref_e($teamMonth)?>"><button class="btn btn-secondary">Показать</button></form>
        <?php if($team && $teamReport['config']): $cfg=$teamReport['config'];$goal=$cfg['personal']*100;$percent=min(100,(int)floor($team['personal']/$goal*100)); ?>
            <div class="pv-team-rank">
                <small>Квалификация за <?=pv_ref_e(substr($teamMonth,0,7))?></small>
                <h3 style="font-size:1.55rem"><i class="fa-solid fa-medal"></i> <?=pv_ref_e($team['rank'])?> · <?=$team['rate']/100?>%</h3>
                <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap"><span>Личные покупки</span><strong><?=pv_ref_money($team['personal'])?> / <?=pv_ref_money($goal)?> ₽</strong></div>
                <div class="pv-team-bar" role="progressbar" aria-label="Личная квалификация" aria-valuenow="<?=$percent?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?=$percent?>%"></span></div>
                <p><?=$team['qualified']?'Квалификация выполнена':(!$team['qualified']&&$team['personal']>=$goal?'Нужна активная привязанная карта':'До квалификации '.pv_ref_money(max(0,$goal-$team['personal'])).' ₽')?></p>
            </div>
            <div class="pv-team-grid">
                <div class="pv-team-card"><small>Участников команды</small><strong><?=$team['members']?></strong><small>Активных: <?=$team['active_members']?></small></div>
                <div class="pv-team-card"><small>Групповой оборот</small><strong><?=pv_ref_money($team['group'])?> ₽</strong><small>Личная группа: <?=pv_ref_money($team['personal_group'])?> ₽ · <?=pv_ref_money(intdiv($team['personal_group'],100))?> ББ</small></div>
                <div class="pv-team-card"><small>Расчётные бонусы</small><strong style="color:var(--gold-primary,#d9a334)"><?=pv_ref_money($team['bonus'])?> Б</strong><small>В том числе лидерские: <?=pv_ref_money($team['leadership'])?> Б</small></div>
                <div class="pv-team-card"><small>Подтверждено в 1С</small><strong><?=pv_ref_money($teamReport['transfers'][$user_id]??0)?> Б</strong></div>
            </div>
            <div class="pv-team-card"><h3>Мои ветки</h3>
            <?php
                $node=$user_id;$candidate=filter_var($_GET['branch']??null,FILTER_VALIDATE_INT);
                if($candidate&&isset($teamReport['members'][$candidate])){
                    $ancestor=$candidate;
                    while($ancestor&&$ancestor!==$user_id)$ancestor=$teamReport['members'][$ancestor]['parent']??0;
                    if($ancestor===$user_id)$node=$candidate;
                }
                $base='cabinet.php?tab=team&amp;month='.pv_ref_e($teamMonth);
                if($node!==$user_id): ?>
                    <p><a href="<?=$base?>&amp;branch=<?=$teamReport['members'][$node]['parent']?>"><i class="fa-solid fa-arrow-left"></i> На уровень выше</a></p>
                <?php endif;
                $branches=$teamReport['children'][$node]??[]; if(!$branches): ?><p>В этой ветке нет приглашённых участников.</p><?php endif; ?>
            <?php foreach($branches as $i=>$id): $d=$teamReport['members'][$id]; ?>
                <div class="pv-team-branch"><div><strong style="font-size:1rem"><?php if($d['members']):?><a href="<?=$base?>&amp;branch=<?=$id?>">Ветка <?=$i+1?> <i class="fa-solid fa-chevron-right"></i></a><?php else: ?>Ветка <?=$i+1?><?php endif; ?></strong><small><?=pv_ref_e($d['rank'])?> · <?=$d['members']+1?> участников</small></div><b><?=pv_ref_money($d['group'])?> ₽</b></div>
            <?php endforeach; ?>
            <p class="pv-team-note">Самостоятельных директорских веток: <?=$team['director_branches']?>. Данные других покупателей обезличены.</p></div>
            <details class="pv-team-card" style="margin-top:12px"><summary>Уровни и правила</summary>
                <p>Личные покупки открывают право на командные бонусы. 100 ₽ = 1 ББ. Самостоятельные директорские группы не входят в личную группу. Старший директор - одна директорская ветка и не менее 20% максимального порога личной группы; две самостоятельные ветки позволяют получить директорскую квалификацию при выполненной личной активности. С каждой ветки начисляется разница ставок; до 18% распределяется между участниками, ещё до 2% - между следующими тремя директорскими поколениями (1%, 0,6%, 0,4%). Бонусы за собственные покупки в этой программе не начисляются.</p>
                <?php foreach(PV_REF_BASE_RATES as $i=>$rate): ?><div class="pv-team-branch"><span><?=pv_ref_e(PV_REF_RANKS[$i+1])?></span><span><?=number_format($cfg['thresholds'][$i],0,',',' ')?> ₽ · <?=$rate/100?>%</span></div><?php endforeach; ?>
                <p class="pv-team-note">Учитываются оплаченные покупки в участвующих категориях с привязанной картой; возвраты уменьшают оборот. Начисление после окончания месяца и сверки в 1С. Обычный кэшбэк считается отдельно.</p>
            </details>
        <?php else: ?><p>За выбранный месяц нет данных.</p><?php endif; ?>
    <?php endif; ?>
</div>
