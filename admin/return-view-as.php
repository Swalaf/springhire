<?php
// Return from "View Website As" back to admin
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';

if (view_as_active()) {
    audit_log($conn, 'view_as_return', 'Admin returned from View As');
}
view_as_stop();
// Clear all user sessions
unset($_SESSION['driver_id'], $_SESSION['driver_name'], $_SESSION['driver_email'], $_SESSION['driver_phone']);
unset($_SESSION['employer_id'], $_SESSION['employer_name'], $_SESSION['employer_company'], $_SESSION['employer_email'], $_SESSION['employer_plan'], $_SESSION['employer_verified']);
header('Location: dashboard.php');
exit;
?>
