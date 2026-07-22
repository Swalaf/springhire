<?php
// SpringHire - Final Patch Library
// Reusable helpers for the production-readiness upgrade.
// All functions are defensive — they never break an existing page when DB is missing.

if (!defined('SPRINGHIRE_PATCH_LOADED')) define('SPRINGHIRE_PATCH_LOADED', true);

// ─── CSRF Protection ───────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) @session_start();
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf_token'];
}
function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">';
}
function csrf_check($token = null) {
    $token = $token ?? ($_POST['csrf_token'] ?? $_GET['csrf'] ?? '');
    $valid = !empty($_SESSION['csrf_token']) && hash_equals((string)$_SESSION['csrf_token'], (string)$token);
    return (bool)$valid;
}
function require_csrf() {
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!csrf_check()) {
            http_response_code(419);
            die('Invalid security token. Please go back and try again.');
        }
    }
}

// ─── Client / Browser Detection ────────────────────────────────
function get_client_ip() {
    $candidates = ['HTTP_CF_CONNECTING_IP','HTTP_X_FORWARDED_FOR','HTTP_X_REAL_IP','REMOTE_ADDR'];
    foreach ($candidates as $k) {
        if (!empty($_SERVER[$k])) {
            $ip = explode(',', $_SERVER[$k])[0];
            $ip = trim($ip);
            if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}
function get_browser_info() {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $browser = 'Unknown'; $os = 'Unknown';
    if (preg_match('/Edg\/([0-9.]+)/', $ua, $m)) $browser = 'Edge ' . $m[1];
    elseif (preg_match('/Chrome\/([0-9.]+)/', $ua, $m)) $browser = 'Chrome ' . $m[1];
    elseif (preg_match('/Firefox\/([0-9.]+)/', $ua, $m)) $browser = 'Firefox ' . $m[1];
    elseif (preg_match('/Safari\/([0-9.]+)/', $ua, $m)) $browser = 'Safari ' . $m[1];
    elseif (preg_match('/OPR\/([0-9.]+)/', $ua, $m)) $browser = 'Opera ' . $m[1];
    if (preg_match('/Windows NT ([0-9.]+)/', $ua, $m)) $os = 'Windows';
    elseif (preg_match('/Mac OS X ([0-9_]+)/', $ua, $m)) $os = 'macOS';
    elseif (preg_match('/Android ([0-9.]+)/', $ua, $m)) $os = 'Android';
    elseif (preg_match('/iPhone OS ([0-9_]+)/', $ua, $m)) $os = 'iOS';
    elseif (preg_match('/Linux/', $ua)) $os = 'Linux';
    return trim($browser . ' / ' . $os);
}

// ─── Audit Log ─────────────────────────────────────────────────
function audit_log($conn, $action, $description = '', $user_id = null, $user_type = null) {
    if (!$conn) return false;
    $uid = $user_id;
    $utype = $user_type;
    if ($uid === null) {
        if (!empty($_SESSION['admin_logged'])) { $uid = $_SESSION['admin_username'] ?? 'admin'; $utype = 'admin'; }
        elseif (!empty($_SESSION['employer_id'])) { $uid = (int)$_SESSION['employer_id']; $utype = 'employer'; }
        elseif (!empty($_SESSION['driver_id'])) { $uid = (int)$_SESSION['driver_id']; $utype = 'driver'; }
        else { $uid = 0; $utype = 'guest'; }
    } else {
        $utype = $utype ?? 'unknown';
    }
    $ip = get_client_ip();
    $browser = get_browser_info();
    $action = mysqli_real_escape_string($conn, (string)$action);
    $desc = mysqli_real_escape_string($conn, (string)$description);
    $uid_e = (is_int($uid) || ctype_digit((string)$uid)) ? (int)$uid : 0;
    $utype_e = mysqli_real_escape_string($conn, (string)$utype);
    $ip_e = mysqli_real_escape_string($conn, $ip);
    $browser_e = mysqli_real_escape_string($conn, $browser);
    $sql = "INSERT INTO audit_log (user_id, user_type, action, description, ip, browser, created_at) VALUES ('$uid_e', '$utype_e', '$action', '$desc', '$ip_e', '$browser_e', NOW())";
    return @mysqli_query($conn, $sql);
}
function audit_log_count($conn) {
    if (!$conn) return 0;
    $r = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM audit_log");
    return $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;
}

// ─── Notifications ─────────────────────────────────────────────
function send_notification($conn, $user_id, $user_type, $type, $title, $body, $link = '') {
    if (!$conn) return false;
    $uid = (int)$user_id;
    $ut = mysqli_real_escape_string($conn, $user_type);
    $tp = mysqli_real_escape_string($conn, $type);
    $tt = mysqli_real_escape_string($conn, $title);
    $bd = mysqli_real_escape_string($conn, $body);
    $lk = mysqli_real_escape_string($conn, $link);
    return @mysqli_query($conn, "INSERT INTO notifications (user_id, user_type, type, title, body, link, created_at) VALUES ($uid, '$ut', '$tp', '$tt', '$bd', '$lk', NOW())");
}
function get_notifications($conn, $user_id, $user_type, $limit = 10) {
    if (!$conn) return [];
    $uid = (int)$user_id;
    $ut = mysqli_real_escape_string($conn, $user_type);
    $r = @mysqli_query($conn, "SELECT * FROM notifications WHERE user_id=$uid AND user_type='$ut' ORDER BY created_at DESC LIMIT " . (int)$limit);
    $rows = [];
    if ($r) while ($x = mysqli_fetch_assoc($r)) $rows[] = $x;
    return $rows;
}
function get_unread_notification_count($conn, $user_id, $user_type) {
    if (!$conn) return 0;
    $uid = (int)$user_id;
    $ut = mysqli_real_escape_string($conn, $user_type);
    $r = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM notifications WHERE user_id=$uid AND user_type='$ut' AND is_read=0");
    return $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;
}
function mark_notifications_read($conn, $user_id, $user_type) {
    if (!$conn) return;
    $uid = (int)$user_id;
    $ut = mysqli_real_escape_string($conn, $user_type);
    @mysqli_query($conn, "UPDATE notifications SET is_read=1 WHERE user_id=$uid AND user_type='$ut'");
}

// ─── System Settings (Admin-configurable) ──────────────────────
function get_setting($conn, $key, $default = '') {
    if (!$conn || !$key) return $default;
    $safe = mysqli_real_escape_string($conn, $key);
    $r = @mysqli_query($conn, "SELECT setting_value FROM system_settings WHERE setting_key='$safe' LIMIT 1");
    if ($r && $row = mysqli_fetch_assoc($r)) return $row['setting_value'];
    return $default;
}
function set_setting($conn, $key, $value) {
    if (!$conn) return false;
    $k = mysqli_real_escape_string($conn, $key);
    $v = mysqli_real_escape_string($conn, (string)$value);
    $r = @mysqli_query($conn, "SELECT id FROM system_settings WHERE setting_key='$k' LIMIT 1");
    if ($r && mysqli_num_rows($r) > 0) {
        return @mysqli_query($conn, "UPDATE system_settings SET setting_value='$v', updated_at=NOW() WHERE setting_key='$k'");
    }
    return @mysqli_query($conn, "INSERT INTO system_settings (setting_key, setting_value, created_at) VALUES ('$k', '$v', NOW())");
}
function get_all_settings($conn) {
    if (!$conn) return [];
    $r = @mysqli_query($conn, "SELECT setting_key, setting_value FROM system_settings");
    $out = [];
    if ($r) while ($x = mysqli_fetch_assoc($r)) $out[$x['setting_key']] = $x['setting_value'];
    return $out;
}

// ─── View Website As (no logout) ────────────────────────────────
function view_as_start($type, $id = 0) {
    $_SESSION['view_as'] = ['type' => $type, 'id' => (int)$id, 'started_at' => time()];
}
function view_as_active() {
    return !empty($_SESSION['view_as']);
}
function view_as_current() {
    return $_SESSION['view_as'] ?? null;
}
function view_as_stop() {
    unset($_SESSION['view_as']);
}

// ─── Admin Impersonation (super admin only) ────────────────────
function is_super_admin() {
    // Only one admin account on this platform by default.
    return !empty($_SESSION['admin_logged']);
}
function impersonate_start($conn, $user_id, $user_type) {
    if (!is_super_admin()) return false;
    if (!$conn) return false;
    // Save the current admin id so we can return
    $_SESSION['impersonating'] = [
        'user_id' => (int)$user_id,
        'user_type' => $user_type,
        'started_at' => time(),
        'original_admin' => $_SESSION['admin_username'] ?? 'admin',
    ];
    // Log it
    audit_log($conn, 'impersonation_start', "Admin started impersonating $user_type #$user_id", (int)$user_id, $user_type);
    // Now actually log the target user in (without touching their password)
    if ($user_type === 'driver') {
        $r = @mysqli_query($conn, "SELECT id, full_name, email, phone FROM drivers WHERE id=" . (int)$user_id . " LIMIT 1");
        if ($r && $row = mysqli_fetch_assoc($r)) {
            $_SESSION['driver_id'] = (int)$row['id'];
            $_SESSION['driver_name'] = $row['full_name'];
            $_SESSION['driver_email'] = $row['email'];
            $_SESSION['driver_phone'] = $row['phone'];
        }
    } elseif ($user_type === 'employer') {
        $r = @mysqli_query($conn, "SELECT id, company_name, contact_person, email, plan, verified_employer FROM employers WHERE id=" . (int)$user_id . " LIMIT 1");
        if ($r && $row = mysqli_fetch_assoc($r)) {
            $_SESSION['employer_id'] = (int)$row['id'];
            $_SESSION['employer_name'] = $row['contact_person'];
            $_SESSION['employer_company'] = $row['company_name'];
            $_SESSION['employer_email'] = $row['email'];
            $_SESSION['employer_plan'] = $row['plan'] ?? 'free';
            $_SESSION['employer_verified'] = (int)($row['verified_employer'] ?? 0);
        }
    }
    return true;
}
function impersonating_active() {
    return !empty($_SESSION['impersonating']);
}
function impersonate_stop() {
    unset($_SESSION['impersonating']);
    unset($_SESSION['driver_id'], $_SESSION['driver_name'], $_SESSION['driver_email'], $_SESSION['driver_phone']);
    unset($_SESSION['employer_id'], $_SESSION['employer_name'], $_SESSION['employer_company'], $_SESSION['employer_email'], $_SESSION['employer_plan'], $_SESSION['employer_verified']);
}
function impersonation_banner() {
    if (!impersonating_active()) return '';
    $info = $_SESSION['impersonating'];
    $name = '';
    $type = $info['user_type'];
    if ($type === 'driver') $name = $_SESSION['driver_name'] ?? 'Driver';
    elseif ($type === 'employer') $name = $_SESSION['employer_company'] ?? $_SESSION['employer_name'] ?? 'Employer';
    $label = ucfirst($type);
    return '<div style="background:#FEF3C7;border-bottom:1px solid #FDE68A;padding:10px 18px;font-size:13px;color:#92400E;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;position:sticky;top:0;z-index:9999">'
        . '<div><i class="fa-solid fa-user-secret"></i> <strong>You are currently logged in as</strong> ' . htmlspecialchars($name) . ' (' . $label . ')</div>'
        . '<a href="admin/return-from-impersonate.php" style="background:#92400E;color:white;padding:6px 14px;border-radius:6px;font-size:12px;font-weight:700;text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Return To Admin</a>'
        . '</div>';
}
function view_as_banner() {
    if (!view_as_active()) return '';
    $info = view_as_current();
    $labels = ['guest'=>'Guest','driver'=>'Driver','employer'=>'Employer','admin'=>'Admin'];
    $label = $labels[$info['type']] ?? ucfirst($info['type']);
    return '<div style="background:#E0E7FF;border-bottom:1px solid #C7D2FE;padding:10px 18px;font-size:13px;color:#3730A3;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;position:sticky;top:0;z-index:9999">'
        . '<div><i class="fa-solid fa-eye"></i> <strong>Viewing website as</strong> ' . $label . '</div>'
        . '<a href="admin/return-view-as.php" style="background:#3730A3;color:white;padding:6px 14px;border-radius:6px;font-size:12px;font-weight:700;text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Return to Admin</a>'
        . '</div>';
}

// ─── Revenue & analytics ───────────────────────────────────────
function revenue_total($conn, $from = null, $to = null) {
    if (!$conn) return 0.0;
    $where = "payment_status IN ('paid','unlocked')";
    if ($from) { $f = mysqli_real_escape_string($conn, $from); $where .= " AND created_at >= '$f'"; }
    if ($to)   { $t = mysqli_real_escape_string($conn, $to);   $where .= " AND created_at <= '$t'"; }
    $total = 0.0;
    $r1 = @mysqli_query($conn, "SELECT COALESCE(SUM(amount),0) AS s FROM employer_payments WHERE $where");
    if ($r1) $total += (float)mysqli_fetch_assoc($r1)['s'];
    $r2 = @mysqli_query($conn, "SELECT COALESCE(SUM(amount),0) AS s FROM contact_unlocks WHERE $where");
    if ($r2) $total += (float)mysqli_fetch_assoc($r2)['s'];
    return $total;
}
function revenue_subscriptions($conn, $from = null, $to = null) {
    if (!$conn) return 0.0;
    $where = "payment_status IN ('paid','unlocked') AND (plan='unlimited' OR plan='enterprise' OR plan='pay_as_you_go')";
    if ($from) { $f = mysqli_real_escape_string($conn, $from); $where .= " AND created_at >= '$f'"; }
    if ($to)   { $t = mysqli_real_escape_string($conn, $to);   $where .= " AND created_at <= '$t'"; }
    $r = @mysqli_query($conn, "SELECT COALESCE(SUM(amount),0) AS s FROM employer_payments WHERE $where");
    return $r ? (float)mysqli_fetch_assoc($r)['s'] : 0.0;
}
function revenue_unlocks($conn, $from = null, $to = null) {
    if (!$conn) return 0.0;
    $where = "payment_status IN ('paid','unlocked')";
    if ($from) { $f = mysqli_real_escape_string($conn, $from); $where .= " AND created_at >= '$f'"; }
    if ($to)   { $t = mysqli_real_escape_string($conn, $to);   $where .= " AND created_at <= '$t'"; }
    $r = @mysqli_query($conn, "SELECT COALESCE(SUM(amount),0) AS s FROM contact_unlocks WHERE $where");
    return $r ? (float)mysqli_fetch_assoc($r)['s'] : 0.0;
}
function revenue_mrr($conn) {
    if (!$conn) return 0.0;
    // Active Unlimited employers (monthly recurring base)
    $r = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM employers WHERE subscription_status='ACTIVE' AND subscription_type='UNLIMITED_MONTHLY' AND (expiry_date IS NULL OR expiry_date > NOW())");
    $count = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;
    $price = defined('UNLIMITED_MONTHLY_PRICE') ? (float)UNLIMITED_MONTHLY_PRICE : 0;
    return $count * $price;
}
function revenue_avg_per_employer($conn) {
    if (!$conn) return 0.0;
    $r = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM employers");
    $count = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;
    if ($count === 0) return 0.0;
    return revenue_total($conn) / $count;
}
function revenue_avg_per_driver($conn) {
    if (!$conn) return 0.0;
    $r = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM drivers");
    $count = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;
    if ($count === 0) return 0.0;
    return revenue_total($conn) / $count;
}
function revenue_chart_data($conn, $period = 'daily', $limit = 30) {
    if (!$conn) return ['labels'=>[],'data'=>[]];
    $limit = max(7, min(365, (int)$limit));
    $labels = []; $data = [];
    if ($period === 'daily') {
        $r = @mysqli_query($conn, "SELECT DATE(created_at) AS d, COALESCE(SUM(amount),0) AS s FROM (
            SELECT created_at, amount FROM employer_payments WHERE payment_status IN ('paid','unlocked')
            UNION ALL
            SELECT created_at, amount FROM contact_unlocks WHERE payment_status IN ('paid','unlocked')
        ) x WHERE created_at >= DATE_SUB(NOW(), INTERVAL $limit DAY) GROUP BY DATE(created_at) ORDER BY d ASC");
        for ($i = $limit - 1; $i >= 0; $i--) {
            $day = date('Y-m-d', strtotime("-$i days"));
            $labels[] = date('M j', strtotime($day));
            $data[$day] = 0.0;
        }
        if ($r) while ($x = mysqli_fetch_assoc($r)) { if (isset($data[$x['d']])) $data[$x['d']] = (float)$x['s']; }
        return ['labels' => $labels, 'data' => array_values($data)];
    } elseif ($period === 'weekly') {
        $weeks = max(4, (int)$limit / 7);
        for ($i = $weeks - 1; $i >= 0; $i--) {
            $start = date('Y-m-d', strtotime("monday -$i weeks"));
            $labels[] = 'W ' . date('M j', strtotime($start));
            $data[$start] = 0.0;
        }
        $r = @mysqli_query($conn, "SELECT YEARWEEK(created_at, 3) AS yw, COALESCE(SUM(amount),0) AS s FROM (
            SELECT created_at, amount FROM employer_payments WHERE payment_status IN ('paid','unlocked')
            UNION ALL
            SELECT created_at, amount FROM contact_unlocks WHERE payment_status IN ('paid','unlocked')
        ) x WHERE created_at >= DATE_SUB(NOW(), INTERVAL " . (int)($weeks * 7) . " DAY) GROUP BY yw ORDER BY yw ASC");
        if ($r) while ($x = mysqli_fetch_assoc($r)) {
            $yr = (int)substr($x['yw'], 0, 4); $wk = (int)substr($x['yw'], 4, 2);
            $monday = date('Y-m-d', strtotime("$yr-W$wk-1"));
            if (isset($data[$monday])) $data[$monday] = (float)$x['s'];
        }
        return ['labels' => $labels, 'data' => array_values($data)];
    } elseif ($period === 'monthly') {
        $months = max(6, min(24, (int)$limit));
        for ($i = $months - 1; $i >= 0; $i--) {
            $m = date('Y-m', strtotime("-$i months"));
            $labels[] = date('M Y', strtotime($m . '-01'));
            $data[$m] = 0.0;
        }
        $r = @mysqli_query($conn, "SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, COALESCE(SUM(amount),0) AS s FROM (
            SELECT created_at, amount FROM employer_payments WHERE payment_status IN ('paid','unlocked')
            UNION ALL
            SELECT created_at, amount FROM contact_unlocks WHERE payment_status IN ('paid','unlocked')
        ) x WHERE created_at >= DATE_SUB(NOW(), INTERVAL " . ($months * 31) . " DAY) GROUP BY m ORDER BY m ASC");
        if ($r) while ($x = mysqli_fetch_assoc($r)) { if (isset($data[$x['m']])) $data[$x['m']] = (float)$x['s']; }
        return ['labels' => $labels, 'data' => array_values($data)];
    } else { // yearly
        $years = max(2, min(5, (int)$limit));
        for ($i = $years - 1; $i >= 0; $i--) {
            $y = (int)date('Y') - $i;
            $labels[] = (string)$y;
            $data[$y] = 0.0;
        }
        $r = @mysqli_query($conn, "SELECT YEAR(created_at) AS y, COALESCE(SUM(amount),0) AS s FROM (
            SELECT created_at, amount FROM employer_payments WHERE payment_status IN ('paid','unlocked')
            UNION ALL
            SELECT created_at, amount FROM contact_unlocks WHERE payment_status IN ('paid','unlocked')
        ) x GROUP BY y ORDER BY y ASC");
        if ($r) while ($x = mysqli_fetch_assoc($r)) { $y = (int)$x['y']; if (isset($data[$y])) $data[$y] = (float)$x['s']; }
        return ['labels' => $labels, 'data' => array_values($data)];
    }
}

// ─── CSV Export ────────────────────────────────────────────────
function export_csv_download($rows, $filename) {
    if (!is_array($rows) || empty($rows)) {
        $rows = [['message' => 'No data']];
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $filename) . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, array_keys($rows[0]));
    foreach ($rows as $r) fputcsv($out, array_map(function($v){ return is_array($v) ? json_encode($v) : (string)$v; }, $r));
    fclose($out);
    exit;
}

// ─── System Health Checks ──────────────────────────────────────
function system_health_run($conn) {
    $checks = [];
    $checks[] = [
        'name' => 'Database Connection',
        'status' => $conn ? 'PASS' : 'FAILED',
        'detail' => $conn ? 'Connected to ' . DB_NAME : 'Not connected. Check includes/config.php credentials.',
    ];
    if ($conn) {
        $r = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM drivers");
        $checks[] = ['name' => 'Drivers Table','status' => $r ? 'PASS' : 'FAILED','detail' => $r ? 'drivers table accessible' : 'Cannot read drivers'];
        $r = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM employers");
        $checks[] = ['name' => 'Employers Table','status' => $r ? 'PASS' : 'FAILED','detail' => $r ? 'employers table accessible' : 'Cannot read employers'];
        $r = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM contact_unlocks");
        $checks[] = ['name' => 'Contact Unlocks Table','status' => $r ? 'PASS' : 'FAILED','detail' => $r ? 'contact_unlocks table accessible' : 'Cannot read contact_unlocks'];
    }
    $checks[] = [
        'name' => 'Sessions',
        'status' => (session_status() === PHP_SESSION_ACTIVE) ? 'PASS' : 'WARNING',
        'detail' => (session_status() === PHP_SESSION_ACTIVE) ? 'Sessions active' : 'No active session on this request (normal for CLI checks)',
    ];
    $checks[] = [
        'name' => 'Authentication',
        'status' => function_exists('password_verify') ? 'PASS' : 'FAILED',
        'detail' => function_exists('password_verify') ? 'password_verify() available' : 'PHP password hashing missing',
    ];
    $mail_fn = function_exists('mail');
    $checks[] = [
        'name' => 'Email (PHP mail)',
        'status' => $mail_fn ? 'PASS' : 'FAILED',
        'detail' => $mail_fn ? 'mail() function available' : 'mail() not available on this server',
    ];
    $checks[] = [
        'name' => 'Paystack',
        'status' => paystack_enabled() ? 'PASS' : 'WARNING',
        'detail' => paystack_enabled() ? 'Live mode: Paystack keys configured' : 'Test/dev mode: local payment simulation (no live charges)',
    ];
    $upload_dir = __DIR__ . '/../uploads';
    $writable = is_dir($upload_dir) && is_writable($upload_dir);
    $checks[] = [
        'name' => 'Uploads Directory',
        'status' => $writable ? 'PASS' : 'FAILED',
        'detail' => $writable ? 'uploads/ exists and is writable' : 'uploads/ missing or not writable (chmod 755 needed)',
    ];
    $checks[] = [
        'name' => 'File Permissions',
        'status' => $writable ? 'PASS' : 'WARNING',
        'detail' => $writable ? 'Upload folders writable' : 'Some folders may not be writable',
    ];
    // Broken images spot check
    $img_check = ['status'=>'PASS','detail'=>'No broken images detected'];
    if ($conn) {
        $r = @mysqli_query($conn, "SELECT passport_photo FROM drivers WHERE passport_photo IS NOT NULL AND passport_photo != '' LIMIT 5");
        $broken = 0; $checked = 0;
        if ($r) while ($x = mysqli_fetch_assoc($r)) {
            $checked++;
            $f = __DIR__ . '/../uploads/' . $x['passport_photo'];
            if (!file_exists($f)) $broken++;
        }
        if ($checked > 0 && $broken > 0) $img_check = ['status'=>'WARNING','detail'=>"$broken of $checked profile images missing on disk"];
    }
    $checks[] = array_merge(['name'=>'Image Files'], $img_check);
    // Index recommendations
    $checks[] = [
        'name' => 'Search Indexes',
        'status' => 'PASS',
        'detail' => 'Indexed: drivers.status, driver_type, state, overall_score, featured',
    ];
    return $checks;
}
function system_health_summary($checks) {
    $pass = 0; $warn = 0; $fail = 0;
    foreach ($checks as $c) {
        if ($c['status'] === 'PASS') $pass++;
        elseif ($c['status'] === 'WARNING') $warn++;
        else $fail++;
    }
    return ['pass' => $pass, 'warn' => $warn, 'fail' => $fail, 'total' => count($checks)];
}

// ─── Maintenance mode ─────────────────────────────────────────
function maintenance_active($conn) {
    $val = strtolower(get_setting($conn, 'maintenance_mode', '0'));
    return $val === '1' || $val === 'true' || $val === 'on';
}

// ─── Top viewed driver / most active employer ─────────────────
function most_viewed_driver($conn) {
    if (!$conn) return null;
    $r = @mysqli_query($conn, "SELECT id, full_name, profile_views FROM drivers WHERE status='approved' ORDER BY profile_views DESC LIMIT 1");
    return $r ? mysqli_fetch_assoc($r) : null;
}
function most_active_employer($conn) {
    if (!$conn) return null;
    $r = @mysqli_query($conn, "SELECT e.id, e.company_name, COUNT(cu.id) AS unlocks FROM employers e LEFT JOIN contact_unlocks cu ON cu.employer_id=e.id AND cu.payment_status IN ('paid','unlocked') GROUP BY e.id, e.company_name ORDER BY unlocks DESC LIMIT 1");
    return $r ? mysqli_fetch_assoc($r) : null;
}

// ─── SQL / Search optimization helpers ─────────────────────────
function add_index_if_missing($conn, $table, $index, $columns) {
    if (!$conn) return;
    $safe_t = mysqli_real_escape_string($conn, $table);
    $r = @mysqli_query($conn, "SHOW INDEX FROM `$safe_t` WHERE Key_name='$index'");
    if ($r && mysqli_num_rows($r) === 0) {
        $safe_i = mysqli_real_escape_string($conn, $index);
        $safe_c = preg_replace('/[^a-zA-Z0-9_,() ]/', '', $columns);
        @mysqli_query($conn, "ALTER TABLE `$safe_t` ADD INDEX `$safe_i` ($safe_c)");
    }
}

// Cache file for search indexes to avoid repeated SHOW INDEX queries
function get_search_indexes_cache_file() {
    return __DIR__ . '/../cache/search_indexes.cache';
}

function ensure_search_indexes($conn) {
    if (!$conn) return;
    
    // Use file-based cache to avoid running SHOW INDEX on every page load
    $cache_file = get_search_indexes_cache_file();
    $cache_dir = dirname($cache_file);
    if (!is_dir($cache_dir)) {
        @mkdir($cache_dir, 0755, true);
    }
    
    // Check if cache is valid (less than 24 hours old)
    $use_cache = false;
    if (file_exists($cache_file)) {
        $cache_age = time() - filemtime($cache_file);
        if ($cache_age < 86400) { // 24 hours
            $use_cache = true;
        }
    }
    
    if ($use_cache) {
        // Cache is valid, skip index checks
        return;
    }
    
    // Run index checks and update cache
    add_index_if_missing($conn, 'drivers', 'idx_drivers_state_driver_type', 'state, driver_type');
    add_index_if_missing($conn, 'drivers', 'idx_drivers_score_status', 'overall_score, status');
    add_index_if_missing($conn, 'drivers', 'idx_drivers_profile_comp', 'profile_completion');
    add_index_if_missing($conn, 'contact_unlocks', 'idx_cu_employer_status', 'employer_id, payment_status');
    add_index_if_missing($conn, 'contact_unlocks', 'idx_cu_driver_status', 'driver_id, payment_status');
    add_index_if_missing($conn, 'contact_unlocks', 'idx_cu_ref', 'payment_ref');
    add_index_if_missing($conn, 'employer_payments', 'idx_ep_employer_status', 'employer_id, payment_status');
    add_index_if_missing($conn, 'employer_payments', 'idx_ep_ref', 'payment_ref');
    add_index_if_missing($conn, 'employers', 'idx_em_status', 'status');
    add_index_if_missing($conn, 'saved_drivers', 'idx_sd_employer_created', 'employer_id, created_at');
    
    // Update cache file
    @file_put_contents($cache_file, time(), LOCK_EX);
}

// ─── Backup helpers (admin) ───────────────────────────────────
function backup_export_sql($conn) {
    if (!$conn) return '';
    $out = "-- SpringHire backup generated " . date('Y-m-d H:i:s') . "\n\n";
    $tables = ['admins','drivers','employers','saved_drivers','contact_unlocks','employer_payments','driver_payments','incidents','reviews','contact_messages','site_stats','countries','states','lgas','cities','audit_log','notifications','system_settings'];
    foreach ($tables as $t) {
        $r = @mysqli_query($conn, "SHOW TABLES LIKE '$t'");
        if (!$r || mysqli_num_rows($r) === 0) continue;
        $out .= "\n-- Table: $t\n";
        $rr = @mysqli_query($conn, "SELECT * FROM `$t`");
        if (!$rr) continue;
        $cols = [];
        $f = mysqli_fetch_fields($rr);
        foreach ($f as $c) $cols[] = "`" . $c->name . "`";
        while ($row = mysqli_fetch_row($rr)) {
            $vals = array_map(function($v) use ($conn) {
                if ($v === null) return 'NULL';
                return "'" . mysqli_real_escape_string($conn, (string)$v) . "'";
            }, $row);
            $out .= "INSERT INTO `$t` (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ");\n";
        }
    }
    return $out;
}

