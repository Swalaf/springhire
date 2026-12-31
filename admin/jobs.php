<?php
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/jobs.php';

// Actions
if ($conn && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $act = $_POST['act'] ?? '';
    if ($id && in_array($act, ['hide', 'active', 'closed'], true)) {
        $st = $act === 'hide' ? 'hidden' : $act;
        @mysqli_query($conn, "UPDATE jobs SET status='$st' WHERE id=$id");
        audit_log($conn, 'job_' . $st, 'Job #' . $id . ' set to ' . $st . ' by admin');
    } elseif ($id && $act === 'delete') {
        @mysqli_query($conn, "DELETE FROM job_applications WHERE job_id=$id");
        @mysqli_query($conn, "DELETE FROM saved_jobs WHERE job_id=$id");
        @mysqli_query($conn, "DELETE FROM jobs WHERE id=$id");
        audit_log($conn, 'job_deleted', 'Job #' . $id . ' deleted by admin');
    }
    header('Location: jobs.php?' . http_build_query(['origin' => $_GET['origin'] ?? '', 'status' => $_GET['status'] ?? '', 'q' => $_GET['q'] ?? '']));
    exit;
}

$origin = in_array($_GET['origin'] ?? '', ['native', 'imported'], true) ? $_GET['origin'] : '';
$status = in_array($_GET['status'] ?? '', ['active', 'closed', 'expired', 'hidden', 'paused'], true) ? $_GET['status'] : '';
$q = trim((string)($_GET['q'] ?? ''));
$where = ['1=1'];
if ($origin) $where[] = "origin='$origin'";
if ($status) $where[] = "status='$status'";
if ($q !== '' && $conn) { $e = mysqli_real_escape_string($conn, $q); $where[] = "(title LIKE '%$e%' OR company LIKE '%$e%' OR source_name LIKE '%$e%')"; }
$jobs = [];
$counts = ['native' => 0, 'imported' => 0, 'live' => 0, 'applications' => 0];
$runs = [];
if ($conn) {
    $r = @mysqli_query($conn, 'SELECT * FROM jobs WHERE ' . implode(' AND ', $where) . ' ORDER BY published_at DESC LIMIT 200');
    if ($r) $jobs = mysqli_fetch_all($r, MYSQLI_ASSOC);
    $r = @mysqli_query($conn, "SELECT SUM(origin='native') n, SUM(origin='imported') i, SUM(" . jobs_visible_sql('') . ") l FROM jobs");
    if ($r && ($x = mysqli_fetch_assoc($r))) { $counts['native'] = (int)$x['n']; $counts['imported'] = (int)$x['i']; $counts['live'] = (int)$x['l']; }
    $r = @mysqli_query($conn, 'SELECT COUNT(*) c FROM job_applications');
    if ($r) $counts['applications'] = (int)mysqli_fetch_assoc($r)['c'];
    $r = @mysqli_query($conn, 'SELECT * FROM job_import_runs ORDER BY id DESC LIMIT 12');
    if ($r) $runs = mysqli_fetch_all($r, MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Jobs - SpringHire Admin</title>
<link rel="icon" type="image/svg+xml" href="/images/favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="/images/favicon-32.png">
<link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
<meta name="theme-color" content="#0F3BFF">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../css/style.css">
</head>
<body>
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
      <a href="jobs.php" class="active"><i class="fa-solid fa-briefcase"></i> Jobs</a>
      <a href="messages.php"><i class="fa-solid fa-envelope"></i> Messages</a>
      <a href="traffic.php"><i class="fa-solid fa-chart-line"></i> Traffic</a>
        <a href="audit-log.php"><i class="fa-solid fa-clipboard-list"></i> Audit Log</a>
      <a href="system-health.php"><i class="fa-solid fa-heart-pulse"></i> System Health</a>
      <a href="settings.php"><i class="fa-solid fa-sliders"></i> Settings</a>
      <a href="backup.php"><i class="fa-solid fa-database"></i> Backup</a>
      <a href="view-website.php"><i class="fa-solid fa-eye"></i> View Website As</a>
      <a href="../index.php" target="_blank"><i class="fa-solid fa-globe"></i> View Website</a>
      <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </nav>
  </aside>
    <main class="admin-main">
    <div class="admin-top">
      <div><h2 style="font-size:22px;font-weight:800">Jobs</h2><p style="font-size:12px;color:var(--gray-500)">Driver &amp; rider jobs: posted by employers or imported from other sites</p></div>
      <a href="../jobs" target="_blank" class="btn btn-white btn-sm">View jobs board ↗</a>
    </div>
    <div class="stat-grid" style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:16px">
      <div class="stat-card"><h3>Live jobs</h3><div class="val"><?php echo $counts['live']; ?></div></div>
      <div class="stat-card"><h3>Posted by employers</h3><div class="val"><?php echo $counts['native']; ?></div></div>
      <div class="stat-card"><h3>Imported</h3><div class="val"><?php echo $counts['imported']; ?></div></div>
      <div class="stat-card"><h3>Applications</h3><div class="val"><?php echo $counts['applications']; ?></div></div>
    </div>
    <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">
      <input class="input" name="q" value="<?php echo sanitize($q); ?>" placeholder="Search title, company, source" style="max-width:260px">
      <select class="input" name="origin" style="width:auto"><option value="">All origins</option><option value="native" <?php echo $origin==='native'?'selected':''; ?>>Posted by employers</option><option value="imported" <?php echo $origin==='imported'?'selected':''; ?>>Imported</option></select>
      <select class="input" name="status" style="width:auto"><option value="">Any status</option><?php foreach (['active','closed','expired','hidden'] as $s): ?><option <?php echo $status===$s?'selected':''; ?>><?php echo $s; ?></option><?php endforeach; ?></select>
      <button class="btn btn-dark btn-sm">Filter</button>
    </form>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Posted</th><th>Job</th><th>Source</th><th>Status</th><th>Views / Apps</th><th></th></tr></thead>
        <tbody>
          <?php if (!$jobs): ?><tr><td colspan="6" style="padding:20px;text-align:center;color:var(--gray-500)">No jobs yet</td></tr>
          <?php else: foreach ($jobs as $j): ?>
          <tr>
            <td style="font-size:12px;white-space:nowrap"><?php echo substr($j['published_at'],0,16); ?></td>
            <td><a href="..<?php echo sanitize(job_url($j)); ?>" target="_blank" style="font-weight:600;font-size:13px"><?php echo sanitize($j['title']); ?></a>
              <div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize(job_subtitle($j)); ?></div></td>
            <td style="font-size:12px"><?php echo $j['origin']==='native' ? 'Employer #' . (int)$j['employer_id'] : sanitize($j['source_name']); ?></td>
            <td><span class="badge <?php echo $j['status']==='active'?'badge-low':($j['status']==='hidden'?'badge-high':'badge-medium'); ?>" style="font-size:10px;text-transform:uppercase"><?php echo $j['status']; ?></span></td>
            <td style="font-size:12px"><?php echo (int)$j['views']; ?> / <?php echo (int)$j['applications_count']; ?></td>
            <td><form method="POST" style="display:flex;gap:4px"><input type="hidden" name="id" value="<?php echo (int)$j['id']; ?>">
              <?php if ($j['status']==='hidden'): ?><button name="act" value="active" class="btn btn-white btn-sm">Unhide</button>
              <?php else: ?><button name="act" value="hide" class="btn btn-white btn-sm">Hide</button><?php endif; ?>
              <button name="act" value="delete" class="btn btn-white btn-sm" onclick="return confirm('Delete this job and its applications?')">Delete</button></form></td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <h3 style="font-size:15px;margin:22px 0 8px">Recent imports</h3>
    <div class="table-wrap"><table>
      <thead><tr><th>Started</th><th>Source</th><th>Found</th><th>Added</th><th>Updated</th><th>Skipped</th><th>Problem</th></tr></thead>
      <tbody><?php if (!$runs): ?><tr><td colspan="7" style="padding:14px;text-align:center;color:var(--gray-500)">No imports have run yet</td></tr>
      <?php else: foreach ($runs as $r): ?><tr><td style="font-size:12px"><?php echo substr($r['started_at'],0,16); ?></td><td><?php echo sanitize($r['source']); ?></td><td><?php echo (int)$r['fetched']; ?></td><td><?php echo (int)$r['added']; ?></td><td><?php echo (int)$r['updated']; ?></td><td><?php echo (int)$r['skipped']; ?></td><td style="font-size:11px;color:#b91c1c"><?php echo sanitize($r['error']); ?></td></tr><?php endforeach; endif; ?></tbody>
    </table></div>
  </main>
</div>
</body>
</html>
