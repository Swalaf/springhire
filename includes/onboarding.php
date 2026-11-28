<?php
/**
 * Driver onboarding: quick account first, then the profile is finished step by step.
 *
 * drivers.onboarding_step
 *   0      onboarding finished (also every driver who signed up before this change)
 *   1..4   the next step the driver still has to do:
 *          1 personal details, 2 location & job, 3 documents, 4 SpringTrust assessment
 *
 * onboarding_events records each step so the admin can see where drivers drop off.
 */

const ONBOARDING_STEPS = [1 => 'Personal details', 2 => 'Location & job', 3 => 'Documents', 4 => 'SpringTrust assessment'];

/** Anonymous ID for this browser, so steps before an account exists can be counted. */
function ob_visitor_id(): string {
    $id = $_COOKIE['sh_ob'] ?? '';
    if (!preg_match('/^[a-f0-9]{24}$/', $id)) {
        $id = bin2hex(random_bytes(12));
        if (!headers_sent()) {
            setcookie('sh_ob', $id, ['expires' => time() + 60 * 60 * 24 * 90, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
        }
        $_COOKIE['sh_ob'] = $id;
    }
    return $id;
}

/**
 * Record an onboarding event. Each (visitor, event, step) is stored once, so reloading a
 * page does not inflate the numbers.
 *   events: signup_view, account_created, step_view, step_saved, completed
 */
function ob_track($conn, string $event, int $step = 0, int $driver_id = 0): void {
    if (!$conn) return;
    $vid = ob_visitor_id();
    $src = substr((string)($_SESSION['ob_source'] ?? ''), 0, 40);
    $stmt = @mysqli_prepare($conn, "INSERT IGNORE INTO onboarding_events (visitor_id, driver_id, event, step, source) VALUES (?,?,?,?,?)");
    if (!$stmt) return;
    mysqli_stmt_bind_param($stmt, 'sisis', $vid, $driver_id, $event, $step, $src);
    @mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

/** Remember where the visitor came from (utm_source, or the referring site) for the funnel report. */
function ob_remember_source(): void {
    if (!empty($_SESSION['ob_source'])) return;
    $src = $_GET['utm_source'] ?? '';
    if ($src === '' && !empty($_SERVER['HTTP_REFERER'])) {
        $host = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST) ?: '';
        if ($host !== '' && stripos($host, 'springhire.ng') === false) $src = preg_replace('/^(www\.|m\.|l\.|lm\.)/', '', $host);
    }
    $_SESSION['ob_source'] = $src !== '' ? strtolower(preg_replace('/[^a-z0-9._-]/i', '', $src)) : 'direct';
}

function ob_driver($conn, int $driver_id): ?array {
    if (!$conn || $driver_id <= 0) return null;
    $stmt = mysqli_prepare($conn, "SELECT * FROM drivers WHERE id=? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $driver_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
    mysqli_stmt_close($stmt);
    return $row;
}

/** Where a driver should go right after logging in. */
function ob_after_login_url(?array $driver): string {
    return ($driver && (int)($driver['onboarding_step'] ?? 0) > 0) ? 'register.php' : 'driver-dashboard.php';
}

/** Funnel numbers for the admin report: unique visitors/drivers reaching each point. */
function ob_funnel($conn, int $days = 30): array {
    $out = [];
    if (!$conn) return $out;
    $days = max(1, $days);
    $sql = "SELECT event, step, COUNT(DISTINCT visitor_id) n FROM onboarding_events
            WHERE created_at >= NOW() - INTERVAL $days DAY GROUP BY event, step";
    $res = @mysqli_query($conn, $sql);
    if ($res) while ($r = mysqli_fetch_assoc($res)) $out[$r['event'] . ':' . $r['step']] = (int)$r['n'];
    return $out;
}
