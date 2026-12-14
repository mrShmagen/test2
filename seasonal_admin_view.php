<?php
if(!isset($pvHolidayAdminData)||!pv_holiday_admin_allowed($db)) return;
$pvHNow=pv_holiday_today();
$pvHActive=pv_holiday_select($pvHolidayAdminData,$pvHNow);
$pvHRows=$pvHolidayAdminData['events'];
uasort($pvHRows,function($a,$b)use($pvHNow){return pv_holiday_period($a,$pvHNow)[0]<=>pv_holiday_period($b,$pvHNow)[0];});
$pvHRows['new']=['name'=>'','start'=>'01.01','end'=>'01.01','theme'=>'custom','greeting'=>'','before'=>'','priority'=>110,'motion'=>1,'enabled'=>1,'rule'=>'fixed','offset_start'=>-2,'offset_end'=>0];
?>
<style>
.pv-holiday-admin{max-width:1050px;margin:0 auto 30px}.pv-holiday-overview,.pv-holiday-item{border:1px solid var(--border-color);border-radius:14px;background:var(--bg-card);padding:16px;margin-bottom:12px}
.pv-holiday-overview h3{margin-bottom:8px}.pv-holiday-overview p,.pv-holiday-help{color:var(--text-secondary);font-size:.87rem;line-height:1.55}.pv-holiday-admin summary{cursor:pointer;list-style:none;display:flex;align-items:center;gap:12px;flex-wrap:wrap}.pv-holiday-admin summary::-webkit-details-marker{display:none}.pv-holiday-admin summary::after{content:"＋";margin-left:auto;color:var(--gold-light)}.pv-holiday-admin details[open] summary::after{content:"−"}.pv-holiday-admin summary strong{font-size:1.02rem}.pv-holiday-admin summary small{color:var(--text-secondary);font-size:.78rem;display:block}.pv-holiday-color{width:38px;height:38px;border-radius:10px;display:grid;place-items:center;flex:none;font-size:1.35rem}.pv-holiday-status{font-size:.73rem;border:1px solid var(--border-color);border-radius:20px;padding:3px 8px;color:var(--text-secondary)}.pv-holiday-status.current{color:#86efac;border-color:#276549}.pv-holiday-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:16px 0}.pv-holiday-fields .form-group{margin:0;min-width:0}.pv-holiday-wide{grid-column:1/-1}.pv-holiday-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.pv-holiday-dates{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.pv-holiday-dates[hidden]{display:none}.pv-holiday-admin .form-control{width:100%;min-width:0}.pv-holiday-admin .pv-holiday-enable{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
@media(max-width:600px){.pv-holiday-fields{grid-template-columns:1fr}.pv-holiday-wide{grid-column:auto}.pv-holiday-item{padding:12px}.pv-holiday-admin summary{gap:8px}.pv-holiday-color{width:30px;height:30px}}
</style>
<section class="pv-holiday-admin">
<div class="pv-holiday-overview">
<h3><i class="fa-solid fa-calendar-days"></i> Праздничное оформление</h3>
<p>Ежегодный календарь. Даты включительно, по крымскому времени. При пересечении периодов побеждает больший приоритет. Предпросмотр доступен только администратору и не влияет на покупателей.</p>
<p style="margin:12px 0"><strong>Сейчас: </strong><?= pv_holiday_e($pvHActive['name']??'Обычный дизайн') ?> · <?= $pvHNow->format('d.m.Y') ?></p>
<?php if(!$pvHolidayAdminData['available']): ?><p style="color:#fca5a5">Не удалось прочитать настройки календаря. Сохранение временно недоступно.</p><?php endif; ?>
<form method="post" action="?tab=holidays" class="pv-holiday-actions"><?= pv_csrf_input() ?><input type="hidden" name="holiday_action" value="master">
<label class="pv-holiday-enable"><input type="checkbox" name="enabled" <?= $pvHolidayAdminData['enabled']?'checked':'' ?>> Включить праздничное оформление</label>
<button class="btn btn-primary btn-sm" type="submit">Сохранить</button>
<a class="btn btn-secondary btn-sm" href="index.php?holiday_preview=none" target="_blank" rel="noopener">Обычный дизайн</a>
</form>
</div>
<?php foreach($pvHRows as $pvHId=>$pvH):
$pvHNew=$pvHId==='new';$pvHBuiltin=isset(pv_holiday_defaults()[$pvHId]);$pvHT=pv_holiday_themes()[$pvH['theme']];
[$pvHStart,$pvHEnd]=pv_holiday_period($pvH,$pvHNow);
$pvHCurrent=($pvHActive['id']??'')===$pvHId;
?>
<details class="pv-holiday-item" <?= $pvHCurrent?'open':'' ?>>
<summary>
<span class="pv-holiday-color" style="background:linear-gradient(135deg,<?= pv_holiday_e($pvHT[2]) ?>,<?= pv_holiday_e($pvHT[3]) ?>);color:<?= pv_holiday_e($pvHT[4]) ?>"><?= pv_holiday_e($pvHNew?'+':$pvHT[1]) ?></span>
<span><strong><?= pv_holiday_e($pvHNew?'Добавить свой праздник':$pvH['name']) ?></strong>
<?php if(!$pvHNew): ?><small><?= $pvHStart->format('d.m.Y') ?> - <?= $pvHEnd->format('d.m.Y') ?><?= $pvH['rule']==='easter'?' · по Пасхе':'' ?></small><?php endif; ?></span>
<?php if(!$pvHNew): ?><span class="pv-holiday-status <?= $pvHCurrent?'current':'' ?>"><?= $pvHCurrent?'Активен':($pvH['enabled']?'Включён':'Выключен') ?></span><?php endif; ?>
</summary>
<form method="post" action="?tab=holidays">
<?= pv_csrf_input() ?><input type="hidden" name="holiday_action" value="save"><input type="hidden" name="holiday_id" value="<?= pv_holiday_e($pvHId) ?>">
<div class="pv-holiday-fields">
<label class="pv-holiday-enable pv-holiday-wide"><input type="checkbox" name="enabled" <?= $pvH['enabled']?'checked':'' ?>> Включить этот праздник</label>
<div class="form-group"><label class="form-label">Название</label><input class="form-control" name="name" maxlength="80" required value="<?= pv_holiday_e($pvH['name']) ?>"></div>
<div class="form-group"><label class="form-label">Дизайн</label><select class="form-control" name="theme"><?php foreach(pv_holiday_themes() as $pvHTId=>$pvHTItem): ?><option value="<?= pv_holiday_e($pvHTId) ?>" <?= $pvHTId===$pvH['theme']?'selected':'' ?>><?= pv_holiday_e($pvHTItem[0]) ?></option><?php endforeach; ?></select></div>
<div class="form-group"><label class="form-label">Тип даты</label><select name="rule" class="form-control pv-holiday-rule"><option value="fixed" <?= $pvH['rule']==='fixed'?'selected':'' ?>>Ежегодно по датам</option><option value="easter" <?= $pvH['rule']==='easter'?'selected':'' ?>>Относительно православной Пасхи</option></select></div>
<div class="form-group"><label class="form-label">Приоритет (0-1000)</label><input name="priority" type="number" min="0" max="1000" required class="form-control" value="<?= $pvH['priority'] ?>"></div>
<div class="pv-holiday-dates pv-holiday-wide" data-rule="fixed" <?= $pvH['rule']==='fixed'?'':'hidden' ?>>
<div class="form-group"><label class="form-label">Начало (ДД.ММ)</label><input name="start" class="form-control" required pattern="[0-9]{2}\.[0-9]{2}" placeholder="14.12" value="<?= pv_holiday_e($pvH['start']) ?>"></div>
<div class="form-group"><label class="form-label">Окончание (ДД.ММ)</label><input name="end" class="form-control" required pattern="[0-9]{2}\.[0-9]{2}" placeholder="13.01" value="<?= pv_holiday_e($pvH['end']) ?>"></div>
</div>
<div class="pv-holiday-dates pv-holiday-wide" data-rule="easter" <?= $pvH['rule']==='easter'?'':'hidden' ?>>
<div class="form-group"><label class="form-label">Начало (дней до/после Пасхи)</label><input name="offset_start" class="form-control" type="number" min="-30" max="30" required value="<?= $pvH['offset_start'] ?>"></div>
<div class="form-group"><label class="form-label">Окончание (дней до/после)</label><input name="offset_end" class="form-control" type="number" min="-30" max="30" required value="<?= $pvH['offset_end'] ?>"></div>
</div>
<div class="form-group pv-holiday-wide"><label class="form-label">Поздравление (можно использовать {year})</label><input name="greeting" class="form-control" required maxlength="160" value="<?= pv_holiday_e($pvH['greeting']) ?>"></div>
<div class="form-group pv-holiday-wide"><label class="form-label">Поздравление до 1 января (только дизайн Новый год, необязательно)</label><input name="before" class="form-control" maxlength="160" value="<?= pv_holiday_e($pvH['before']) ?>"></div>
<div class="form-group"><label class="form-label">Анимация</label><select name="motion" class="form-control"><?php foreach(['Без движения','Лёгкая','Полная'] as $pvHM=>$pvHMName): ?><option value="<?= $pvHM ?>" <?= $pvHM===$pvH['motion']?'selected':'' ?>><?= pv_holiday_e($pvHMName) ?></option><?php endforeach; ?></select></div>
</div>
<div class="pv-holiday-actions"><button type="submit" class="btn btn-primary btn-sm"><?= $pvHNew?'Добавить':'Сохранить' ?></button>
<?php if(!$pvHNew): ?><a href="index.php?holiday_preview=<?= rawurlencode($pvHId) ?>" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">Предпросмотр сохранённого</a><?php endif; ?>
</div>
</form>
<?php if(!$pvHNew): ?><form action="?tab=holidays" method="post" style="margin-top:9px" onsubmit="return confirm('Подтвердите действие')"><?= pv_csrf_input() ?><input type="hidden" name="holiday_id" value="<?= pv_holiday_e($pvHId) ?>"><button name="holiday_action" value="<?= $pvHBuiltin?'reset':'delete' ?>" class="btn btn-secondary btn-sm"><?= $pvHBuiltin?'Восстановить по умолчанию':'Удалить праздник' ?></button></form><?php endif; ?>
</details>
<?php endforeach; ?>
<p class="pv-holiday-help">Переходящие даты Пасхи рассчитываются автоматически. Обычные даты повторяются каждый год, в том числе через границу декабря и января. 0 в настройке Пасхи означает сам праздник, -2 - за два дня. Предпросмотр показывает сохранённые параметры на главной, не изменяя календарь.</p>
</section>
<script>
document.querySelectorAll('.pv-holiday-rule').forEach(function(select){
    function sync(){select.form.querySelectorAll('[data-rule]').forEach(function(block){block.hidden=block.dataset.rule!==select.value;});}
    select.addEventListener('change',sync);sync();
});
</script>
