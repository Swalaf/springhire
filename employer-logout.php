<?php
session_start();
// Clear employer session + remember cookie
unset($_SESSION['employer_id'], $_SESSION['employer_name'], $_SESSION['employer_company'], $_SESSION['employer_email'], $_SESSION['employer_plan'], $_SESSION['employer_verified']);
setcookie('employer_remember', '', time()-3600, '/');
header('Location: login.php');
exit;
?>
