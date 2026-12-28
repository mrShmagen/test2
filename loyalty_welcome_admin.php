<?php
// Included by admin.php after authentication and before HTML output.
require_once __DIR__.'/loyalty_1c.php';
require_once __DIR__.'/loyalty_welcome.php';

function welcome_admin_templates(): array {
    $sql="SELECT t.template_guid,t.name,t.is_active,t.active_version,t.current_version,v.metadata_json,
        (SELECT COUNT(*) FROM promo_codes p WHERE p.template_guid=t.template_guid AND p.template_version=t.active_version AND ".loyalty_welcome_stock_predicate().") AS free_codes
        FROM promo_templates t LEFT JOIN promo_template_versions v ON v.template_guid=t.template_guid AND v.template_version=t.active_version
        ORDER BY t.name,t.template_guid";
    return loyalty1c_db()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}
function welcome_admin_eligible(array $row): bool {
    $m=json_decode((string)$row['metadata_json'],true);
    return (int)$row['is_active']===1 && (int)$row['active_version']>0 && is_array($m)
        && (int)($m[6]??0)===1 && in_array($m[2]??null,['gift','gift_group','discount','welcome_discount'],true);
}
function welcome_admin_save(): void {
    if (!is_admin()) {http_response_code(403);exit;}
    $token=$_POST['welcome_csrf']??'';
    if (!is_string($token)||empty($_SESSION['welcome_csrf'])||!hash_equals($_SESSION['welcome_csrf'],$token)) {
        http_response_code(403);exit('Обновите страницу и повторите сохранение.');
    }
    $enabled=isset($_POST['welcome_enabled']);
    $guid=$_POST['welcome_guid']??'';
    $title=$_POST['welcome_title']??'';
    $days=$_POST['welcome_days']??'';
    if (!is_string($guid)||($guid!==''&&!loyalty_welcome_guid_valid($guid))||!is_string($title)||!is_string($days)) throw new InvalidArgumentException('Проверьте значения настроек.');
    $title=trim($title);
    if (!preg_match('/\A[^\p{C}]{1,150}\z/u',$title)) throw new InvalidArgumentException('Укажите название для кабинета (1–150 символов).');
    if (!preg_match('/\A[0-9]{1,3}\z/',$days)||(int)$days<1||(int)$days>365) throw new InvalidArgumentException('Срок действия — от 1 до 365 дней.');
    if ($enabled) {
        $found=false;
        foreach (welcome_admin_templates() as $row) {
            if ($row['template_guid']===$guid&&welcome_admin_eligible($row)) {$found=true;break;}
        }
        if (!$found) throw new InvalidArgumentException('Выберите включённый шаблон с активированной версией.');
    }
    // One atomic settings value avoids partially applied changes. The existing
    // settings column holds 255 characters; validate encoded length explicitly.
    $value=json_encode(['e'=>$enabled,'g'=>$guid,'d'=>(int)$days,'t'=>$title],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    if (mb_strlen($value,'UTF-8')>255) throw new InvalidArgumentException('Слишком длинное название. Сократите его.');
    $db=get_db_connection();
    $key='welcome_promo_config_v2';
    $stmt=mysqli_prepare($db,'INSERT INTO settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
    if (!$stmt||!mysqli_stmt_bind_param($stmt,'ss',$key,$value)||!mysqli_stmt_execute($stmt)) throw new RuntimeException('Welcome settings write failed');
    mysqli_stmt_close($stmt);
}
function welcome_admin_handle(): void {
    if (!is_admin()) return;
    if (empty($_SESSION['welcome_csrf'])) $_SESSION['welcome_csrf']=bin2hex(random_bytes(32));
    if (!isset($_POST['save_welcome_promo'])) return;
    try {
        welcome_admin_save();
        $_SESSION['welcome_flash']=['ok'=>true,'text'=>'Настройки приветственного промокода сохранены.'];
    } catch(InvalidArgumentException $e) {
        $_SESSION['welcome_flash']=['ok'=>false,'text'=>$e->getMessage()];
    } catch(Throwable $e) {
        error_log('Welcome admin save failed: '.get_class($e));
        $_SESSION['welcome_flash']=['ok'=>false,'text'=>'Не удалось сохранить настройки. Проверьте подключение к базе.'];
    }
    header('Location: admin.php?tab=loyalty#welcome-promo');exit;
}
function welcome_admin_e($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function welcome_admin_view(): void {
    if (!is_admin()) return;
    $flash=$_SESSION['welcome_flash']??null;unset($_SESSION['welcome_flash']);
    $rows=[];$available=true;$configError=false;
    try {$config=loyalty_welcome_config();} catch(Throwable $e) {
        $config=['e'=>false,'g'=>'','d'=>7,'t'=>'2 л пива по специальной цене'];$configError=true;
        error_log('Welcome admin config failed: '.get_class($e));
    }
    try {$rows=welcome_admin_templates();} catch(Throwable $e) {$available=false;error_log('Welcome admin templates failed: '.get_class($e));}
    $guid=$config['g'];$legacy=isset($config['legacy_name']);
    if ($legacy) {
        $matches=array_values(array_filter($rows,static function($row)use($config){return $row['name']===$config['legacy_name'];}));
        if (count($matches)===1) $guid=$matches[0]['template_guid'];
    }
    $selected=null;
    foreach($rows as $row) if($row['template_guid']===$guid) {$selected=$row;break;}
    $types=['gift'=>'Подарок','gift_group'=>'Подарок на выбор','discount'=>'Скидка','welcome_discount'=>'Приветственная скидка'];
    ?>
    <div id="welcome-promo" class="data-table-wrapper" style="padding:18px;margin-bottom:20px;scroll-margin-top:20px;">
        <h4><i class="fa-solid fa-gift"></i> Приветственный промокод</h4>
        <p style="color:var(--text-secondary);font-size:.85rem;">Выдаётся один раз при получении новой карты. Уже выданные промокоды не изменяются.</p>
        <?php if($flash): ?><div class="alert <?= $flash['ok']?'alert-success':'alert-danger' ?>"><?= welcome_admin_e($flash['text']) ?></div><?php endif; ?>
        <?php if($configError): ?><div class="alert alert-danger">Не удалось прочитать настройки. Сохраните корректные значения заново.</div><?php endif; ?>
        <?php if(!$available): ?><div class="alert alert-warning">База 1С недоступна. Список шаблонов и запас не загружены. Автоматическую выдачу можно отключить.</div><?php endif; ?>
        <?php if($legacy): ?><div class="alert alert-warning">Пока используется прежний поиск по названию. Сохраните настройки, чтобы закрепить шаблон по GUID.<?php if(!$selected): ?> Прежний шаблон не найден однозначно: выберите нужный.<?php endif; ?></div><?php endif; ?>
        <form method="POST" action="?tab=loyalty#welcome-promo" style="display:grid;gap:12px;max-width:760px;"><?= pv_csrf_input() ?>
            <input type="hidden" name="welcome_csrf" value="<?= welcome_admin_e($_SESSION['welcome_csrf']??'') ?>">
            <label style="display:flex;align-items:center;gap:10px;font-weight:600;"><input type="checkbox" name="welcome_enabled" value="1" <?= $config['e']?'checked':'' ?>> Автоматическая выдача включена</label>
            <div class="form-group"><label class="form-label" for="welcome-guid">Шаблон промокодов из 1С</label>
                <select class="form-control" id="welcome-guid" name="welcome_guid" style="width:100%;">
                    <option value="" <?= $guid===''?'selected':'' ?>>— Выберите шаблон —</option>
                    <?php if($guid!==''&&!$selected): ?><option value="<?= welcome_admin_e($guid) ?>" selected data-info="Шаблон не найден или недоступен">Текущий шаблон недоступен (<?= welcome_admin_e($guid) ?>)</option><?php endif; ?>
                    <?php foreach($rows as $row):
                        $m=json_decode((string)$row['metadata_json'],true);
                        $ok=welcome_admin_eligible($row);
                        $info=($types[$m[2]??'']??'Не опубликован').' · версия '.((int)$row['active_version']?:'—').' · свободно: '.(int)$row['free_codes'].($ok?'':' · выдача недоступна');
                    ?><option value="<?= welcome_admin_e($row['template_guid']) ?>" data-info="<?= welcome_admin_e($info) ?>" <?= $guid===$row['template_guid']?'selected':'' ?>><?= welcome_admin_e($row['name'].' ['.substr($row['template_guid'],-8).'] - '.$info) ?></option><?php endforeach; ?>
                </select>
                <small id="welcome-stock" style="display:block;margin-top:8px;color:var(--text-secondary);" aria-live="polite"></small>
            </div>
            <div class="form-group"><label class="form-label" for="welcome-days">Срок действия с момента выдачи, дней</label><input id="welcome-days" class="form-control" type="number" min="1" max="365" step="1" name="welcome_days" value="<?= (int)$config['d'] ?>" required></div>
            <div class="form-group"><label class="form-label" for="welcome-title">Название в личном кабинете</label><input id="welcome-title" class="form-control" name="welcome_title" maxlength="150" value="<?= welcome_admin_e($config['t']) ?>" required></div>
            <p style="font-size:.85rem;color:var(--text-secondary);margin:0;">При отсутствии свободных кодов или после отключения выдача откладывается. После включения подходящие клиенты без ранее выданного промокода смогут получить его при входе в кабинет.</p>
            <div><button class="btn btn-primary" type="submit" name="save_welcome_promo" value="1"><i class="fa-solid fa-floppy-disk"></i> Сохранить настройки</button></div>
        </form>
        <script>(function(){const select=document.getElementById('welcome-guid'),stock=document.getElementById('welcome-stock');function show(){stock.textContent=select.options[select.selectedIndex]?.dataset.info||'Выберите шаблон, чтобы увидеть запас.';}select.addEventListener('change',show);show();})();</script>
    </div>
    <?php
}