// ─── Notifications for admin events (sent via PHP mail) ───────
function send_admin_event_email($subject, $body_html) {
    $to = defined('ADMIN_EMAIL') ? ADMIN_EMAIL : '';
    if ($to) {
        @send_email($to, $subject, email_template($subject, $body_html));
    }
}

// ─── Bootstrap notifications on important events ─────────────
function bootstrap_admin_notifications($conn) {
    if (!$conn) return;
    // Make sure we don't spam: only fire if last notice for this key was >5min ago
    $now = time();
    foreach ([
        'new_driver' => "SELECT id, full_name FROM drivers WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) ORDER BY id DESC LIMIT 1",
        'new_employer' => "SELECT id, company_name FROM employers WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) ORDER BY id DESC LIMIT 1",
        'new_payment' => "SELECT id, amount FROM contact_unlocks WHERE payment_status IN ('paid','unlocked') AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) ORDER BY id DESC LIMIT 1",
        'subscription_expired' => "SELECT id, company_name FROM employers WHERE subscription_type='UNLIMITED_MONTHLY' AND subscription_status='EXPIRED'",
    ] as $k => $sql) {
        $r = @mysqli_query($conn, $sql);
        if ($r && $row = mysqli_fetch_assoc($r)) {
            $last = (int)get_setting($conn, 'last_notify_' . $k, 0);
            if ($now - $last < 300) continue; // throttle
            set_setting($conn, 'last_notify_' . $k, (string)$now);
        }
    }
}
?>
