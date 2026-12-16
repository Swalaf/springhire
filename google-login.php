<?php
/**
 * "Continue with Google" for drivers and employers. See includes/google-auth.php for the flow.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/google-auth.php';

function google_fail(string $role, string $msg): void {
    $_SESSION['google_error'] = $msg;
    header('Location: ' . ($role === 'employer' ? 'login.php' : 'driver-login.php'));
    exit;
}

if (!google_enabled()) {
    google_fail($_GET['role'] ?? 'driver', 'Google sign-in is not available right now. Please use your email and password.');
}

// ---------- Step 1: send the visitor to Google ----------
if (!isset($_GET['code']) && !isset($_GET['error'])) {
    $role = ($_GET['role'] ?? '') === 'employer' ? 'employer' : 'driver';
    $state = bin2hex(random_bytes(16));
    $nonce = bin2hex(random_bytes(16));
    $_SESSION['google_oauth'] = [
        'state' => $state,
        'nonce' => $nonce,
        'role' => $role,
        'next' => max(0, (int)($_GET['next'] ?? 0)),
        'at' => time(),
    ];
    $params = [
        'client_id' => google_client_id(),
        'redirect_uri' => google_redirect_uri(),
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => $state,
        'nonce' => $nonce,
        'prompt' => 'select_account',
    ];
    header('Location: ' . GOOGLE_AUTH_ENDPOINT . '?' . http_build_query($params));
    exit;
}

// ---------- Step 2: Google sent the visitor back ----------
$pending = $_SESSION['google_oauth'] ?? null;
unset($_SESSION['google_oauth']);
$role = ($pending['role'] ?? '') === 'employer' ? 'employer' : 'driver';

if (isset($_GET['error'])) {
    // The visitor pressed Cancel on Google's screen.
    google_fail($role, 'Google sign-in was cancelled.');
}
if (!$pending || time() - (int)$pending['at'] > 600
    || !hash_equals((string)$pending['state'], (string)($_GET['state'] ?? ''))) {
    google_fail($role, 'Google sign-in expired. Please try again.');
}
if (!$conn) {
    google_fail($role, 'Service temporarily unavailable. Please try again later.');
}

$profile = google_fetch_profile((string)$_GET['code'], (string)$pending['nonce']);
if (!$profile) {
    google_fail($role, 'We could not confirm your Google account. Please try again or use your email and password.');
}

$table = $role === 'driver' ? 'drivers' : 'employers';

// Already linked to this Google account?
$row = null;
$stmt = mysqli_prepare($conn, "SELECT * FROM `$table` WHERE google_id=? LIMIT 1");
mysqli_stmt_bind_param($stmt, 's', $profile['sub']);
mysqli_stmt_execute($stmt);
$row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
mysqli_stmt_close($stmt);

// Otherwise an account with the same email (Google has verified the visitor owns it): link it.
if (!$row) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM `$table` WHERE LOWER(email)=? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $profile['email']);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
    mysqli_stmt_close($stmt);
    if ($row && empty($row['google_id'])) {
        $stmt = mysqli_prepare($conn, "UPDATE `$table` SET google_id=?, email_verified=1 WHERE id=?");
        $rid = (int)$row['id'];
        mysqli_stmt_bind_param($stmt, 'si', $profile['sub'], $rid);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        audit_log($conn, $role . '_google_linked', $row['email']);
    } elseif ($row && $row['google_id'] !== $profile['sub']) {
        // That email belongs to an account already linked to a different Google account.
        google_fail($role, 'This email is linked to a different Google account. Please log in with your password.');
    }
}

// ---------- No account yet: open the registration form prefilled ----------
if (!$row) {
    $_SESSION['google_signup'] = [
        'role' => $role,
        'sub' => $profile['sub'],
        'email' => $profile['email'],
        'name' => $profile['name'],
        'at' => time(),
    ];
    if ($role === 'driver') {
        header('Location: register.php');
    } else {
        $next = (int)$pending['next'];
        header('Location: employer-register.php' . ($next ? '?next=' . $next : ''));
    }
    exit;
}

// ---------- Log in ----------
session_regenerate_id(true);
if ($role === 'driver') {
    if (($row['status'] ?? '') === 'suspended') {
        google_fail('driver', 'This driver account is suspended. Please contact support.');
    }
    $_SESSION['driver_id'] = $row['id'];
    $_SESSION['driver_name'] = $row['full_name'];
    $_SESSION['driver_email'] = $row['email'];
    $_SESSION['driver_phone'] = $row['phone'];
    audit_log($conn, 'driver_login', $row['email'] . ' (Google)');
    header('Location: driver-dashboard.php');
    exit;
}

if (($row['status'] ?? '') !== 'active') {
    google_fail('employer', 'This employer account is suspended. Please contact support.');
}
$_SESSION['employer_id'] = $row['id'];
$_SESSION['employer_name'] = $row['contact_person'];
$_SESSION['employer_company'] = $row['company_name'];
$_SESSION['employer_email'] = $row['email'];
$_SESSION['employer_plan'] = $row['plan'] ?? 'free';
$_SESSION['employer_verified'] = (int)($row['verified_employer'] ?? 0);
audit_log($conn, 'employer_login', $row['email'] . ' (Google)');

$next = (int)$pending['next'] ?: (int)($_SESSION['unlock_intent_driver_id'] ?? 0);
header('Location: ' . ($next ? 'employer-unlock.php?driver_id=' . $next : 'employer-dashboard.php'));
exit;
