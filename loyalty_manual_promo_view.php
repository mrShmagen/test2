<?php
if (!function_exists('is_admin')||!is_admin()||!isset($db)) {http_response_code(403);exit;}
require_once __DIR__.'/loyalty_manual_promo.php';
$mpOptions=[];$mpError=false;
try {$mpOptions=pv_manual_promo_options(lottery_db());}catch(Throwable $e){$mpError=true;error_log('Pivland: manual promo options unavailable: '.get_class($e));}
$mpFlash=$_SESSION['manual_promo_flash']??null;unset($_SESSION['manual_promo_flash']);
$_SESSION['manual_promo_token']??=bin2hex(random_bytes(32));
$mpToday=new DateTimeImmutable('today',lottery_timezone());
$mpAvailable=false;foreach($mpOptions as $mpOpt)if((int)$mpOpt['available']>0)$mpAvailable=true;
?>
<div id="manual-promo" class="data-table-wrapper" style="padding:18px;margin-bottom:20px;scroll-margin-top:20px">
<h4><i class="fa-solid fa-ticket"></i> Выдать персональный промокод</h4>
<p style="color:var(--text-secondary);font-size:.85rem;margin:8px 0 16px">Выберите клиента, акцию из шаблонов 1С и срок действия. Свободный код подберётся автоматически. После выдачи он появится в личном кабинете клиента и будет доступен для применения на кассе в выбранный период.</p>
<?php if($mpFlash): ?><div class="alert <?= $mpFlash['ok']?'alert-success':'alert-danger' ?>"><?= htmlspecialchars($mpFlash['text'],ENT_QUOTES,'UTF-8') ?></div><?php endif; ?>
<?php if($mpError): ?><div class="alert alert-warning">Не удалось загрузить акции из базы 1С.</div><?php elseif(!$mpAvailable): ?><div class="alert alert-warning">Нет свободных промокодов. Пополните запас активной версии шаблона в 1С.</div><?php endif; ?>
<form method="post" action="?tab=loyalty#manual-promo" id="manual-promo-form" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr));gap:12px;align-items:end;max-width:950px">
<?= pv_csrf_input() ?>
<input type="hidden" name="manual_promo_token" value="<?= htmlspecialchars($_SESSION['manual_promo_token'],ENT_QUOTES,'UTF-8') ?>">
<input type="hidden" name="promo_template_version" id="manual-promo-version" value="">
<div class="form-group"><label class="form-label" for="manual-promo-user">Клиент</label><select class="form-control" id="manual-promo-user" name="promo_user_id" required><option value="">Выберите клиента</option><?php if($loyalty_users){mysqli_data_seek($loyalty_users,0);while($lu=mysqli_fetch_assoc($loyalty_users)): ?><option value="<?= (int)$lu['id'] ?>"><?= htmlspecialchars($lu['login'],ENT_QUOTES,'UTF-8') ?> (#<?= (int)$lu['id'] ?>)</option><?php endwhile;} ?></select></div>
<div class="form-group"><label class="form-label" for="manual-promo-template">Акция</label><select class="form-control" id="manual-promo-template" name="promo_template_guid" required><option value="">Выберите акцию</option><?php foreach($mpOptions as $mpOpt): ?><option value="<?= htmlspecialchars($mpOpt['template_guid'],ENT_QUOTES,'UTF-8') ?>" data-version="<?= (int)$mpOpt['active_version'] ?>" <?= (int)$mpOpt['available']<1?'disabled':'' ?>><?= htmlspecialchars($mpOpt['name'],ENT_QUOTES,'UTF-8') ?> (свободно: <?= (int)$mpOpt['available'] ?><?= (int)$mpOpt['current_version']!==(int)$mpOpt['active_version']?' · активная версия '.(int)$mpOpt['active_version']:'' ?>)</option><?php endforeach; ?></select></div>
<div class="form-group"><label class="form-label" for="manual-promo-start">Начало действия</label><input class="form-control" type="date" id="manual-promo-start" name="promo_starts_at" required value="<?= $mpToday->format('Y-m-d') ?>"></div>
<div class="form-group"><label class="form-label" for="manual-promo-end">Окончание включительно</label><input class="form-control" type="date" id="manual-promo-end" name="promo_expires_at" required min="<?= $mpToday->format('Y-m-d') ?>" value="<?= $mpToday->modify('+6 days')->format('Y-m-d') ?>"></div>
<div><button class="btn btn-primary" type="submit" name="assign_loyalty_promo" value="1" <?= !$mpAvailable?'disabled':'' ?>><i class="fa-solid fa-gift"></i> Выдать промокод</button></div>
</form>
<p style="color:var(--text-secondary);font-size:.8rem;margin-top:12px">Срок действия рассчитывается по крымскому времени. Выдаются только свободные коды активной версии шаблона, предназначенные для назначения на сайте.</p>
</div>
<script>
(function(){
    var form=document.getElementById('manual-promo-form'),select=document.getElementById('manual-promo-template'),version=document.getElementById('manual-promo-version'),start=document.getElementById('manual-promo-start'),end=document.getElementById('manual-promo-end');
    function sync(){version.value=select.options[select.selectedIndex].dataset.version||'';}
    select.addEventListener('change',sync);sync();
    var today=end.min;
    start.addEventListener('change',function(){end.min=start.value>today?start.value:today;if(end.value<end.min)end.value=end.min;});
    form.addEventListener('submit',function(e){sync();if(!version.value||!confirm('Выдать один промокод выбранному клиенту?'))e.preventDefault();});
})();
</script>
