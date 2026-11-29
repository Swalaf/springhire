<?php
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';

$filter_action = trim($_GET['action'] ?? '');
$filter_user = trim($_GET['user'] ?? '');
$rows = [];
$total = 0;
if ($conn) {
    $where = '1=1';
    $params = []; $types = '';
    if ($filter_action !== '') { $where .= ' AND action=?'; $params[] = $filter_action; $types .= 's'; }
    if ($filter_user !== '') { $where .= ' AND (user_id=? OR user_type=?)'; $params[] = $filter_user; $params[] = $filter_user; $types .= 'ss'; }
    $stmt = mysqli_prepare($conn, "SELECT * FROM audit_log WHERE $where ORDER BY id DESC LIMIT 200");
    if ($stmt) {
        if (!empty($params)) mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $rows[] = $r;
        mysqli_stmt_close($stmt);
    }
    $r2 = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM audit_log");
    if ($r2) $total = (int)mysqli_fetch_assoc($r2)['c'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Audit Log - SpringHire Admin</title>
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
        <a href="audit-log.php" class="active"><i class="fa-solid fa-clipboard-list"></i> Audit Log</a>
      <a href="system-health.php"><i class="fa-solid fa-heart-pulse"></i> System Health</a>
      <a href="settings.php"><i class="fa-solid fa-sliders"></i> Settings</a>
      <a href="backup.php"><i class="fa-solid fa-database"></i> Backup</a>
      <a href="../index.php" target="_blank"><i class="fa-solid fa-globe"></i> View Website</a>
      <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </nav>
  </aside>
  <main class="admin-main">
    <div class="admin-top">
      <div>
        <h2 style="font-size:24px;font-weight:800">Audit Log</h2>
        <p style="font-size:13px;color:var(--gray-500)"><?php echo number_format($total); ?> total events recorded</p>
      </div>
      <a href="?export=csv<?php echo $filter_action?'&action='.urlencode($filter_action):''; ?><?php echo $filter_user?'&user='.urlencode($filter_user):''; ?>" class="btn btn-dark btn-sm"><i class="fa-solid fa-file-csv"></i> Export CSV</a>
    </div>
    <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px">
      <input type="text" name="action" class="input" placeholder="Filter by action" value="<?php echo htmlspecialchars($filter_action); ?>" style="max-width:240px">
      <input type="text" name="user" class="input" placeholder="Filter by user/type" value="<?php echo htmlspecialchars($filter_user); ?>" style="max-width:200px">
      <button type="submit" class="btn btn-primary btn-sm">Filter</button>
      <a href="audit-log.php" class="btn btn-white btn-sm">Clear</a>
    </form>
    <div class="form-card" style="padding:0;overflow:hidden">
      <div class="table-wrap">
        <table>
          <thead><tr><th>Date</th><th>User</th><th>Type</th><th>Action</th><th>Description</th><th>IP</th><th>Browser</th></tr></thead>
          <tbody>
            <?php if (empty($rows)): ?>
            <tr><td colspan="7" style="padding:24px;text-align:center;color:var(--gray-500)">No audit events yet. Events will appear as users take actions.</td></tr>
            <?php else: foreach ($rows as $r): ?>
            <tr>
              <td style="font-size:12px;white-space:nowrap"><?php echo htmlspecialchars(substr($r['created_at'], 0, 19)); ?></td>
              <td style="font-size:12px"><?php echo htmlspecialchars($r['user_id']); ?></td>
              <td><span class="badge badge-soft" style="font-size:10px"><?php echo htmlspecialchars($r['user_type']); ?></span></td>
              <td style="font-size:12px;font-weight:600"><?php echo htmlspecialchars($r['action']); ?></td>
              <td style="font-size:12px;color:var(--gray-600);max-width:300px"><?php echo htmlspecialchars($r['description'] ?? ''); ?></td>
              <td style="font-size:11px;font-family:monospace;color:var(--gray-500)"><?php echo htmlspecialchars($r['ip'] ?? ''); ?></td>
              <td style="font-size:11px;color:var(--gray-500)"><?php echo htmlspecialchars($r['browser'] ?? ''); ?></td>
            </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>
</div>
<?php
// CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $csv = [];
    $r = @mysqli_query($conn, "SELECT * FROM audit_log ORDER BY id DESC LIMIT 5000");
    if ($r) while ($x = mysqli_fetch_assoc($r)) $csv[] = $x;
    if (empty($csv)) $csv = [['message' => 'No data']];
    export_csv_download($csv, 'audit_log_' . date('Ymd_His'));
}
?>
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
