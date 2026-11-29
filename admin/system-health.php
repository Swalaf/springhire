<?php
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';

ensure_search_indexes($conn);
$checks = system_health_run($conn);
$summary = system_health_summary($checks);
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>System Health - SpringHire Admin</title>
<link rel="icon" type="image/svg+xml" href="/images/favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="/images/favicon-32.png">
<link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
<meta name="theme-color" content="#0F3BFF">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../css/style.css">
<style>
.health-card{border:1px solid var(--gray-100);border-radius:12px;padding:16px;background:white}
.health-status{font-size:11px;font-weight:800;letter-spacing:.08em;padding:4px 10px;border-radius:6px;text-transform:uppercase}
.health-status.pass{background:#E8F8F1;color:#0e9f6e}
.health-status.warn{background:#FEF3C7;color:#92400E}
.health-status.fail{background:#FEE2E2;color:#991B1B}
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
      <a href="system-health.php" class="active"><i class="fa-solid fa-heart-pulse"></i> System Health</a>
      <a href="settings.php"><i class="fa-solid fa-sliders"></i> Settings</a>
      <a href="backup.php"><i class="fa-solid fa-database"></i> Backup</a>
      <a href="../index.php" target="_blank"><i class="fa-solid fa-globe"></i> View Website</a>
      <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </nav>
  </aside>
  <main class="admin-main">
    <div class="admin-top">
      <div>
        <h2 style="font-size:24px;font-weight:800">System Health</h2>
        <p style="font-size:13px;color:var(--gray-500)">Automatic platform checks for production readiness</p>
      </div>
      <a href="?refresh=1" class="btn btn-dark btn-sm"><i class="fa-solid fa-rotate"></i> Re-run Checks</a>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-bottom:24px">
      <div class="health-card" style="background:#E8F8F1;border-color:#BBF7D0"><h3 style="font-size:11px;color:#065F46;letter-spacing:.08em;text-transform:uppercase;margin:0 0 4px">PASS</h3><div style="font-size:32px;font-weight:800;color:#0e9f6e"><?php echo $summary['pass']; ?></div></div>
      <div class="health-card" style="background:#FEF3C7;border-color:#FDE68A"><h3 style="font-size:11px;color:#92400E;letter-spacing:.08em;text-transform:uppercase;margin:0 0 4px">WARNING</h3><div style="font-size:32px;font-weight:800;color:#92400E"><?php echo $summary['warn']; ?></div></div>
      <div class="health-card" style="background:#FEE2E2;border-color:#FCA5A5"><h3 style="font-size:11px;color:#991B1B;letter-spacing:.08em;text-transform:uppercase;margin:0 0 4px">FAILED</h3><div style="font-size:32px;font-weight:800;color:#991B1B"><?php echo $summary['fail']; ?></div></div>
      <div class="health-card"><h3 style="font-size:11px;color:var(--gray-500);letter-spacing:.08em;text-transform:uppercase;margin:0 0 4px">TOTAL</h3><div style="font-size:32px;font-weight:800"><?php echo $summary['total']; ?></div></div>
    </div>

    <div style="display:grid;gap:12px">
      <?php foreach ($checks as $c):
        $cls = $c['status'] === 'PASS' ? 'pass' : ($c['status'] === 'WARNING' ? 'warn' : 'fail');
        $icon = $c['status'] === 'PASS' ? 'fa-circle-check' : ($c['status'] === 'WARNING' ? 'fa-triangle-exclamation' : 'fa-circle-xmark');
        $fix = '';
        if ($c['name'] === 'Database Connection' && $c['status'] === 'FAILED') $fix = 'Suggested fix: Edit includes/config.php with valid cPanel MySQL credentials.';
        if ($c['name'] === 'Uploads Directory' && $c['status'] === 'FAILED') $fix = 'Suggested fix: chmod 755 the uploads/ directory via cPanel File Manager.';
        if ($c['name'] === 'Email (PHP mail)' && $c['status'] === 'FAILED') $fix = 'Suggested fix: Contact cPanel hosting to enable PHP mail() or configure SMTP.';
        if ($c['name'] === 'Paystack' && $c['status'] === 'WARNING') $fix = 'Suggested fix: Add Paystack test/live keys in includes/config.php for live payments.';
        if ($c['name'] === 'Image Files' && $c['status'] === 'WARNING') $fix = 'Suggested fix: Re-upload missing profile photos or remove broken records.';
      ?>
      <div class="health-card" style="display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap">
        <i class="fa-solid <?php echo $icon; ?>" style="font-size:20px;color:<?php echo $cls==='pass'?'#0e9f6e':($cls==='warn'?'#F59E0B':'#EF4444'); ?>;margin-top:2px"></i>
        <div style="flex:1;min-width:200px">
          <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:4px">
            <div style="font-weight:700;font-size:15px"><?php echo htmlspecialchars($c['name']); ?></div>
            <span class="health-status <?php echo $cls; ?>"><?php echo $c['status']; ?></span>
          </div>
          <div style="font-size:13px;color:var(--gray-600)"><?php echo htmlspecialchars($c['detail']); ?></div>
          <?php if ($fix): ?><div style="font-size:12px;margin-top:6px;padding:8px 10px;background:#EFF6FF;border-left:3px solid var(--primary);border-radius:6px;color:#1E40AF"><?php echo $fix; ?></div><?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="form-card" style="padding:18px;margin-top:24px">
      <h3 style="font-size:15px;margin:0 0 10px"><i class="fa-solid fa-rocket"></i> Production Checklist</h3>
      <ul style="font-size:13px;color:var(--gray-600);margin:0;padding-left:18px;line-height:1.8">
        <li>Set Paystack live keys in <code>includes/config.php</code></li>
        <li>Confirm APP_ENV=production and PAYMENT_MODE=live</li>
        <li>Change default admin password after first login</li>
        <li>Verify email delivery (registration, reset, payments)</li>
        <li>Test unlock + unlimited subscription payments end-to-end</li>
        <li>Ensure HTTPS is forced on the live domain</li>
      </ul>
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
