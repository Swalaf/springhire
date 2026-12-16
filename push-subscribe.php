<?php
/**
 * Save or remove a browser's push subscription for job alerts.
 * POST JSON: {endpoint, keys:{p256dh, auth}, contentEncoding, types:[], states:[]}
 * POST JSON: {endpoint, unsubscribe:true}
 * Same-site requests only. Logged-in drivers/employers are linked to their account;
 * drivers' preferences default to their own driver type and states.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/push.php';
header('Content-Type: application/json');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$host = $_SERVER['HTTP_HOST'] ?? '';
$origin_host = $origin !== '' ? parse_url($origin, PHP_URL_HOST) . (parse_url($origin, PHP_URL_PORT) ? ':' . parse_url($origin, PHP_URL_PORT) : '') : '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($origin !== '' && strcasecmp($origin_host, $host) !== 0)) {
    http_response_code(403); echo '{"ok":false}'; exit;
}
$in = json_decode(file_get_contents('php://input'), true);
$endpoint = (string)($in['endpoint'] ?? '');
if (!$conn || !preg_match('#^https://[a-z0-9.-]+(:\d+)?/#i', $endpoint) || strlen($endpoint) > 1000) {
    http_response_code(400); echo '{"ok":false}'; exit;
}
$hash = hash('sha256', $endpoint);

if (!empty($in['unsubscribe'])) {
    $st = mysqli_prepare($conn, 'DELETE FROM push_subscriptions WHERE endpoint_hash=?');
    mysqli_stmt_bind_param($st, 's', $hash); mysqli_stmt_execute($st);
    echo '{"ok":true}'; exit;
}

$p256 = (string)($in['keys']['p256dh'] ?? '');
$auth = (string)($in['keys']['auth'] ?? '');
if (!preg_match('/^[A-Za-z0-9_\-=+\/]{40,200}$/', $p256) || !preg_match('/^[A-Za-z0-9_\-=+\/]{10,100}$/', $auth)) {
    http_response_code(400); echo '{"ok":false}'; exit;
}
$enc = in_array($in['contentEncoding'] ?? '', ['aes128gcm', 'aesgcm'], true) ? $in['contentEncoding'] : 'aes128gcm';

$utype = 'visitor'; $uid = 0;
$types = array_values(array_intersect((array)($in['types'] ?? []), DRIVER_TYPES));
$states = array_values(array_intersect((array)($in['states'] ?? []), NIGERIA_STATES));
if (driver_logged_in()) {
    $utype = 'driver'; $uid = (int)$_SESSION['driver_id'];
    if (!$types && !$states) {
        $r = @mysqli_query($conn, "SELECT driver_type, state, preferred_work_state FROM drivers WHERE id=$uid");
        if ($r && ($d = mysqli_fetch_assoc($r))) {
            if ($d['driver_type'] !== '') $types = [$d['driver_type']];
            $states = array_values(array_unique(array_filter([$d['state'], $d['preferred_work_state']])));
        }
    }
} elseif (employer_logged_in()) {
    $utype = 'employer'; $uid = (int)$_SESSION['employer_id'];
}
$t = implode('|', $types); $s = implode('|', $states);
$alerts = $utype === 'employer' ? 0 : 1; // employers get applicant alerts, not job alerts

$st = mysqli_prepare($conn, 'INSERT INTO push_subscriptions (user_type, user_id, endpoint, endpoint_hash, p256dh, auth, content_encoding, driver_types, states, job_alerts)
    VALUES (?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE user_type=VALUES(user_type), user_id=VALUES(user_id), p256dh=VALUES(p256dh), auth=VALUES(auth),
    content_encoding=VALUES(content_encoding), driver_types=VALUES(driver_types), states=VALUES(states), job_alerts=VALUES(job_alerts)');
mysqli_stmt_bind_param($st, 'sisssssssi', $utype, $uid, $endpoint, $hash, $p256, $auth, $enc, $t, $s, $alerts);
$ok = mysqli_stmt_execute($st);
echo json_encode(['ok' => (bool)$ok, 'types' => $types, 'states' => $states]);
