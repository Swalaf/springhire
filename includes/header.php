<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';
$current = basename($_SERVER['PHP_SELF'] ?? 'index.php');

// Security headers (cPanel-friendly)
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-XSS-Protection: 1; mode=block');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=G-FP10EWFG8K"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());

  gtag('config', 'G-FP10EWFG8K');
</script>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo isset($page_title) ? sanitize($page_title) . ' - ' . SITE_NAME : SITE_NAME . ' - ' . TAGLINE; ?></title>
<meta name="description" content="<?php echo isset($page_desc) ? sanitize($page_desc) : 'Browse verified drivers across Nigeria. SpringHire screens drivers for integrity, reliability and professionalism. Hire with confidence.'; ?>">
<meta name="keywords" content="hire driver Nigeria, verified drivers, dispatch rider, truck driver, executive driver, SpringHire, SpringTrust">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/svg+xml" href="<?php echo BASE_URL; ?>/images/favicon.svg">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
<link rel="stylesheet" href="<?php echo BASE_URL; ?>/css/style.css">
</head>
<body>
<header class="header">
  <div class="container nav-wrap">
    <a href="<?php echo BASE_URL; ?>/index.php" class="logo">
      <div class="logo-mark"><i class="fa-solid fa-bolt"></i></div>
      <div class="logo-text">
        <span class="logo-name">SpringHire</span>
        <span class="logo-tag">BY SPRING DISPATCH</span>
      </div>
    </a>
    <nav class="nav-links" id="navLinks">
      <a href="<?php echo BASE_URL; ?>/index.php" class="<?php echo $current=='index.php'?'active':''; ?>">Home</a>
      <a href="<?php echo BASE_URL; ?>/register.php" class="<?php echo $current=='register.php'?'active':''; ?>">Register Free</a>
      <a href="<?php echo BASE_URL; ?>/find-drivers.php" class="<?php echo in_array($current, ['find-drivers.php','driver-profile.php','compare.php'])?'active':''; ?>">Find Drivers</a>
      <a href="<?php echo BASE_URL; ?>/contact.php" class="<?php echo $current=='contact.php'?'active':''; ?>">Contact</a>
      <?php if (driver_logged_in()): ?>
        <a href="<?php echo BASE_URL; ?>/driver-dashboard.php" class="<?php echo in_array($current, ['driver-dashboard.php','driver-edit-profile.php','driver-verification.php','driver-subscription.php','driver-payments.php'])?'active':''; ?>"><i class="fa-solid fa-gauge"></i> Driver Dashboard</a>
        <a href="<?php echo BASE_URL; ?>/driver-logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
      <?php elseif (employer_logged_in()): ?>
        <a href="<?php echo BASE_URL; ?>/employer-dashboard.php" class="<?php echo in_array($current,['employer-dashboard.php','employer-profile.php','employer-history.php'])?'active':''; ?>"><i class="fa-solid fa-gauge"></i> Dashboard</a>
        <a href="<?php echo BASE_URL; ?>/employer-logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
      <?php else: ?>
        <a href="<?php echo BASE_URL; ?>/driver-login.php" class="<?php echo in_array($current,['driver-login.php'])?'active':''; ?>"><i class="fa-solid fa-id-card"></i> Driver</a>
        <a href="<?php echo BASE_URL; ?>/login.php" class="<?php echo in_array($current,['login.php','employer-register.php','employer-forgot.php'])?'active':''; ?>"><i class="fa-solid fa-user"></i> Employer</a>
      <?php endif; ?>
    </nav>
    <div class="nav-actions">
      <?php if (driver_logged_in()): ?>
        <a href="<?php echo BASE_URL; ?>/driver-dashboard.php" class="btn btn-dark btn-sm">Dashboard</a>
      <?php elseif (employer_logged_in()): ?>
        <a href="<?php echo BASE_URL; ?>/employer-dashboard.php" class="btn btn-dark btn-sm">Dashboard</a>
      <?php else: ?>
        <a href="<?php echo BASE_URL; ?>/find-drivers.php" class="btn btn-dark btn-sm">Find Drivers</a>
      <?php endif; ?>
      <button class="mobile-toggle" id="mobileToggle" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
    </div>
  </div>
</header>
<a href="<?php echo whatsapp_url(); ?>" target="_blank" rel="noopener" class="whatsapp-float" aria-label="Chat on WhatsApp">
  <i class="fa-brands fa-whatsapp"></i>
</a>
<?php echo function_exists('impersonation_banner') ? impersonation_banner() : ''; ?>
<?php echo function_exists('view_as_banner') ? view_as_banner() : ''; ?>
<main>
