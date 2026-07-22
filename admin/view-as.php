<?php
// View Website As - admin can preview the site as Guest, Driver, Employer, or Admin
// without logging out of the admin account.
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'dashboard.php'));
    exit;
}
require_csrf();

$type = $_POST['view_as'] ?? 'admin';
$valid = in_array($type, ['guest', 'driver', 'employer', 'admin'], true);
if (!$valid) {
    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'dashboard.php') . '?err=bad_type');
    exit;
}

// Clear all user sessions
unset($_SESSION['driver_id'], $_SESSION['driver_name'], $_SESSION['driver_email'], $_SESSION['driver_phone']);
unset($_SESSION['employer_id'], $_SESSION['employer_name'], $_SESSION['employer_company'], $_SESSION['employer_email'], $_SESSION['employer_plan'], $_SESSION['employer_verified']);

if ($type === 'driver' && $conn) {
    // Pick the most recently approved driver
    $r = @mysqli_query($conn, "SELECT id, full_name, email, phone FROM drivers WHERE status='approved' ORDER BY id DESC LIMIT 1");
    if ($r && $row = mysqli_fetch_assoc($r)) {
        $_SESSION['driver_id'] = (int)$row['id'];
        $_SESSION['driver_name'] = $row['full_name'];
        $_SESSION['driver_email'] = $row['email'];
        $_SESSION['driver_phone'] = $row['phone'];
    }
} elseif ($type === 'employer' && $conn) {
    $r = @mysqli_query($conn, "SELECT id, company_name, contact_person, email, plan, verified_employer FROM employers WHERE status='active' ORDER BY id DESC LIMIT 1");
    if ($r && $row = mysqli_fetch_assoc($r)) {
        $_SESSION['employer_id'] = (int)$row['id'];
        $_SESSION['employer_name'] = $row['contact_person'];
        $_SESSION['employer_company'] = $row['company_name'];
        $_SESSION['employer_email'] = $row['email'];
        $_SESSION['employer_plan'] = $row['plan'] ?? 'free';
        $_SESSION['employer_verified'] = (int)($row['verified_employer'] ?? 0);
    }
}

view_as_start($type);
audit_log($conn, 'view_as_switch', "Admin switched view to: $type");

$redirect = $_POST['redirect'] ?? '../index.php';
// Only allow relative paths starting with ../
if (!preg_match('#^\.\./#', $redirect)) $redirect = '../index.php';
header('Location: ' . $redirect);
exit;
?>
