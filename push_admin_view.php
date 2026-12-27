<?php if(!function_exists('is_admin')||!is_admin()){http_response_code(404);exit;} ?>
<section class="setup-card" style="padding:24px">
<h2>Push-уведомления</h2>
<?php if(!$pushReady): ?><p>Таблицы уведомлений недоступны. Проверьте права базы.</p><?php else: ?>
<?php if(isset($_GET['queued'])): ?><p>Сообщение поставлено в очередь.</p><?php endif; ?>
<p>Активных устройств: <strong><?= $pushDevices ?></strong> · VAPID: <?= $pushKeys?'готов':'не создан' ?> · Обработчик (UTC): <?= pv_push_e($pushConf['worker_at']??'не запускался') ?></p>
<form method="post" action="?tab=push"><?= pv_csrf_input() ?>
<label><input type="checkbox" name="push_enabled" <?= !empty($pushConf['enabled'])?'checked':'' ?>> Включить систему уведомлений</label>
<h3>Автоматические события</h3>
<label><input type="checkbox" name="push_receipt" <?= !empty($pushConf['receipt_enabled'])?'checked':'' ?>> Новый чек из 1С</label><br>
<label><input type="checkbox" name="push_bonus" <?= !empty($pushConf['bonus_enabled'])?'checked':'' ?>> Начисление бонусов по новому чеку</label><br>
<label><input type="checkbox" name="push_gold" <?= !empty($pushConf['gold_enabled'])?'checked':'' ?>> Победа в Золотом шифре</label><br>
<button class="btn btn-primary" name="push_save" value="1">Сохранить</button>
</form>
<form method="post" action="?tab=push" style="margin-top:16px"><?= pv_csrf_input() ?><button class="btn btn-secondary" name="push_check" value="1">Проверить HTTPS к push-серверам</button></form>
<?php foreach($pushDiagnostics as $host=>$status): ?><p><?= pv_push_e($host) ?>: <?= pv_push_e($status) ?></p><?php endforeach; ?>
<p>Для отправки необходим запуск push_worker.php --run через cron. Проверка HTTPS не отправляет уведомлений.</p>
</section>
<section class="setup-card" style="padding:24px;margin-top:16px">
<h3>Новое сообщение</h3>
<form method="post" action="?tab=push" onsubmit="return confirm('Поставить сообщение в очередь?')"><?= pv_csrf_input() ?>
<input type="hidden" name="push_token" value="<?= bin2hex(random_bytes(32)) ?>">
<div class="form-group"><label>Получатели</label><select class="form-control" name="push_target" id="push-target"><option value="one">Один клиент</option><option value="all">Все клиенты</option><option value="shop">Покупатели магазина за 30 дней</option><option value="active">Покупали за указанный период</option><option value="inactive">Последняя покупка раньше периода</option></select></div>
<div class="form-group" data-push-target="one"><label>Точный логин клиента (для теста - свой аккаунт)</label><input class="form-control" name="push_login" maxlength="160"></div>
<div class="form-group" data-push-target="shop"><label>Магазин из 1С</label><select class="form-control" name="push_shop"><?php foreach($pushShops as $shop): ?><option><?= pv_push_e($shop) ?></option><?php endforeach; ?></select></div>
<div class="form-group" data-push-target="active inactive"><label>Дней</label><input class="form-control" type="number" name="push_days" min="1" max="365" value="30"></div>
<div class="form-group"><label>Заголовок</label><input class="form-control" name="push_title" required maxlength="120"></div>
<div class="form-group"><label>Сообщение</label><textarea class="form-control" name="push_body" required maxlength="500" rows="3"></textarea></div>
<div class="form-group"><label>Ссылка в сообщении</label><select class="form-control" name="push_link"><?php foreach(pv_push_links() as $link=>$label): ?><option value="<?= pv_push_e($link) ?>"><?= pv_push_e($label) ?></option><?php endforeach; ?></select></div>
<div class="form-group"><label>Отправка по Москве (пусто - ближайший запуск обработчика)</label><input class="form-control" type="datetime-local" name="push_schedule"></div>
<label><input type="checkbox" name="push_preview"> Показывать полный текст на экране блокировки (не указывайте личные данные)</label><br>
<label data-push-target="all shop active inactive"><input type="checkbox" name="push_confirm" value="YES"> Подтверждаю массовую рассылку</label><br>
<button class="btn btn-primary" name="push_create" value="1" <?= empty($pushConf['enabled'])?'disabled':'' ?>>Поставить в очередь</button>
</form>
</section>
<section class="setup-card" style="padding:24px;margin-top:16px">
<h3>История и статистика</h3>
<p>«Принято» означает, что push-сервис принял сообщение, а не гарантированную доставку на телефон. Прочитано и переходы - действия в кабинете.</p>
<div style="overflow:auto"><table class="data-table"><thead><tr><th>Сообщение / UTC</th><th>Статус</th><th>Клиентов</th><th>Принято</th><th>Очередь</th><th>Не принято</th><th>Прочитано</th><th>Переходы</th><th></th></tr></thead><tbody>
<?php foreach($pushCampaigns as $c): ?><tr><td><?= pv_push_e($c['title']) ?><br><small><?= pv_push_e($c['scheduled_at']) ?> · <?= pv_push_e($c['target']) ?></small></td><td><?= pv_push_e(['pending'=>'Запланировано','ready'=>'В обработке / готово','cancelled'=>'Отменено'][$c['state']]??$c['state']) ?></td>
<?php foreach(['recipients','accepted','waiting','failures','reads','clicks'] as $k): ?><td><?= (int)$c[$k] ?></td><?php endforeach; ?>
<td><?php if($c['state']==='pending'||($c['state']==='ready'&&(int)$c['waiting']>0)): ?><form method="post" action="?tab=push"><?= pv_csrf_input() ?><button class="btn btn-secondary btn-sm" name="push_cancel" value="<?= (int)$c['id'] ?>" onclick="return confirm('Отменить неотправленные уведомления?')">Отменить</button></form><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<script>
(()=>{const target=document.getElementById('push-target');function update(){document.querySelectorAll('[data-push-target]').forEach(x=>{x.hidden=!x.dataset.pushTarget.split(' ').includes(target.value);});}target.addEventListener('change',update);update();})();
</script>
<?php endif; ?>
