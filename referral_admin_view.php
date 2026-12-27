<?php if (!function_exists('is_admin')||!is_admin()) {http_response_code(404);exit;} ?>
<?php if($refSettings!==null): ?>
<div class="data-table-wrapper" style="padding:18px;margin-bottom:20px">
    <h3>Реферальная программа</h3>
    <p>До 18% межпроцентной разницы + до 2% директорских бонусов. Общий предел командного фонда - 20% с подходящего оборота, отдельно от обычного кэшбэка.</p>
    <form method="post" action="?tab=referrals" style="display:grid;gap:14px;max-width:680px">
        <?= pv_csrf_input() ?>
        <style>.ref-toggle{display:inline-flex;align-items:center;gap:12px;cursor:pointer}.ref-toggle input{appearance:none;position:relative;width:48px;height:26px;border-radius:20px;background:#777;cursor:pointer;flex:none}.ref-toggle input:checked{background:#21864e}.ref-toggle input:after{content:'';position:absolute;top:3px;left:3px;height:20px;width:20px;border-radius:50%;background:#fff;transition:transform .15s}.ref-toggle input:checked:after{transform:translateX(22px)}.ref-toggle input:focus-visible{outline:2px solid #e8ad35;outline-offset:3px}</style>
        <label class="form-label ref-toggle"><input role="switch" type="checkbox" name="ref_enabled" <?=$refEnabled?'checked':''?>> Включить программу для клиентов</label>
        <label class="form-label">Личные покупки разливного пива в месяц, ₽ <input class="form-control" type="number" min="1" max="1000000" required name="ref_personal" value="<?= $refSettings['personal'] ?>"></label>
        <fieldset><legend>Категории для квалификации и начисления</legend>
        <?php foreach($refCategories as $c): ?>
            <label style="display:block"><input type="checkbox" name="ref_categories[]" value="<?= (int)$c['id'] ?>" <?=in_array((int)$c['id'],$refSettings['categories'],true)?'checked':''?>> <?=pv_ref_e($c['name'])?></label>
        <?php endforeach; ?>
        </fieldset>
        <div style="overflow:auto"><table class="data-table"><thead><tr><th>Звание</th><th>Оборот личной группы, ₽</th><th>Ставка</th></tr></thead><tbody>
        <?php foreach(PV_REF_BASE_RATES as $i=>$rate): ?>
            <tr><td><?=pv_ref_e(PV_REF_RANKS[$i+1])?></td><td><input class="form-control" name="ref_thresholds[]" type="number" min="1" max="100000000" required value="<?=$refSettings['thresholds'][$i]?>"></td><td><?=$rate/100?>%</td></tr>
        <?php endforeach; ?></tbody></table></div>
        <p>Шкала и категории фиксируются на календарный месяц (МСК); изменения после первого сохранения действуют со следующего месяца. Выключатель сразу скрывает раздел и останавливает набор оборота, не удаляя структуру и историю.</p>
        <button class="btn btn-primary" type="submit" name="ref_save" value="1">Сохранить</button>
    </form>
</div>
<?php endif; ?>
<div class="data-table-wrapper" style="padding:18px">
    <h3>Расчёт бонусов</h3>
    <form method="get" action="admin.php" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap">
        <input type="hidden" name="tab" value="referrals">
        <label class="form-label">Месяц <input type="month" class="form-control" id="ref-month" value="<?=pv_ref_e(substr($refMonth??$refCurrent,0,7))?>" max="<?=substr($refCurrent,0,7)?>" onchange="this.form.elements.month.value=this.value+'-01'"></label>
        <input type="hidden" name="month" value="<?=pv_ref_e($refMonth??$refCurrent)?>">
        <button class="btn btn-secondary">Показать</button>
    </form>
    <?php if($refReportError): ?><p>Отчёт временно недоступен. Настройки можно сохранить независимо от обмена с 1С.</p>
    <?php elseif($refReport && $refReport['config']): ?>
        <p>Участники: <?=count($refReport['members'])?> · Командные бонусы: <?=pv_ref_money(array_sum(array_column($refReport['members'],'bonus')))?> Б · Отмечено в 1С: <?=pv_ref_money(array_sum($refReport['transfers']))?> Б</p>
        <?php if($refReport['excluded']): ?><div class="alert alert-warning">Чеков с недостаточными данными: <?=$refReport['excluded']?>. Они не вошли в расчёт; подтверждение переноса заблокировано до уточнения.</div><?php endif; ?>
        <p>Бонусы за закрытый месяц нужно перенести в 1С после сверки, затем записать уникальный номер операции здесь. Сайт не меняет остаток карты самостоятельно. Коррекции показываются разницей к уже проведённым суммам.</p>
        <div style="overflow:auto"><table class="data-table"><thead><tr><th>Клиент</th><th>Лично</th><th>Вся группа</th><th>Личная группа</th><th>Звание</th><th>Бонусы</th><th>К переносу</th><th>Подтверждение</th></tr></thead><tbody>
        <?php foreach($refReport['members'] as $id=>$row):
            $delta=$row['bonus']-($refReport['transfers'][$id]??0);
            $u=$refUsers[$id]??[];
        ?>
            <tr><td><?=pv_ref_e(($u['name']??'')?:($u['login']??'Удалённый пользователь'))?> (#<?=$id?>)</td><td><?=pv_ref_money($row['personal'])?></td><td><?=pv_ref_money($row['group'])?></td><td><?=pv_ref_money($row['personal_group'])?></td><td><?=pv_ref_e($row['rank'])?></td><td><?=pv_ref_money($row['bonus'])?></td><td><?=pv_ref_money($delta)?></td><td>
            <?php if($delta!==0 && $refMonth<$refCurrent && !$refReport['excluded']): ?>
                <form method="post" action="?tab=referrals" style="display:flex;gap:6px;min-width:220px">
                    <?=pv_csrf_input()?><input type="hidden" name="ref_month" value="<?=pv_ref_e($refMonth)?>"><input type="hidden" name="ref_uid" value="<?=$id?>"><input type="hidden" name="ref_delta" value="<?=$delta?>">
                    <input class="form-control" name="ref_reference" placeholder="Номер операции 1С" required maxlength="100">
                    <button class="btn btn-primary btn-sm" name="ref_transfer" value="1">Отметить</button>
                </form>
            <?php else: ?>- <?php endif; ?>
            </td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php else: ?><p>За этот месяц тариф ещё не настроен.</p><?php endif; ?>
</div>
