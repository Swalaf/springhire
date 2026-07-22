<?php
// Save / unsave driver — lightweight handler (no HTML output), reuses session
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';

if (!employer_logged_in()) {
    header('Location: login.php');
    exit;
}

$driver_id = (int)($_GET['id'] ?? $_POST['driver_id'] ?? 0);
$action = $_GET['action'] ?? $_POST['action'] ?? 'toggle';
$redirect = $_GET['redirect'] ?? $_POST['redirect'] ?? 'find-drivers.php';

// Basic open-redirect guard: only allow relative paths
if (preg_match('/^https?:\/\//i', $redirect)) $redirect = 'find-drivers.php';
if (strpos($redirect, '..') !== false) $redirect = 'find-drivers.php';
if ($redirect === '') $redirect = 'find-drivers.php';

if (!$driver_id || !$conn) {
    header('Location: '.$redirect);
    exit;
}

$eid = (int)$_SESSION['employer_id'];

if ($action === 'remove' || $action === 'unsave') {
    $stmt = mysqli_prepare($conn, "DELETE FROM saved_drivers WHERE employer_id=? AND driver_id=?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ii", $eid, $driver_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
    header('Location: '.$redirect);
    exit;
}

$is_saved = employer_is_saved($conn, $eid, $driver_id);
if ($is_saved) {
    $stmt = mysqli_prepare($conn, "DELETE FROM saved_drivers WHERE employer_id=? AND driver_id=?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ii", $eid, $driver_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
} else {
    $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO saved_drivers (employer_id, driver_id) VALUES (?, ?)");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ii", $eid, $driver_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
    // Notify driver
    $d_res = null;
    $e_res = null;
    $stmt = mysqli_prepare($conn, "SELECT email, full_name FROM drivers WHERE id=? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $driver_id);
        mysqli_stmt_execute($stmt);
        $d_res = mysqli_stmt_get_result($stmt);
        mysqli_stmt_close($stmt);
    }
    $stmt = mysqli_prepare($conn, "SELECT company_name, contact_person FROM employers WHERE id=? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $eid);
        mysqli_stmt_execute($stmt);
        $e_res = mysqli_stmt_get_result($stmt);
        mysqli_stmt_close($stmt);
    }
    if ($d_res && $d = mysqli_fetch_assoc($d_res) && !empty($d['email']) && $e_res && $e = mysqli_fetch_assoc($e_res)) {
        send_driver_save_notification($d['email'], $d['full_name'] ?? 'Driver', $e['contact_person'] ?? 'Employer', $e['company_name'] ?? 'Employer');
    }
}

header('Location: '.$redirect);
exit;
?>
