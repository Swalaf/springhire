<?php
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $type = $_POST['backup_type'] ?? '';
    if ($type === 'sql' && $conn) {
        $sql = backup_export_sql($conn);
        if ($sql) {
            header('Content-Type: application/sql; charset=utf-8');
            header('Content-Disposition: attachment; filename="springhire_backup_' . date('Ymd_His') . '.sql"');
            echo $sql;
            audit_log($conn, 'backup_sql', 'Admin downloaded SQL backup');
            exit;
        }
    } elseif ($type === 'uploads') {
        $zip = __DIR__ . '/../uploads/backup_' . date('Ymd_His') . '.zip';
        if (class_exists('ZipArchive')) {
            $za = new ZipArchive();
            if ($za->open($zip, ZipArchive::CREATE) === true) {
                $root = realpath(__DIR__ . '/../uploads');
                $rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
                foreach ($rii as $f) {
                    if ($f->isDir()) continue;
                    $name = str_replace('\\', '/', $f->getPathname());
                    $za->addFile($f->getPathname(), substr($name, strlen($root) + 1));
                }
                $za->close();
                if (file_exists($zip)) {
                    header('Content-Type: application/zip');
                    header('Content-Disposition: attachment; filename="springhire_uploads_' . date('Ymd_His') . '.zip"');
                    readfile($zip);
                    @unlink($zip);
                    audit_log($conn, 'backup_uploads', 'Admin downloaded uploads backup');
                    exit;
                }
            }
        } else {
            $message = 'PHP ZipArchive is not available on this server. Contact hosting support to enable it.';
        }
    } elseif ($type === 'settings') {
        $rows = [];
        $r = @mysqli_query($conn, "SELECT setting_key, setting_value FROM system_settings");
        if ($r) while ($x = mysqli_fetch_assoc($r)) $rows[] = $x;
        if (empty($rows)) $rows = [['setting_key' => 'note', 'setting_value' => 'No settings configured']];
        export_csv_download($rows, 'settings_backup_' . date('Ymd_His'));
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Backup - SpringHire Admin</title>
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
.backup-card{border:1px solid var(--gray-100);border-radius:12px;padding:20px;background:white;display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap}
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
      <a href="backup.php" class="active"><i class="fa-solid fa-database"></i> Backup</a>
      <a href="../index.php" target="_blank"><i class="fa-solid fa-globe"></i> View Website</a>
      <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </nav>
  </aside>
  <main class="admin-main">
    <div class="admin-top">
      <div>
        <h2 style="font-size:24px;font-weight:800">Backup & Export</h2>
        <p style="font-size:13px;color:var(--gray-500)">Generate downloadable backups of your platform</p>
      </div>
    </div>
    <?php if ($message): ?><div class="alert alert-danger" style="margin-bottom:18px"><i class="fa-solid fa-circle-xmark"></i> <?php echo htmlspecialchars($message); ?></div><?php endif; ?>

    <div style="display:grid;gap:14px">
      <form method="POST" class="backup-card">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="backup_type" value="sql">
        <div style="width:48px;height:48px;border-radius:12px;background:#E0E7FF;color:#3730A3;display:grid;place-items:center;font-size:20px"><i class="fa-solid fa-database"></i></div>
        <div style="flex:1;min-width:200px">
          <h3 style="font-size:16px;margin:0 0 4px">SQL Database Backup</h3>
          <p style="font-size:13px;color:var(--gray-600);margin:0">Download all data: drivers, employers, unlocks, payments, audit log, etc.</p>
        </div>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-download"></i> Generate SQL</button>
      </form>

      <form method="POST" class="backup-card">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="backup_type" value="uploads">
        <div style="width:48px;height:48px;border-radius:12px;background:#FEF3C7;color:#92400E;display:grid;place-items:center;font-size:20px"><i class="fa-solid fa-file-zipper"></i></div>
        <div style="flex:1;min-width:200px">
          <h3 style="font-size:16px;margin:0 0 4px">Upload Documents Backup</h3>
          <p style="font-size:13px;color:var(--gray-600);margin:0">Download a ZIP archive of all uploaded passports, licences, selfies and utility bills.</p>
        </div>
        <button type="submit" class="btn btn-dark"><i class="fa-solid fa-download"></i> Download ZIP</button>
      </form>

      <form method="POST" class="backup-card">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="backup_type" value="settings">
        <div style="width:48px;height:48px;border-radius:12px;background:#E8F8F1;color:#0e9f6e;display:grid;place-items:center;font-size:20px"><i class="fa-solid fa-sliders"></i></div>
        <div style="flex:1;min-width:200px">
          <h3 style="font-size:16px;margin:0 0 4px">Settings Backup (CSV)</h3>
          <p style="font-size:13px;color:var(--gray-600);margin:0">Download all system settings as CSV (pricing, branding, Paystack keys, SMTP).</p>
        </div>
        <button type="submit" class="btn btn-dark"><i class="fa-solid fa-download"></i> Export CSV</button>
      </form>
    </div>

    <div class="form-card" style="padding:18px;margin-top:18px">
      <h3 style="font-size:14px;margin:0 0 8px"><i class="fa-solid fa-circle-info"></i> Restore</h3>
      <p style="font-size:13px;color:var(--gray-600)">To restore from an SQL backup, import the file via phpMyAdmin. The backups are generated fresh each time you click the button — safe to download multiple times.</p>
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
