<?php
/**
 * track.php - Приём событий аналитики.
 * Все POST-запросы от script.js пишутся в visits / visit_events.
 */
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false]); exit;
}

if (in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['cross-site', 'same-site'], true)) {
    http_response_code(403); echo json_encode(['ok'=>false]); exit;
}
$raw = file_get_contents('php://input', false, null, 0, 8193);
if ($raw === false || strlen($raw) > 8192) {
    http_response_code(413); echo json_encode(['ok'=>false]); exit;
}
$input = json_decode($raw, true);
if (!is_array($input) || !in_array($input['action'] ?? null, ['page_view','age_confirm','age_decline','click','heartbeat','unload'], true)
    || !is_string($input['session_id'] ?? null) || !preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/', $input['session_id'])) {
    http_response_code(400); echo json_encode(['ok'=>false]); exit;
}
if (is_file(__DIR__.'/pv_security.php')) {
    require_once __DIR__.'/pv_security.php';
    if (!pv_same_origin() || !pv_rate_limit('track', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 300, 60)) {
        http_response_code(429); echo json_encode(['ok'=>false]); exit;
    }
}

// Configuration is loaded from this site's pass.php.
require_once __DIR__ . '/pass.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
$db = mysqli_init();
mysqli_options($db, MYSQLI_OPT_CONNECT_TIMEOUT, 5);
if (!@mysqli_real_connect($db, DB_HOST, DB_USER, DB_PASS, DB_NAME, 3306)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB fail']); exit;
}
mysqli_set_charset($db, 'utf8mb4');

// Existing visits and visit_events tables are used; no runtime DDL.

function str_or_null($v, $max) {
    if (!is_string($v) || $v === '') return null;
    return mb_substr((string)$v, 0, $max);
}
function client_ip(): string {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}
function track_url($v): ?string {
    if (!is_string($v) || $v === '') return null;
    return str_or_null(preg_split('/[?#]/', $v, 2)[0], 500);
}

$action    = (string)($input['action'] ?? '');
$sessionId = str_or_null($input['session_id'] ?? '', 64) ?: bin2hex(random_bytes(16));
$page      = track_url($input['page'] ?? '');
$referer   = track_url($_SERVER['HTTP_REFERER'] ?? '');
$ip        = client_ip();
$ua        = str_or_null($_SERVER['HTTP_USER_AGENT'] ?? '', 2000);

// Find active visit.
$visitId = 0;
$stmt = mysqli_prepare($db, "SELECT id FROM visits WHERE session_id = ? AND last_seen_at > (NOW() - INTERVAL 30 MINUTE) ORDER BY id DESC LIMIT 1");
mysqli_stmt_bind_param($stmt, 's', $sessionId);
mysqli_stmt_execute($stmt);
if ($row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) $visitId = (int)$row['id'];
mysqli_stmt_close($stmt);

// Create visit if there is no active one.
if ($visitId === 0) {
    $stmt = mysqli_prepare($db, "INSERT INTO visits (session_id, ip, user_agent, referer, landing_page) VALUES (?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, 'sssss', $sessionId, $ip, $ua, $referer, $page);
    mysqli_stmt_execute($stmt);
    $visitId = (int)mysqli_insert_id($db);
    mysqli_stmt_close($stmt);
}

switch ($action) {
    case 'age_confirm':
        $stmt = mysqli_prepare($db, "UPDATE visits SET age_confirmed = 1, last_seen_at = NOW() WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $visitId);
        mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
        break;

    case 'age_decline':
        $stmt = mysqli_prepare($db, "UPDATE visits SET closed_at = NOW(), last_seen_at = NOW(), duration_seconds = TIMESTAMPDIFF(SECOND, started_at, NOW()) WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $visitId);
        mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
        break;

    case 'click':
        $tag  = str_or_null($input['tag']  ?? '', 40);
        $text = str_or_null($input['text'] ?? '', 255);
        $href = track_url($input['href'] ?? '');
        $stmt = mysqli_prepare($db, "INSERT INTO visit_events (visit_id, event_type, page_url, element_tag, element_text, element_href) VALUES (?, 'click', ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, 'issss', $visitId, $page, $tag, $text, $href);
        mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
        break;

    case 'heartbeat':
        $stmt = mysqli_prepare($db, "UPDATE visits SET last_seen_at = NOW(), duration_seconds = TIMESTAMPDIFF(SECOND, started_at, NOW()) WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $visitId);
        mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
        break;

    case 'unload':
        $stmt = mysqli_prepare($db, "UPDATE visits SET last_seen_at = NOW(), closed_at = NOW(), exit_page = ?, duration_seconds = GREATEST(duration_seconds, TIMESTAMPDIFF(SECOND, started_at, NOW())) WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'si', $page, $visitId);
        mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
        break;

    case 'page_view':
    default:
        $stmt = mysqli_prepare($db, "UPDATE visits SET last_seen_at = NOW() WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $visitId);
        mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
        break;
}

echo json_encode(['ok' => true, 'visit_id' => $visitId, 'session_id' => $sessionId]);
} catch (Throwable $e) {
    error_log('Pivland tracker: '.get_class($e));
    http_response_code(503); echo json_encode(['ok'=>false]);
}
