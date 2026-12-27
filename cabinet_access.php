<?php

function pv_cabinet_audience(?array $user): string
{
    if (($user['role'] ?? '') === 'admin') return 'admin';
    return (int)($user['id'] ?? 0) === 3 ? 'user_3' : 'public';
}

function pv_cabinet_allowed($db, ?array $user): bool
{
    if (!$user || (int)($user['id'] ?? 0) <= 0) return false;
    $audience = pv_cabinet_audience($user);
    if ($audience === 'admin') return true;
    if ($audience === 'user_3' && empty($user['cabinet_password_verified'])) return false;
    if (!$db) return false;

    $key = $audience === 'user_3' ? 'cabinet_user_3_enabled' : 'cabinet_public_enabled';
    $result = mysqli_query($db, "SELECT setting_value FROM settings WHERE setting_key = '$key'");
    if (!$result) return false;
    $row = mysqli_fetch_assoc($result);
    return $row === null || $row['setting_value'] === '1';
}

/** Global customer-facing feature visibility, independent of cabinet audience. */
function pv_site_feature_enabled($db, string $key): bool
{
    static $cache = [];
    $defaults = [
        'cabinet_progress_enabled' => true,
        'cabinet_drink_enabled' => true,
        'cabinet_lottery_enabled' => true,
        'cabinet_receipts_enabled' => true,
        'cabinet_economy_enabled' => true,
        'cabinet_referrals_enabled' => false,
        'site_games_visible' => false,
    ];
    if (!array_key_exists($key, $defaults) || !$db) return false;
    if (array_key_exists($key, $cache)) return $cache[$key];
    // Keys are restricted to the constant whitelist above.
    $result = mysqli_query($db, "SELECT setting_value FROM settings WHERE setting_key = '$key'");
    if (!$result) return $cache[$key] = false;
    $row = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    return $cache[$key] = $row === null ? $defaults[$key] : $row['setting_value'] === '1';
}
