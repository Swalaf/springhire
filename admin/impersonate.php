<?php
// Admin Impersonation Handler
// Securely logs admin in as a Driver or Employer without changing their password.
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'dashboard.php'));
    exit;
}
require_csrf();

$type = $_POST['user_type'] ?? '';
$id = (int)($_POST['user_id'] ?? 0);
$valid = in_array($type, ['driver', 'employer'], true) && $id > 0;
if (!$valid) {
    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'dashboard.php') . '?err=bad_request');
    exit;
}

if (impersonate_start($conn, $id, $type)) {
    audit_log($conn, 'admin_impersonation', "Impersonated $type #$id");
    if ($type === 'driver') {
        header('Location: ../driver-dashboard.php');
    } else {
        header('Location: ../employer-dashboard.php');
    }
    exit;
}
header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'dashboard.php') . '?err=impersonation_failed');
exit;
?>
