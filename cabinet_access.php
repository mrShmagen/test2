<?php

function pv_cabinet_audience(?array $user): string
{
    if (($user['role'] ?? '') === 'admin') return 'admin';
    return (int)($user['id'] ?? 0) === 3 ? 'user_3' : 'public';
}

function pv_cabinet_allowed($db, ?array $user): bool
{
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
