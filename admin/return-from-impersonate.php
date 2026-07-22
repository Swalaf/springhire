<?php
// Return from impersonation back to admin
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';

if (impersonating_active()) {
    audit_log($conn, 'admin_impersonation_end', 'Admin returned from impersonation');
}
impersonate_stop();
header('Location: dashboard.php');
exit;
?>
