<?php
session_start();
if (!isset($_SESSION['admin_logged'])) {
    header('Location: login.php');
    exit;
}
require_once '../includes/config.php';
require_once '../includes/functions.php';

$stats = [
    'total'=>0,'pending'=>0,'approved'=>0,'suspended'=>0,'verified_plus'=>0,
    'employers'=>0,'active_employers'=>0,'monthly_subscribers'=>0,
    'unlocks'=>0,'incidents'=>0,'avg_score'=>0,
    'today_revenue'=>0,'week_revenue'=>0,'month_revenue'=>0,'total_revenue'=>0,
    'pending_payments'=>0,'successful_payments'=>0,
    'unlocks_today'=>0,
];
$recent = [];
$recent_unlocks = [];
$recent_employers = [];
$recent_payments = [];
$most_viewed = null;
$most_active = null;

if ($conn) {
    ensure_search_indexes($conn);
    $tz = 'Africa/Lagos';
    $today_start = (new DateTime('now', new DateTimeZone($tz)))->setTime(0, 0, 0)->format('Y-m-d H:i:s');
    $today_end   = (new DateTime('now', new DateTimeZone($tz)))->setTime(23, 59, 59)->format('Y-m-d H:i:s');
    $week_start  = (new DateTime('monday this week', new DateTimeZone($tz)))->setTime(0, 0, 0)->format('Y-m-d H:i:s');
    $month_start = (new DateTime('first day of this month', new DateTimeZone($tz)))->setTime(0, 0, 0)->format('Y-m-d H:i:s');

    // Single query to get all stats at once - optimized for performance
    $q = @mysqli_query($conn, "SELECT
        (SELECT COUNT(*) FROM drivers) as total,
        (SELECT COUNT(*) FROM drivers WHERE status='pending') as pending,
        (SELECT COUNT(*) FROM drivers WHERE status='approved') as approved,
        (SELECT COUNT(*) FROM drivers WHERE status='suspended') as suspended,
        (SELECT COUNT(*) FROM drivers WHERE verified_plus=1) as verified_plus,
        (SELECT COUNT(*) FROM employers) as employers,
        (SELECT COUNT(*) FROM employers WHERE status='active') as active_employers,
        (SELECT COUNT(*) FROM employers WHERE subscription_status='ACTIVE' AND subscription_type='UNLIMITED_MONTHLY') as monthly_subscribers,
        (SELECT COUNT(*) FROM contact_unlocks) as unlocks,
        (SELECT COUNT(*) FROM incidents WHERE status IN ('Pending Review','Verified Incident','Suspended')) as incidents,
        (SELECT COUNT(*) FROM (SELECT id FROM contact_unlocks WHERE payment_status='pending' UNION ALL SELECT id FROM employer_payments WHERE payment_status='pending') x) as pending_payments,
        (SELECT COUNT(*) FROM (SELECT id FROM contact_unlocks WHERE payment_status IN ('paid','unlocked') UNION ALL SELECT id FROM employer_payments WHERE payment_status IN ('paid','unlocked')) x) as successful_payments,
        (SELECT COUNT(*) FROM contact_unlocks WHERE created_at BETWEEN '$today_start' AND '$today_end') as unlocks_today,
        (SELECT AVG(overall_score) FROM drivers) as avg_score");
    if ($q && ($r = mysqli_fetch_assoc($q))) {
        $stats['total'] = (int)($r['total'] ?? 0);
        $stats['pending'] = (int)($r['pending'] ?? 0);
        $stats['approved'] = (int)($r['approved'] ?? 0);
        $stats['suspended'] = (int)($r['suspended'] ?? 0);
        $stats['verified_plus'] = (int)($r['verified_plus'] ?? 0);
        $stats['employers'] = (int)($r['employers'] ?? 0);
        $stats['active_employers'] = (int)($r['active_employers'] ?? 0);
        $stats['monthly_subscribers'] = (int)($r['monthly_subscribers'] ?? 0);
        $stats['unlocks'] = (int)($r['unlocks'] ?? 0);
        $stats['incidents'] = (int)($r['incidents'] ?? 0);
        $stats['pending_payments'] = (int)($r['pending_payments'] ?? 0);
        $stats['successful_payments'] = (int)($r['successful_payments'] ?? 0);
        $stats['unlocks_today'] = (int)($r['unlocks_today'] ?? 0);
        $stats['avg_score'] = (int)round($r['avg_score'] ?? 0);
    }

    // Revenue queries - combine into single query
    $q = @mysqli_query($conn, "SELECT
        COALESCE(SUM(CASE WHEN created_at BETWEEN '$today_start' AND '$today_end' AND payment_status IN ('paid','unlocked') THEN amount ELSE 0 END), 0) as today_revenue,
        COALESCE(SUM(CASE WHEN created_at BETWEEN '$week_start' AND '$today_end' AND payment_status IN ('paid','unlocked') THEN amount ELSE 0 END), 0) as week_revenue,
        COALESCE(SUM(CASE WHEN created_at >= '$month_start' AND payment_status IN ('paid','unlocked') THEN amount ELSE 0 END), 0) as month_revenue,
        COALESCE(SUM(CASE WHEN payment_status IN ('paid','unlocked') THEN amount ELSE 0 END), 0) as total_revenue
        FROM (SELECT amount, created_at, payment_status FROM employer_payments
              UNION ALL
              SELECT amount, created_at, payment_status FROM contact_unlocks) x");
    if ($q && ($r = mysqli_fetch_assoc($q))) {
        $stats['today_revenue'] = (float)($r['today_revenue'] ?? 0);
        $stats['week_revenue'] = (float)($r['week_revenue'] ?? 0);
        $stats['month_revenue'] = (float)($r['month_revenue'] ?? 0);
        $stats['total_revenue'] = (float)($r['total_revenue'] ?? 0);
    }

    $stmt = mysqli_prepare($conn, "SELECT * FROM drivers ORDER BY created_at DESC LIMIT 6");
    if ($stmt) {
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $recent[] = $r;
        mysqli_stmt_close($stmt);
    }
    $stmt = mysqli_prepare($conn, "SELECT u.*, d.full_name FROM contact_unlocks u LEFT JOIN drivers d ON d.id=u.driver_id ORDER BY u.created_at DESC LIMIT 5");
    if ($stmt) {
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $recent_unlocks[] = $r;
        mysqli_stmt_close($stmt);
    }
    $stmt = mysqli_prepare($conn, "SELECT * FROM employers ORDER BY created_at DESC LIMIT 5");
    if ($stmt) {
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $recent_employers[] = $r;
        mysqli_stmt_close($stmt);
    }
    $stmt = mysqli_prepare($conn, "SELECT * FROM (SELECT id, employer_id, amount, payment_status, created_at FROM contact_unlocks WHERE payment_status IN ('paid','unlocked') UNION ALL SELECT id, employer_id, amount, payment_status, created_at FROM employer_payments WHERE payment_status IN ('paid','unlocked')) x ORDER BY created_at DESC LIMIT 5");
    if ($stmt) {
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $recent_payments[] = $r;
        mysqli_stmt_close($stmt);
    }
    $most_viewed = most_viewed_driver($conn);
    $most_active = most_active_employer($conn);
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard - SpringHire Admin</title>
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
.kpi-card{background:white;border:1px solid var(--gray-100);border-radius:12px;padding:18px;display:flex;gap:14px;align-items:center}
.kpi-icon{width:44px;height:44px;border-radius:12px;display:grid;place-items:center;flex-shrink:0;font-size:18px}
.kpi-val{font-size:24px;font-weight:800;line-height:1}
.kpi-label{font-size:11px;color:var(--gray-500);text-transform:uppercase;letter-spacing:.08em;margin-top:2px}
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
      <a href="dashboard.php" class="active"><i class="fa-solid fa-gauge"></i> Dashboard</a>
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
      <a href="view-website.php"><i class="fa-solid fa-eye"></i> View Website As</a>
      <a href="../index.php" target="_blank"><i class="fa-solid fa-globe"></i> View Website</a>
      <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </nav>
  </aside>
  <main class="admin-main">
    <div class="admin-top">
      <div>
        <h2 style="font-size:24px;font-weight:800">Dashboard</h2>
        <p style="font-size:13px;color:var(--gray-500)">SpringHire overview • <?php echo date('D, M j Y'); ?></p>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a href="drivers.php" class="btn btn-dark btn-sm"><i class="fa-solid fa-id-card"></i> Drivers</a>
        <a href="revenue.php" class="btn btn-white btn-sm"><i class="fa-solid fa-chart-line"></i> Revenue</a>
        <a href="settings.php" class="btn btn-white btn-sm"><i class="fa-solid fa-sliders"></i> Settings</a>
      </div>
    </div>

    <?php if (!$conn): ?><div class="alert alert-info"><i class="fa-solid fa-circle-info"></i> Database not connected. Import <code>database.sql</code>.</div><?php endif; ?>

    <h3 style="font-size:12px;color:var(--gray-500);text-transform:uppercase;letter-spacing:.08em;margin:0 0 10px;font-weight:700">💰 Revenue</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:24px">
      <div class="kpi-card"><div class="kpi-icon" style="background:#0e9f6e;color:white"><i class="fa-solid fa-sun"></i></div><div><div class="kpi-val">₦<?php echo number_format($stats['today_revenue']); ?></div><div class="kpi-label">Today's Revenue</div></div></div>
      <div class="kpi-card"><div class="kpi-icon" style="background:#3b82f6;color:white"><i class="fa-solid fa-calendar-week"></i></div><div><div class="kpi-val">₦<?php echo number_format($stats['week_revenue']); ?></div><div class="kpi-label">Weekly Revenue</div></div></div>
      <div class="kpi-card"><div class="kpi-icon" style="background:#8b5cf6;color:white"><i class="fa-solid fa-calendar"></i></div><div><div class="kpi-val">₦<?php echo number_format($stats['month_revenue']); ?></div><div class="kpi-label">Monthly Revenue</div></div></div>
      <div class="kpi-card"><div class="kpi-icon" style="background:#0F3BFF;color:white"><i class="fa-solid fa-coins"></i></div><div><div class="kpi-val">₦<?php echo number_format($stats['total_revenue']); ?></div><div class="kpi-label">Total Revenue</div></div></div>
    </div>

    <h3 style="font-size:12px;color:var(--gray-500);text-transform:uppercase;letter-spacing:.08em;margin:0 0 10px;font-weight:700">👥 People</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-bottom:24px">
      <div class="kpi-card"><div class="kpi-icon" style="background:#E0E7FF;color:#3730A3"><i class="fa-solid fa-building"></i></div><div><div class="kpi-val"><?php echo number_format($stats['employers']); ?></div><div class="kpi-label">Employer Count</div></div></div>
      <div class="kpi-card"><div class="kpi-icon" style="background:#E8F8F1;color:#0e9f6e"><i class="fa-solid fa-user-check"></i></div><div><div class="kpi-val"><?php echo number_format($stats['active_employers']); ?></div><div class="kpi-label">Active Employers</div></div></div>
      <div class="kpi-card"><div class="kpi-icon" style="background:#FEF3C7;color:#92400E"><i class="fa-solid fa-crown"></i></div><div><div class="kpi-val"><?php echo number_format($stats['monthly_subscribers']); ?></div><div class="kpi-label">Monthly Subscribers</div></div></div>
      <div class="kpi-card"><div class="kpi-icon" style="background:#E0F2FE;color:#0369A1"><i class="fa-solid fa-id-card"></i></div><div><div class="kpi-val"><?php echo number_format($stats['total']); ?></div><div class="kpi-label">Driver Count</div></div></div>
      <div class="kpi-card"><div class="kpi-icon" style="background:#FEE2E2;color:#991B1B"><i class="fa-solid fa-hourglass-half"></i></div><div><div class="kpi-val"><?php echo number_format($stats['pending']); ?></div><div class="kpi-label">Pending Drivers</div></div></div>
      <div class="kpi-card"><div class="kpi-icon" style="background:#E8F8F1;color:#0e9f6e"><i class="fa-solid fa-circle-check"></i></div><div><div class="kpi-val"><?php echo number_format($stats['approved']); ?></div><div class="kpi-label">Approved Drivers</div></div></div>
      <div class="kpi-card"><div class="kpi-icon" style="background:#EFF6FF;color:#1E40AF"><i class="fa-solid fa-badge-check"></i></div><div><div class="kpi-val"><?php echo number_format($stats['verified_plus']); ?></div><div class="kpi-label">Verified+ Drivers</div></div></div>
      <div class="kpi-card"><div class="kpi-icon" style="background:#FCE7F3;color:#9D174D"><i class="fa-solid fa-lock-open"></i></div><div><div class="kpi-val"><?php echo number_format($stats['unlocks_today']); ?></div><div class="kpi-label">Unlocks Today</div></div></div>
    </div>

    <h3 style="font-size:12px;color:var(--gray-500);text-transform:uppercase;letter-spacing:.08em;margin:0 0 10px;font-weight:700">💳 Payments</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:24px">
      <div class="kpi-card"><div class="kpi-icon" style="background:#FEF3C7;color:#92400E"><i class="fa-solid fa-clock"></i></div><div><div class="kpi-val"><?php echo number_format($stats['pending_payments']); ?></div><div class="kpi-label">Pending Payments</div></div></div>
      <div class="kpi-card"><div class="kpi-icon" style="background:#E8F8F1;color:#0e9f6e"><i class="fa-solid fa-circle-check"></i></div><div><div class="kpi-val"><?php echo number_format($stats['successful_payments']); ?></div><div class="kpi-label">Successful Payments</div></div></div>
      <?php if ($most_viewed): ?>
      <div class="kpi-card"><div class="kpi-icon" style="background:#FCE7F3;color:#9D174D"><i class="fa-solid fa-fire"></i></div><div><div class="kpi-val" style="font-size:14px"><?php echo htmlspecialchars($most_viewed['full_name']); ?></div><div class="kpi-label">Most Viewed (<?php echo (int)$most_viewed['profile_views']; ?> views)</div></div></div>
      <?php endif; ?>
      <?php if ($most_active): ?>
      <div class="kpi-card"><div class="kpi-icon" style="background:#E0E7FF;color:#3730A3"><i class="fa-solid fa-trophy"></i></div><div><div class="kpi-val" style="font-size:14px"><?php echo htmlspecialchars($most_active['company_name']); ?></div><div class="kpi-label">Most Active Employer (<?php echo (int)$most_active['unlocks']; ?> unlocks)</div></div></div>
      <?php endif; ?>
    </div>

    <div style="display:grid;grid-template-columns:1.2fr .8fr;gap:16px;margin-top:8px">
      <div>
        <div style="display:flex;justify-content:space-between;margin-bottom:10px">
          <h3 style="font-size:14px;font-weight:700">Recent Driver Registrations</h3>
          <a href="drivers.php" style="font-size:12px;color:var(--primary);font-weight:600">View all →</a>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Driver</th><th>Type</th><th>Score</th><th>Status</th><th></th></tr></thead>
            <tbody>
              <?php if (empty($recent)): ?>
              <tr><td colspan="5" style="padding:20px;text-align:center;color:var(--gray-500)">No drivers yet</td></tr>
              <?php else: foreach ($recent as $r): ?>
              <tr>
                <td>
                  <div style="font-weight:600"><?php echo sanitize($r['full_name']); ?></div>
                  <div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($r['lga']); ?>, <?php echo sanitize($r['state']); ?></div>
                </td>
                <td style="font-size:12px"><?php echo sanitize($r['driver_type']); ?></td>
                <td><span style="font-weight:700;color:<?php echo get_score_color($r['overall_score']); ?>"><?php echo (int)$r['overall_score']; ?></span></td>
                <td><span class="badge <?php echo $r['status']=='approved'?'badge-low':($r['status']=='pending'?'badge-medium':'badge-high'); ?>" style="text-transform:uppercase;font-size:10px"><?php echo $r['status']; ?></span></td>
                <td><a href="drivers.php?view=<?php echo $r['id']; ?>" class="btn btn-white btn-sm" style="padding:5px 8px;font-size:11px">View</a></td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>

        <div style="display:flex;justify-content:space-between;margin:18px 0 10px">
          <h3 style="font-size:14px;font-weight:700">Recent Payments</h3>
          <a href="revenue.php" style="font-size:12px;color:var(--primary);font-weight:600">Revenue →</a>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Date</th><th>Amount</th><th>Status</th></tr></thead>
            <tbody>
              <?php if (empty($recent_payments)): ?>
              <tr><td colspan="3" style="padding:16px;text-align:center;color:var(--gray-500);font-size:12px">No payments yet</td></tr>
              <?php else: foreach ($recent_payments as $p): ?>
              <tr>
                <td style="font-size:12px"><?php echo htmlspecialchars(substr($p['created_at'], 0, 19)); ?></td>
                <td style="font-weight:600">₦<?php echo number_format((float)$p['amount']); ?></td>
                <td><span class="badge badge-low" style="font-size:10px;text-transform:uppercase"><?php echo htmlspecialchars($p['payment_status']); ?></span></td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div>
        <h3 style="font-size:14px;font-weight:700;margin-bottom:10px">Recent Unlocks</h3>
        <div class="table-wrap" style="margin-bottom:14px">
          <table>
            <thead><tr><th>Employer</th><th>Driver</th><th>Status</th></tr></thead>
            <tbody>
              <?php if (empty($recent_unlocks)): ?>
              <tr><td colspan="3" style="padding:16px;text-align:center;color:var(--gray-500);font-size:12px">No unlocks yet</td></tr>
              <?php else: foreach ($recent_unlocks as $u): ?>
              <tr>
                <td style="font-size:12px"><div style="font-weight:600"><?php echo sanitize($u['employer_name']); ?></div></td>
                <td style="font-size:12px"><?php echo sanitize($u['full_name'] ?? '—'); ?></td>
                <td><span class="badge <?php echo $u['payment_status']=='paid'||$u['payment_status']=='unlocked'?'badge-low':'badge-medium'; ?>" style="font-size:10px;text-transform:uppercase"><?php echo $u['payment_status']; ?></span></td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
        <h3 style="font-size:14px;font-weight:700;margin-bottom:10px">Recent Registrations</h3>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Company</th><th>Contact</th></tr></thead>
            <tbody>
              <?php if (empty($recent_employers)): ?>
              <tr><td colspan="2" style="padding:16px;text-align:center;color:var(--gray-500);font-size:12px">No employers yet</td></tr>
              <?php else: foreach ($recent_employers as $e): ?>
              <tr>
                <td style="font-size:12px;font-weight:600"><?php echo sanitize($e['company_name']); ?></td>
                <td style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($e['contact_person']); ?></td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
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
