<?php if (!defined('DB_NAME')||!function_exists('is_admin')||!is_admin()) {http_response_code(403);exit;} ?>
<h2>Ежедневный розыгрыш</h2>
<?php if(empty($lottery_admin_settings)): ?><p>Установите таблицы lottery_install.sql в базу сайта.</p><?php else: $s=$lottery_admin_settings; ?>
<div class="admin-card" style="padding:18px;margin:12px 0;border:1px solid var(--border-color);border-radius:12px">
<h3>Настройки акции</h3>
<p>Всего вращений: <b><?= (int)$lottery_stats['spins'] ?></b> · Выигрышей: <b><?= (int)$lottery_stats['wins'] ?></b></p>
<form method="post" action="?tab=lottery" style="display:grid;gap:12px;max-width:560px">
<input type="hidden" name="lottery_csrf" value="<?= lottery_e(lottery_csrf()) ?>"><input type="hidden" name="lottery_admin_action" value="settings">
<label><input type="checkbox" name="enabled" <?= $s['enabled']?'checked':'' ?>> Розыгрыш включён</label>
<label>Сумма за одну попытку, ₽<input class="form-control" type="number" step=".01" min="1" max="1000000" name="step_amount" value="<?= lottery_e($s['step_amount']) ?>" required></label>
<label>Шанс за попытку, %<input class="form-control" type="number" min="1" max="100" name="step_chance" value="<?= (int)$s['step_chance'] ?>" required></label>
<label>Максимальный шанс, %<input class="form-control" type="number" min="1" max="100" name="max_chance" value="<?= (int)$s['max_chance'] ?>" required></label>
<label>Название приза<input class="form-control" name="prize_title" maxlength="150" value="<?= lottery_e($s['prize_title']) ?>" required></label>
<button class="btn btn-primary">Сохранить</button>
</form>
<p>Чеки за предыдущий календарный день (Москва). Настройки уже начатой игры сохраняются. Призы пока не погашаются в кассе.</p>
</div>
<div class="admin-card" style="padding:18px;margin:12px 0;border:1px solid var(--border-color);border-radius:12px">
<h3>Усилить ×2</h3>
<?php if(!array_key_exists('boost_enabled',$s)): ?><p>Для настройки усиления выполните SQL обновления.</p><?php else: ?>
<form method="post" action="?tab=lottery" style="display:grid;gap:12px;max-width:560px">
<input type="hidden" name="lottery_csrf" value="<?= lottery_e(lottery_csrf()) ?>"><input type="hidden" name="lottery_admin_action" value="boost">
<label><input type="checkbox" name="boost_enabled" <?= $s['boost_enabled']?'checked':'' ?>> Включить усиление</label>
<label>Условие для покупателя<input class="form-control" name="boost_title" maxlength="255" value="<?= lottery_e($s['boost_title']) ?>" placeholder="Например: леденец или пачка чипсов"></label>
<label>Коды номенклатуры из 1С (по одному на строку, любой из списка)<textarea class="form-control" name="boost_codes" rows="5"><?= lottery_e($s['boost_codes']) ?></textarea></label>
<p>Условие: вчера в одном действующем чеке с суммой без табака не меньше порога попытки куплен хотя бы один указанный товар. Усиление удваивает шанс, но не списывает дополнительные попытки. Действует на все вращения дня до максимума шанса.</p>
<button class="btn btn-primary">Сохранить усиление</button>
</form><?php endif; ?></div>
<div class="admin-card" style="padding:18px;margin:12px 0;border:1px solid var(--border-color);border-radius:12px">
<h3>Тестирование покупок за сегодня</h3>
<?php if(!array_key_exists('same_day_user_id',$s)): ?><p>Для этого режима выполните SQL обновления.</p><?php else: ?>
<form method="post" action="?tab=lottery" style="display:grid;gap:12px;max-width:560px">
<input type="hidden" name="lottery_csrf" value="<?= lottery_e(lottery_csrf()) ?>"><input type="hidden" name="lottery_admin_action" value="same_day">
<label>ID тестового пользователя (0 — отключить)<input class="form-control" type="number" min="0" name="same_day_user_id" value="<?= (int)$s['same_day_user_id'] ?>" required></label>
<p>Только для выбранного пользователя учитываются покупки за сегодня по Москве. В обычном режиме для остальных — вчера. Это реальные вращения, использующие попытки следующего дня.</p>
<button class="btn btn-primary">Сохранить</button>
</form><?php endif; ?></div>
<h3>Участники</h3>
<form method="get" style="display:flex;gap:8px;flex-wrap:wrap;margin:12px 0"><input type="hidden" name="tab" value="lottery"><input class="form-control" name="lottery_search" value="<?= lottery_e($lottery_search) ?>" placeholder="Логин, телефон, имя или ID" style="max-width:350px"><button class="btn btn-secondary">Найти</button></form>
<?php $modes=['normal'=>'Обычный','excluded'=>'Исключён из акции','gift'=>'Разовый гарантированный подарок','test_win'=>'Тест: выигрыш без промокода','test_loss'=>'Тест: проигрыш без промокода']; ?>
<?php foreach($lottery_users as $u): ?>
<form method="post" action="?tab=lottery&amp;lottery_search=<?= urlencode($lottery_search) ?>" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;padding:10px 0;border-bottom:1px solid var(--border-color)">
<input type="hidden" name="lottery_csrf" value="<?= lottery_e(lottery_csrf()) ?>"><input type="hidden" name="lottery_admin_action" value="user"><input type="hidden" name="lottery_user" value="<?= (int)$u['id'] ?>">
<strong style="flex:1;min-width:120px"><?= lottery_e($u['login']) ?> #<?= (int)$u['id'] ?> <?= lottery_e($u['name']) ?></strong>
<select class="form-control" name="lottery_mode" style="max-width:300px"><?php foreach($modes as $k=>$label): ?><option value="<?= $k ?>" <?= $u['mode']===$k?'selected':'' ?>><?= lottery_e($label) ?></option><?php endforeach; ?></select><button class="btn btn-secondary">Сохранить</button>
</form>
<?php endforeach; ?>
<h3 style="margin-top:24px">Последние 100 вращений</h3>
<div style="overflow:auto"><table class="admin-table"><thead><tr><th>Дата</th><th>Участник</th><th>Попыток потрачено</th><th>Шанс</th><th>×2</th><th>Результат</th><th>Код</th></tr></thead><tbody>
<?php foreach($lottery_log as $r): ?><tr><td><?= lottery_e($r['created_at']) ?></td><td><?= lottery_e($r['login']) ?> #<?= (int)$r['user_id'] ?></td><td><?= (int)$r['spin_units'] ?></td><td><?= (int)$r['chance'] ?>%</td><td><?= !empty($r['boosted'])?'Да':'—' ?></td><td><?= $r['won']?($r['special_gift']?'Персональный подарок':'Выигрыш'):'Проигрыш' ?></td><td><?= lottery_e($r['prize_code']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
