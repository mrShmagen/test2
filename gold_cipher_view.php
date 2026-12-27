<?php
if (!function_exists('get_db_connection')) { http_response_code(404); exit; }
// Home page only; fail closed if settings cannot be read.
require_once __DIR__.'/gold_cipher.php';
try { $cipherVisible=pv_cipher_settings(get_db_connection())['enabled']; }
catch (Throwable $e) { $cipherVisible=false; }
if (!$cipherVisible) return;
?>
<link rel="stylesheet" href="gold_cipher.css?v=<?= (int)@filemtime(__DIR__.'/gold_cipher.css') ?>">
<section class="pv-cipher-shell container" id="pv-cipher" hidden>
    <div class="pv-cipher-card">
        <div class="pv-cipher-crest" aria-hidden="true"><i class="fa-solid fa-key"></i></div>
        <div class="pv-cipher-intro">
            <h2>Золотой шифр</h2>
            <p data-cipher-schedule></p>
            <p data-cipher-status role="status" aria-live="polite"></p>
        </div>
        <div class="pv-cipher-prize"><i class="fa-solid fa-coins" aria-hidden="true"></i> <strong data-cipher-reward>10</strong><small>золотых</small></div>
        <button type="button" class="pv-cipher-action" data-cipher-action hidden></button>
        <div class="pv-cipher-play" data-cipher-play hidden>
            <div class="pv-cipher-top"><strong>Соберите цепочку</strong><span data-cipher-clock role="timer"></span></div>
            <div class="pv-cipher-progress" aria-hidden="true"><div data-cipher-progress></div></div>
            <p>Начните с любой клетки. Выбирайте соседние по горизонтали или вертикали, чтобы повторить шифр. Клетки нельзя использовать дважды.</p>
            <div class="pv-cipher-target" data-cipher-target aria-label="Целевой шифр"></div>
            <div class="pv-cipher-grid" data-cipher-grid aria-label="Поле шифра"></div>
            <div class="pv-cipher-controls">
                <button type="button" data-cipher-undo>Отменить ход</button>
                <button type="button" class="pv-cipher-action" data-cipher-submit disabled>Проверить шифр</button>
            </div>
        </div>
        <noscript>Для участия включите JavaScript.</noscript>
    </div>
</section>
<script src="gold_cipher.js?v=<?= (int)@filemtime(__DIR__.'/gold_cipher.js') ?>" defer></script>
