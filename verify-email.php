<?php
// SpringHire - Email Verification Handler
// Powered by Spring Dispatch
// NOTE: Email verification is currently disabled. All accounts are auto-verified.

require_once 'includes/config.php';
require_once 'includes/functions.php';

$type = $_GET['type'] ?? 'driver'; // driver | employer
$login_url = ($type === 'employer') ? 'login.php' : 'driver-login.php';

// Redirect to login — email verification is no longer required
header('Location: ' . BASE_URL . '/' . $login_url . '?verified=disabled');
exit;
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Email Verification - SpringHire</title>
<link rel="icon" type="image/svg+xml" href="/images/favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="/images/favicon-32.png">
<link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
<meta name="theme-color" content="#0F3BFF">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?php echo BASE_URL; ?>/css/style.css">
<style>
.verify-wrap{min-height:100vh;display:grid;place-items:center;background:radial-gradient(800px 400px at 20% -10%, #E8ECFF 0%, transparent 60%), radial-gradient(600px 300px at 90% 10%, #FFF7CE 0%, transparent 60%), #F9FAFB;padding:20px}
.verify-card{width:100%;max-width:420px;background:white;border:1px solid var(--gray-100);border-radius:20px;box-shadow:0 20px 50px rgba(15,26,46,.08);padding:32px;text-align:center}
.verify-icon{width:64px;height:64px;border-radius:50%;display:grid;place-items:center;margin:0 auto 18px;font-size:28px}
.verify-icon.success{background:var(--success-light);color:var(--success)}
.verify-icon.error{background:#FEE2E2;color:#991B1B}
</style>
</head>
<body>
<div class="verify-wrap">
  <div class="verify-card">
    <?php if ($success || $already): ?>
    <div class="verify-icon success"><i class="fa-solid fa-check"></i></div>
    <h2 style="margin-bottom:8px"><?php echo $already ? 'Already Verified' : 'Email Verified!'; ?></h2>
    <p style="color:var(--gray-600);font-size:14px;margin-bottom:20px">Your email address has been successfully verified. You can now log in to your account.</p>
    <a href="<?php echo BASE_URL; ?>/<?php echo $type === 'employer' ? 'login.php' : 'driver-login.php'; ?>" class="btn btn-primary btn-block"><i class="fa-solid fa-right-to-bracket"></i> Go to Login</a>
    <?php else: ?>
    <div class="verify-icon error"><i class="fa-solid fa-xmark"></i></div>
    <h2 style="margin-bottom:8px">Verification Failed</h2>
    <p style="color:var(--gray-600);font-size:14px;margin-bottom:20px"><?php echo sanitize($error); ?></p>
    <a href="<?php echo BASE_URL; ?>/<?php echo $type === 'employer' ? 'login.php' : 'driver-login.php'; ?>" class="btn btn-dark btn-block"><i class="fa-solid fa-arrow-left"></i> Back to Login</a>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
