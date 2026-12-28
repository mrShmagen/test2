<?php
// The bell is rendered by PHP so API errors or a slow fetch cannot make it disappear.
function pv_push_render_bell(bool $signedIn): void {
    echo '<button type="button" class="pv-push-bell" data-push-bell aria-label="Уведомления" title="Уведомления" aria-haspopup="dialog"'.($signedIn?'':' hidden').'><i class="fa-solid fa-bell" aria-hidden="true"></i><span class="pv-push-badge" hidden></span></button>';
}
?>
<?php require __DIR__.'/brand-head.php'; ?>
<link rel="stylesheet" href="push-ui.css?v=<?= filemtime(__DIR__.'/push-ui.css') ?>">
<script src="push-ui.js?v=<?= filemtime(__DIR__.'/push-ui.js') ?>" defer></script>
