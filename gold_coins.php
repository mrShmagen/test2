<?php
require_once __DIR__.'/cabinet_access.php';
/** Internal currency, separate from loyalty points and discount cards. */
function pv_gold_balance($db, int $userId): ?string
{
    static $cache = [];
    if ($userId <= 0 || !$db) return null;
    if (array_key_exists($userId, $cache)) return $cache[$userId];

    // The integer comes exclusively from the authenticated session.
    $sql = "SELECT balance FROM user_gold_coins WHERE user_id = " . $userId;
    $result = mysqli_query($db, $sql);
    if (!$result && mysqli_errno($db) === 1146) {
        // One-time migration: existing installations need no manual SQL import.
        if (mysqli_query($db, "CREATE TABLE IF NOT EXISTS user_gold_coins (
            user_id INT NOT NULL PRIMARY KEY,
            balance BIGINT UNSIGNED NOT NULL DEFAULT 0,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
            $result = mysqli_query($db, $sql);
        }
    }
    if (!$result) {
        error_log('Pivland: gold coin balance unavailable');
        return $cache[$userId] = null;
    }
    $row = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    // No wallet row yet means zero; a database error does not.
    return $cache[$userId] = (string)($row['balance'] ?? '0');
}

function pv_gold_badge($db, bool $cabinet = false): void
{
    if (!pv_site_feature_enabled($db, 'cabinet_economy_enabled')) return;
    $userId = (int)($_SESSION['user']['id'] ?? 0);
    $balance = pv_gold_balance($db, $userId);
    $label = $balance === null ? 'Золотые монеты: баланс временно недоступен' : 'Золотые монеты: ' . $balance;
    ?>
    <<?= $cabinet ? 'div' : 'a' ?><?= $cabinet ? '' : ' href="cabinet.php?tab=gold" style="text-decoration:none"' ?> class="pv-gold-balance<?= $cabinet ? ' pv-gold-cabinet' : '' ?>"<?= $userId <= 0 ? ' hidden' : '' ?> title="<?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>">
        <i class="fa-solid fa-coins" aria-hidden="true"></i>
        <?php if ($cabinet): ?><span class="pv-gold-label">Золотые монеты</span><?php endif; ?>
        <strong class="pv-gold-value"><?= htmlspecialchars($balance ?? '-', ENT_QUOTES, 'UTF-8') ?></strong>
    </<?= $cabinet ? 'div' : 'a' ?>>
    <?php
}
