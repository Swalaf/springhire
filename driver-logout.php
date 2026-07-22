<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/config.php';

// Clear driver session
$_SESSION = [];
if (isset($_COOKIE['driver_remember'])) {
    setcookie('driver_remember', '', time() - 3600, '/', '', isset($_SERVER['HTTPS']), true);
}
session_destroy();
header('Location: ' . BASE_URL . '/driver-login.php');
exit;
?>
