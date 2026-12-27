<?php if (!function_exists('is_admin') || !is_admin()) { http_response_code(404); exit; } ?>
<?php if (!empty($cipherConfig)): ?>
<div class="setup-card" style="padding:20px">
    <h3>Золотой шифр</h3>
    <p>Ежедневное испытание на главной странице. Награда поступает в игровой кошелёк. Общий выключатель игровой экономики также отключает шифр.</p>
    <form method="post" action="?tab=gold_cipher" style="display:grid;gap:12px;max-width:620px;margin-top:16px">
        <?= pv_csrf_input() ?>
        <label><input type="checkbox" name="cipher_enabled" <?= $cipherConfig['enabled']?'checked':'' ?>> Включить испытание</label>
        <?php foreach (['start'=>'Начало (МСК)','end'=>'Окончание (МСК)'] as $key=>$label): ?>
        <label class="form-label"><?= $label ?><input class="form-control" type="time" required name="cipher_<?= $key ?>" value="<?= htmlspecialchars($cipherConfig[$key],ENT_QUOTES,'UTF-8') ?>"></label>
        <?php endforeach; ?>
        <?php foreach (['reward'=>['Награда, золотых',1,1000],'seconds'=>['Время решения, секунд',10,180],'size'=>['Размер поля',4,7],'attempts'=>['Попыток в день',1,3]] as $key=>$def): ?>
        <label class="form-label"><?= $def[0] ?><input class="form-control" type="number" required min="<?= $def[1] ?>" max="<?= $def[2] ?>" name="cipher_<?= $key ?>" value="<?= (int)$cipherConfig[$key] ?>"></label>
        <?php endforeach; ?>
        <button class="btn btn-primary" type="submit" name="save_gold_cipher" value="1">Сохранить</button>
    </form>
    <?php if(isset($cipherStats)): ?>
    <h3 style="margin-top:24px">Сегодня (<?= htmlspecialchars($cipherDay) ?>)</h3>
    <p>Участники: <?= (int)$cipherStats['players'] ?> · Попытки: <?= (int)$cipherStats['attempts'] ?> · Победители: <?= (int)$cipherStats['winners'] ?> · Начислено золота: <?= (int)$cipherStats['gold'] ?></p>
    <h3 style="margin-top:20px">Последние 30 игровых дней</h3>
    <div style="overflow:auto"><table class="data-table"><thead><tr><th>Дата</th><th>Участники</th><th>Победители</th><th>Золото</th></tr></thead><tbody>
    <?php foreach($cipherHistory as $d): ?><tr><td><?= htmlspecialchars($d['game_day']) ?></td><td><?= (int)$d['players'] ?></td><td><?= (int)$d['winners'] ?></td><td><?= (int)$d['gold'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
</div>
<?php endif; ?>
