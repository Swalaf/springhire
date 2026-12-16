<?php
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>View Website As - SpringHire Admin</title>
<link rel="icon" type="image/svg+xml" href="/images/favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="/images/favicon-32.png">
<link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
<meta name="theme-color" content="#0F3BFF">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../css/style.css">
<style>
.admin-shell{display:grid;grid-template-columns:240px 1fr;min-height:100vh}
.admin-sidebar{background:#0B1220;color:white;padding:18px 14px;display:flex;flex-direction:column;gap:6px}
.admin-sidebar .admin-brand{display:flex;align-items:center;gap:10px;padding:6px 8px 18px;border-bottom:1px solid rgba(255,255,255,.1);margin-bottom:14px}
.admin-sidebar .admin-nav a{color:#94A3B8;text-decoration:none;padding:10px 12px;border-radius:8px;display:flex;align-items:center;gap:10px;font-size:13.5px;font-weight:500}
.admin-sidebar .admin-nav a.active{background:rgba(15,59,255,.2);color:white}
.admin-sidebar .admin-nav a:hover{background:rgba(255,255,255,.05);color:white}
.admin-main{padding:24px 28px;background:#F8FAFC;overflow-x:auto}
.admin-top{display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;flex-wrap:wrap;gap:12px}
.admin-mobile-header{display:none;background:#0B1220;color:white;padding:14px 18px;justify-content:space-between;align-items:center}
.admin-mobile-toggle{background:none;border:1px solid rgba(255,255,255,.2);color:white;padding:6px 10px;border-radius:6px;cursor:pointer}
.admin-sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:998}
.admin-sidebar-overlay.active{display:block}
@media (max-width:768px){
  .admin-shell{grid-template-columns:1fr}
  .admin-mobile-header{display:flex}
  .admin-sidebar{position:fixed;left:-260px;top:0;bottom:0;width:240px;z-index:999;transition:left .3s}
  .admin-sidebar.open{left:0}
}
.viewas-card{border:1px solid var(--gray-100);border-radius:12px;padding:24px;background:white;text-align:center;display:flex;flex-direction:column;align-items:center;gap:8px}
.viewas-icon{width:64px;height:64px;border-radius:18px;display:grid;place-items:center;font-size:26px}
</style>
</head>
<body>
<?php echo impersonation_banner(); ?>
<?php echo view_as_banner(); ?>
<div class="admin-shell">
  <div class="admin-mobile-header">
    <div class="brand"><i class="fa-solid fa-bolt"></i> SpringHire Admin</div>
    <button class="admin-mobile-toggle" id="adminMobileToggle" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
  </div>
  <aside class="admin-sidebar" id="adminSidebar">
    <div class="admin-brand">
      <div class="logo-mark" style="background:var(--primary)"><i class="fa-solid fa-bolt"></i></div>
      <div><div style="font-weight:800">SpringHire</div><div style="font-size:11px;letter-spacing:.12em;color:var(--accent);font-weight:800">ADMIN</div></div>
    </div>
    <nav class="admin-nav">
      <a href="dashboard.php"><i class="fa-solid fa-gauge"></i> Dashboard</a>
      <a href="drivers.php"><i class="fa-solid fa-id-card"></i> Drivers</a>
      <a href="employers.php"><i class="fa-solid fa-building"></i> Employers</a>
      <a href="revenue.php"><i class="fa-solid fa-chart-line"></i> Revenue</a>
      <a href="incidents.php"><i class="fa-solid fa-triangle-exclamation"></i> Incidents</a>
      <a href="reviews.php"><i class="fa-solid fa-star"></i> Reviews</a>
      <a href="unlocks.php"><i class="fa-solid fa-lock-open"></i> Unlocks</a>
      <a href="jobs.php"><i class="fa-solid fa-briefcase"></i> Jobs</a>
      <a href="messages.php"><i class="fa-solid fa-envelope"></i> Messages</a>
      <a href="traffic.php"><i class="fa-solid fa-chart-line"></i> Traffic</a>
        <a href="audit-log.php"><i class="fa-solid fa-clipboard-list"></i> Audit Log</a>
      <a href="system-health.php"><i class="fa-solid fa-heart-pulse"></i> System Health</a>
      <a href="settings.php"><i class="fa-solid fa-sliders"></i> Settings</a>
      <a href="backup.php"><i class="fa-solid fa-database"></i> Backup</a>
      <a href="view-website.php" class="active"><i class="fa-solid fa-eye"></i> View Website As</a>
      <a href="../index.php" target="_blank"><i class="fa-solid fa-globe"></i> View Website</a>
      <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </nav>
  </aside>
  <main class="admin-main">
    <div class="admin-top">
      <div>
        <h2 style="font-size:24px;font-weight:800">View Website As</h2>
        <p style="font-size:13px;color:var(--gray-500)">Preview the website as a different user type — without logging out</p>
      </div>
    </div>

    <?php if (view_as_active()): $cur = view_as_current(); ?>
    <div class="alert alert-info" style="margin-bottom:18px">
      <i class="fa-solid fa-eye"></i> You are currently viewing the site as <strong><?php echo ucfirst($cur['type']); ?></strong>. <a href="return-view-as.php" class="btn btn-primary btn-sm" style="margin-left:8px"><i class="fa-solid fa-arrow-left"></i> Return to Admin</a>
    </div>
    <?php endif; ?>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px">
      <form method="POST" action="view-as.php" class="viewas-card">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="view_as" value="guest">
        <input type="hidden" name="redirect" value="../index.php">
        <div class="viewas-icon" style="background:#F3F4F6;color:#374151"><i class="fa-solid fa-user"></i></div>
        <h3 style="font-size:16px;margin:0">Guest</h3>
        <p style="font-size:12px;color:var(--gray-500);margin:0">Anonymous visitor browsing the site</p>
        <button type="submit" class="btn btn-dark btn-sm" style="margin-top:8px"><i class="fa-solid fa-eye"></i> View as Guest</button>
      </form>
      <form method="POST" action="view-as.php" class="viewas-card">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="view_as" value="driver">
        <input type="hidden" name="redirect" value="../driver-dashboard.php">
        <div class="viewas-icon" style="background:#E0F2FE;color:#0369A1"><i class="fa-solid fa-id-card"></i></div>
        <h3 style="font-size:16px;margin:0">Driver</h3>
        <p style="font-size:12px;color:var(--gray-500);margin:0">Logged-in driver view (most recent)</p>
        <button type="submit" class="btn btn-dark btn-sm" style="margin-top:8px"><i class="fa-solid fa-eye"></i> View as Driver</button>
      </form>
      <form method="POST" action="view-as.php" class="viewas-card">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="view_as" value="employer">
        <input type="hidden" name="redirect" value="../employer-dashboard.php">
        <div class="viewas-icon" style="background:#E0E7FF;color:#3730A3"><i class="fa-solid fa-building"></i></div>
        <h3 style="font-size:16px;margin:0">Employer</h3>
        <p style="font-size:12px;color:var(--gray-500);margin:0">Logged-in employer view (most recent)</p>
        <button type="submit" class="btn btn-dark btn-sm" style="margin-top:8px"><i class="fa-solid fa-eye"></i> View as Employer</button>
      </form>
      <form method="POST" action="view-as.php" class="viewas-card">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="view_as" value="admin">
        <input type="hidden" name="redirect" value="../index.php">
        <div class="viewas-icon" style="background:#E8F8F1;color:#0e9f6e"><i class="fa-solid fa-shield-halved"></i></div>
        <h3 style="font-size:16px;margin:0">Admin</h3>
        <p style="font-size:12px;color:var(--gray-500);margin:0">Standard admin view (clear View As)</p>
        <button type="submit" class="btn btn-dark btn-sm" style="margin-top:8px"><i class="fa-solid fa-eye"></i> View as Admin</button>
      </form>
    </div>
  </main>
</div>
<div class="admin-sidebar-overlay" id="adminSidebarOverlay"></div>
<script>
document.getElementById('adminMobileToggle')?.addEventListener('click', function() {
    document.getElementById('adminSidebar').classList.toggle('open');
    document.getElementById('adminSidebarOverlay').classList.toggle('active');
});
document.getElementById('adminSidebarOverlay')?.addEventListener('click', function() {
    document.getElementById('adminSidebar').classList.remove('open');
    this.classList.remove('active');
});
</script>
</body>
</html>
