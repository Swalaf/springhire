<?php
session_start();
if (!isset($_SESSION['admin_logged'])) {
    header('Location: login.php');
    exit;
}
require_once '../includes/config.php';
require_once '../includes/functions.php';

// ---------------- FILTER HANDLING ----------------
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'month';
$custom_from = isset($_GET['from']) ? $_GET['from'] : '';
$custom_to   = isset($_GET['to'])   ? $_GET['to']   : '';

$tz = 'Africa/Lagos';
$now = new DateTime('now', new DateTimeZone($tz));
$today_start = (clone $now)->setTime(0, 0, 0)->format('Y-m-d H:i:s');
$today_end   = (clone $now)->setTime(23, 59, 59)->format('Y-m-d H:i:s');

$week_start  = (clone $now)->modify('monday this week')->setTime(0, 0, 0)->format('Y-m-d H:i:s');
$week_end    = (clone $now)->setTime(23, 59, 59)->format('Y-m-d H:i:s');

$month_start = (clone $now)->modify('first day of this month')->setTime(0, 0, 0)->format('Y-m-d H:i:s');
$month_end   = (clone $now)->setTime(23, 59, 59)->format('Y-m-d H:i:s');

$year_start  = (clone $now)->modify('first day of january this year')->setTime(0, 0, 0)->format('Y-m-d H:i:s');
$year_end    = (clone $now)->setTime(23, 59, 59)->format('Y-m-d H:i:s');

switch ($filter) {
    case 'today':
        $date_from = $today_start; $date_to = $today_end; $label = 'Today';
        break;
    case 'week':
        $date_from = $week_start;  $date_to = $week_end;  $label = 'This Week';
        break;
    case 'custom':
        if ($custom_from && $custom_to) {
            $date_from = $custom_from . ' 00:00:00';
            $date_to   = $custom_to   . ' 23:59:59';
            $label = date('M j', strtotime($custom_from)) . ' – ' . date('M j, Y', strtotime($custom_to));
        } else {
            $date_from = $month_start; $date_to = $month_end; $label = 'This Month';
            $filter = 'month';
        }
        break;
    case 'month':
    default:
        $date_from = $month_start; $date_to = $month_end; $label = 'This Month';
        $filter = 'month';
        break;
}

// ---------------- HELPER: Run sum query ----------------
function rev_sum($conn, $sql, $params = []) {
    $stmt = @mysqli_prepare($conn, $sql);
    if (!$stmt) return 0.0;
    if (!empty($params)) {
        $types = str_repeat('s', count($params));
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    @mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);
    return (float)($row['total'] ?? 0);
}
function rev_count($conn, $sql, $params = []) {
    $stmt = @mysqli_prepare($conn, $sql);
    if (!$stmt) return 0;
    if (!empty($params)) {
        $types = str_repeat('s', count($params));
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    @mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);
    return (int)($row['c'] ?? 0);
}

// ---------------- DATA ----------------
$data = [
    'today' => 0, 'week' => 0, 'month' => 0, 'year' => 0, 'total' => 0,
    'pending_amt' => 0, 'pending_cnt' => 0,
    'success_amt' => 0, 'success_cnt' => 0,
    'failed_cnt' => 0, 'cancelled_cnt' => 0, 'refund_cnt' => 0,
    'sub_emp' => 0, 'verified_plus' => 0, 'unlock_single' => 0, 'other' => 0,
    'period' => 0
];

$top_plans = [];
$recent_tx = [];
$top_employers = [];
$top_unlocked = [];
$top_viewed = [];
$monthly_rev = array_fill(0, 12, 0);
$daily_rev   = [];
$highest_day = ['date' => '—', 'amount' => 0];

if ($conn) {
    // Paid-only filters
    $paid_sql = "SELECT COALESCE(SUM(amount),0) as total FROM %s WHERE payment_status='paid' AND created_at BETWEEN ? AND ?";

    $data['today'] = rev_sum($conn, sprintf($paid_sql, 'contact_unlocks'), [$today_start, $today_end])
                   + rev_sum($conn, sprintf($paid_sql, 'employer_payments'), [$today_start, $today_end]);

    $data['week']  = rev_sum($conn, sprintf($paid_sql, 'contact_unlocks'), [$week_start, $week_end])
                   + rev_sum($conn, sprintf($paid_sql, 'employer_payments'), [$week_start, $week_end]);

    $data['month'] = rev_sum($conn, sprintf($paid_sql, 'contact_unlocks'), [$month_start, $month_end])
                   + rev_sum($conn, sprintf($paid_sql, 'employer_payments'), [$month_start, $month_end]);

    $data['year']  = rev_sum($conn, sprintf($paid_sql, 'contact_unlocks'), [$year_start, $year_end])
                   + rev_sum($conn, sprintf($paid_sql, 'employer_payments'), [$year_start, $year_end]);

    $data['total'] = rev_sum($conn, "SELECT COALESCE(SUM(amount),0) as total FROM contact_unlocks WHERE payment_status='paid'")
                   + rev_sum($conn, "SELECT COALESCE(SUM(amount),0) as total FROM employer_payments WHERE payment_status='paid'");

    // Selected period revenue
    $data['period'] = rev_sum($conn, sprintf($paid_sql, 'contact_unlocks'), [$date_from, $date_to])
                    + rev_sum($conn, sprintf($paid_sql, 'employer_payments'), [$date_from, $date_to]);

    // Successful / Pending / Failed / Cancelled
    $data['success_amt'] = rev_sum($conn, "SELECT COALESCE(SUM(amount),0) as total FROM contact_unlocks WHERE payment_status='paid' AND created_at BETWEEN ? AND ?", [$date_from, $date_to])
                          + rev_sum($conn, "SELECT COALESCE(SUM(amount),0) as total FROM employer_payments WHERE payment_status='paid' AND created_at BETWEEN ? AND ?", [$date_from, $date_to]);
    $data['success_cnt'] = rev_count($conn, "SELECT COUNT(*) as c FROM contact_unlocks WHERE payment_status='paid' AND created_at BETWEEN ? AND ?", [$date_from, $date_to])
                          + rev_count($conn, "SELECT COUNT(*) as c FROM employer_payments WHERE payment_status='paid' AND created_at BETWEEN ? AND ?", [$date_from, $date_to]);

    $data['pending_amt'] = rev_sum($conn, "SELECT COALESCE(SUM(amount),0) as total FROM contact_unlocks WHERE payment_status='pending' AND created_at BETWEEN ? AND ?", [$date_from, $date_to])
                          + rev_sum($conn, "SELECT COALESCE(SUM(amount),0) as total FROM employer_payments WHERE payment_status='pending' AND created_at BETWEEN ? AND ?", [$date_from, $date_to]);
    $data['pending_cnt'] = rev_count($conn, "SELECT COUNT(*) as c FROM contact_unlocks WHERE payment_status='pending' AND created_at BETWEEN ? AND ?", [$date_from, $date_to])
                          + rev_count($conn, "SELECT COUNT(*) as c FROM employer_payments WHERE payment_status='pending' AND created_at BETWEEN ? AND ?", [$date_from, $date_to]);

    $data['failed_cnt']    = rev_count($conn, "SELECT COUNT(*) as c FROM contact_unlocks WHERE payment_status='failed' AND created_at BETWEEN ? AND ?", [$date_from, $date_to])
                           + rev_count($conn, "SELECT COUNT(*) as c FROM employer_payments WHERE payment_status='failed' AND created_at BETWEEN ? AND ?", [$date_from, $date_to]);
    $data['cancelled_cnt'] = rev_count($conn, "SELECT COUNT(*) as c FROM contact_unlocks WHERE payment_status='cancelled' AND created_at BETWEEN ? AND ?", [$date_from, $date_to])
                           + rev_count($conn, "SELECT COUNT(*) as c FROM employer_payments WHERE payment_status='cancelled' AND created_at BETWEEN ? AND ?", [$date_from, $date_to]);
    $data['refund_cnt'] = 0; // no refund column in schema

    // Breakdown
    $data['sub_emp']       = rev_sum($conn, "SELECT COALESCE(SUM(amount),0) as total FROM employer_payments WHERE payment_status='paid' AND created_at BETWEEN ? AND ?", [$date_from, $date_to]);
    $data['verified_plus'] = rev_sum($conn, "SELECT COALESCE(SUM(amount),0) as total FROM contact_unlocks WHERE payment_status='paid' AND payment_type='verified_plus' AND created_at BETWEEN ? AND ?", [$date_from, $date_to]);
    $data['unlock_single'] = rev_sum($conn, "SELECT COALESCE(SUM(amount),0) as total FROM contact_unlocks WHERE payment_status='paid' AND payment_type='unlock' AND created_at BETWEEN ? AND ?", [$date_from, $date_to]);
    $data['other']         = 0; // reserved for future payment sources

    // Recent transactions (paid + pending + failed, both tables)
    $tx_sql = "
      (SELECT 'unlock' as kind, id, employer_name as party_name, '' as driver_name,
              amount, payment_status, payment_ref, paystack_ref, 'Paystack' as method, created_at
         FROM contact_unlocks)
      UNION ALL
      (SELECT 'subscription' as kind, id, '' as party_name, '' as driver_name,
              amount, payment_status, payment_ref, paystack_ref, 'Paystack' as method, created_at
         FROM employer_payments)
      ORDER BY created_at DESC
      LIMIT 20
    ";
    $rs = @mysqli_query($conn, $tx_sql);
    if ($rs) while ($r = mysqli_fetch_assoc($rs)) {
        // For subscription, fetch employer name
        if ($r['kind'] === 'subscription' && $r['party_name'] === '' && $conn) {
            $st = @mysqli_prepare($conn, "SELECT company_name FROM employers WHERE id=(SELECT employer_id FROM employer_payments WHERE id=?)");
            if ($st) {
                $id = $r['id'];
                @mysqli_stmt_bind_param($st, 'i', $id);
                @mysqli_stmt_execute($st);
                $sr = mysqli_stmt_get_result($st);
                if ($sr && $er = mysqli_fetch_assoc($sr)) $r['party_name'] = $er['company_name'] ?? 'Employer';
                mysqli_stmt_close($st);
            }
        }
        // For unlock, fetch driver name
        if ($r['kind'] === 'unlock' && $conn) {
            $st = @mysqli_prepare($conn, "SELECT full_name FROM drivers WHERE id=(SELECT driver_id FROM contact_unlocks WHERE id=?)");
            if ($st) {
                $id = $r['id'];
                @mysqli_stmt_bind_param($st, 'i', $id);
                @mysqli_stmt_execute($st);
                $sr = mysqli_stmt_get_result($st);
                if ($sr && $dr = mysqli_fetch_assoc($sr)) $r['driver_name'] = $dr['full_name'] ?? '';
                mysqli_stmt_close($st);
            }
        }
        $recent_tx[] = $r;
    }

    // Top plans (employer_payments)
    $rs = @mysqli_query($conn, "SELECT plan, COUNT(*) as cnt, COALESCE(SUM(amount),0) as total FROM employer_payments WHERE payment_status='paid' GROUP BY plan ORDER BY cnt DESC LIMIT 5");
    if ($rs) while ($r = mysqli_fetch_assoc($rs)) $top_plans[] = $r;

    // Most active employer
    $rs = @mysqli_query($conn, "SELECT employer_id, COUNT(*) as cnt FROM contact_unlocks WHERE payment_status='paid' AND employer_id IS NOT NULL GROUP BY employer_id ORDER BY cnt DESC LIMIT 5");
    if ($rs) {
        $top_employers = [];
        while ($r = mysqli_fetch_assoc($rs)) {
            $er = @mysqli_query($conn, "SELECT company_name FROM employers WHERE id=" . (int)$r['employer_id']);
            $r['company_name'] = ($er && $row = mysqli_fetch_assoc($er)) ? $row['company_name'] : '—';
            $top_employers[] = $r;
        }
    }

    // Most unlocked drivers
    $rs = @mysqli_query($conn, "SELECT driver_id, COUNT(*) as cnt FROM contact_unlocks WHERE payment_status='paid' GROUP BY driver_id ORDER BY cnt DESC LIMIT 5");
    if ($rs) {
        $top_unlocked = [];
        while ($r = mysqli_fetch_assoc($rs)) {
            $dr = @mysqli_query($conn, "SELECT full_name FROM drivers WHERE id=" . (int)$r['driver_id']);
            $r['full_name'] = ($dr && $row = mysqli_fetch_assoc($dr)) ? $row['full_name'] : '—';
            $top_unlocked[] = $r;
        }
    }

    // Most viewed drivers
    $rs = @mysqli_query($conn, "SELECT id, full_name, profile_views FROM drivers ORDER BY profile_views DESC LIMIT 5");
    if ($rs) while ($r = mysqli_fetch_assoc($rs)) $top_viewed[] = $r;

    // Monthly revenue (current year, paid)
    $rs = @mysqli_query($conn, "SELECT MONTH(created_at) as m, COALESCE(SUM(amount),0) as total FROM contact_unlocks WHERE payment_status='paid' AND created_at BETWEEN '$year_start' AND '$year_end' GROUP BY MONTH(created_at)");
    if ($rs) while ($r = mysqli_fetch_assoc($rs)) {
        $m = (int)$r['m'] - 1;
        if ($m >= 0 && $m < 12) $monthly_rev[$m] += (float)$r['total'];
    }
    $rs = @mysqli_query($conn, "SELECT MONTH(created_at) as m, COALESCE(SUM(amount),0) as total FROM employer_payments WHERE payment_status='paid' AND created_at BETWEEN '$year_start' AND '$year_end' GROUP BY MONTH(created_at)");
    if ($rs) while ($r = mysqli_fetch_assoc($rs)) {
        $m = (int)$r['m'] - 1;
        if ($m >= 0 && $m < 12) $monthly_rev[$m] += (float)$r['total'];
    }

    // Daily revenue (selected period)
    $rs = @mysqli_query($conn, "SELECT DATE(created_at) as d, COALESCE(SUM(amount),0) as total FROM contact_unlocks WHERE payment_status='paid' AND created_at BETWEEN '$date_from' AND '$date_to' GROUP BY DATE(created_at) ORDER BY d");
    if ($rs) while ($r = mysqli_fetch_assoc($rs)) $daily_rev[$r['d']] = (float)$r['total'];
    $rs = @mysqli_query($conn, "SELECT DATE(created_at) as d, COALESCE(SUM(amount),0) as total FROM employer_payments WHERE payment_status='paid' AND created_at BETWEEN '$date_from' AND '$date_to' GROUP BY DATE(created_at) ORDER BY d");
    if ($rs) while ($r = mysqli_fetch_assoc($rs)) {
        $d = $r['d'];
        $daily_rev[$d] = ($daily_rev[$d] ?? 0) + (float)$r['total'];
    }

    // Highest revenue day (all time)
    $rs = @mysqli_query($conn, "
        SELECT d, SUM(total) as total FROM (
          SELECT DATE(created_at) as d, amount as total FROM contact_unlocks WHERE payment_status='paid'
          UNION ALL
          SELECT DATE(created_at) as d, amount as total FROM employer_payments WHERE payment_status='paid'
        ) as x GROUP BY d ORDER BY total DESC LIMIT 1
    ");
    if ($rs && $r = mysqli_fetch_assoc($rs)) {
        $highest_day = ['date' => $r['d'], 'amount' => (float)$r['total']];
    }

    // MRR + averages (auto-calculated)
    $mrr = revenue_mrr($conn);
    $avg_emp = revenue_avg_per_employer($conn);
    $avg_drv = revenue_avg_per_driver($conn);
    // Pull chart data for daily/weekly/monthly/yearly
    $chart_daily = revenue_chart_data($conn, 'daily', 30);
    $chart_weekly = revenue_chart_data($conn, 'weekly', 8);
    $chart_monthly = revenue_chart_data($conn, 'monthly', 12);
    $chart_yearly = revenue_chart_data($conn, 'yearly', 5);
}

// Top metric helpers
$most_plan = $top_plans[0] ?? null;
$most_employer = $top_employers[0] ?? null;
$most_unlocked_driver = $top_unlocked[0] ?? null;
$most_viewed_driver = $top_viewed[0] ?? null;

// Daily chart data (last 14 days or period)
$daily_labels = [];
$daily_values = [];
ksort($daily_rev);
foreach ($daily_rev as $d => $v) {
    $daily_labels[] = date('M j', strtotime($d));
    $daily_values[] = $v;
}
$daily_labels_json = json_encode($daily_labels);
$daily_values_json = json_encode($daily_values);

$months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
$monthly_values_json = json_encode(array_map(function($v){ return $v; }, $monthly_rev));
$monthly_labels_json = json_encode($months);

// ---------------- EXPORT HANDLERS ----------------
if (isset($_GET['export'])) {
    $export = $_GET['export'];
    $filename = 'revenue_' . date('Ymd_His');

    // Build rows from all paid transactions in period
    $rows = [];
    $rs = @mysqli_query($conn, "SELECT 'unlock' as kind, id, employer_name as party, amount, payment_status, payment_ref, paystack_ref, created_at FROM contact_unlocks WHERE created_at BETWEEN '$date_from' AND '$date_to'");
    if ($rs) while ($r = mysqli_fetch_assoc($rs)) $rows[] = $r;
    $rs = @mysqli_query($conn, "SELECT 'subscription' as kind, id, '' as party, amount, payment_status, payment_ref, paystack_ref, created_at FROM employer_payments WHERE created_at BETWEEN '$date_from' AND '$date_to'");
    if ($rs) while ($r = mysqli_fetch_assoc($rs)) $rows[] = $r;

    if ($export === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename={$filename}.csv");
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Type','Party','Amount','Status','Reference','Paystack Ref','Date']);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['kind'],
                $r['party'] ?: $r['kind'],
                $r['amount'],
                $r['payment_status'],
                $r['payment_ref'],
                $r['paystack_ref'],
                $r['created_at']
            ]);
        }
        fclose($out);
        exit;
    }
    if ($export === 'excel') {
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header("Content-Disposition: attachment; filename={$filename}.xls");
        echo "\xEF\xBB\xBF";
        echo "<table border='1'><thead><tr><th>Type</th><th>Party</th><th>Amount</th><th>Status</th><th>Reference</th><th>Paystack Ref</th><th>Date</th></tr></thead><tbody>";
        foreach ($rows as $r) {
            echo '<tr><td>' . htmlspecialchars($r['kind']) . '</td><td>' . htmlspecialchars($r['party'] ?: $r['kind']) . '</td><td>' . htmlspecialchars($r['amount']) . '</td><td>' . htmlspecialchars($r['payment_status']) . '</td><td>' . htmlspecialchars($r['payment_ref']) . '</td><td>' . htmlspecialchars($r['paystack_ref']) . '</td><td>' . htmlspecialchars($r['created_at']) . '</td></tr>';
        }
        echo '</tbody></table>';
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Revenue - SpringHire Admin</title>
<link rel="icon" type="image/svg+xml" href="/images/favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="/images/favicon-32.png">
<link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
<meta name="theme-color" content="#0F3BFF">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../css/style.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<style>
.rev-card { background:#fff; border:1px solid var(--gray-200); border-radius:12px; padding:16px; }
.rev-card h3 { font-size:12px; color:var(--gray-500); font-weight:600; text-transform:uppercase; letter-spacing:.05em; margin:0 0 6px 0; }
.rev-card .val { font-size:24px; font-weight:800; color:#0f172a; }
.rev-card .sub { font-size:11px; color:var(--gray-500); margin-top:4px; }
.rev-grid { display:grid; grid-template-columns:repeat(5,1fr); gap:12px; }
.rev-grid-2 { display:grid; grid-template-columns:repeat(2,1fr); gap:16px; }
.rev-grid-3 { display:grid; grid-template-columns:repeat(3,1fr); gap:16px; }
.filter-tabs { display:flex; gap:6px; flex-wrap:wrap; align-items:center; }
.filter-tabs a { padding:6px 12px; font-size:12px; font-weight:600; border-radius:8px; background:#fff; border:1px solid var(--gray-200); color:#334155; text-decoration:none; }
.filter-tabs a.active { background:var(--primary); color:#fff; border-color:var(--primary); }
.filter-tabs form { display:inline-flex; gap:4px; align-items:center; }
.filter-tabs input[type=date] { padding:5px 8px; font-size:12px; border:1px solid var(--gray-200); border-radius:6px; }
.filter-tabs button { padding:6px 10px; font-size:12px; font-weight:600; border-radius:8px; background:#0f172a; color:#fff; border:0; cursor:pointer; }
.chart-box { background:#fff; border:1px solid var(--gray-200); border-radius:12px; padding:14px; }
.chart-box h3 { font-size:14px; font-weight:700; margin:0 0 10px 0; }
.chart-canvas { position:relative; height:240px; }
.badge-low { background:#dcfce7; color:#166534; }
.badge-medium { background:#fef3c7; color:#92400e; }
.badge-high { background:#fee2e2; color:#991b1b; }
.export-btns a { padding:6px 12px; font-size:12px; font-weight:600; border-radius:8px; text-decoration:none; display:inline-flex; gap:6px; align-items:center; }
@media (max-width: 1100px) { .rev-grid { grid-template-columns:repeat(2,1fr); } .rev-grid-2, .rev-grid-3 { grid-template-columns:1fr; } }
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
      <a href="revenue.php" class="active"><i class="fa-solid fa-chart-line"></i> Revenue</a>
      <a href="incidents.php"><i class="fa-solid fa-triangle-exclamation"></i> Incidents</a>
      <a href="reviews.php"><i class="fa-solid fa-star"></i> Reviews</a>
      <a href="unlocks.php"><i class="fa-solid fa-lock-open"></i> Unlocks</a>
      <a href="jobs.php"><i class="fa-solid fa-briefcase"></i> Jobs</a>
      <a href="traffic.php"><i class="fa-solid fa-chart-line"></i> Traffic</a>
        <a href="messages.php"><i class="fa-solid fa-envelope"></i> Messages</a>
      <a href="../index.php" target="_blank"><i class="fa-solid fa-globe"></i> View Website</a>
      <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </nav>
  </aside>
  <main class="admin-main">
    <div class="admin-top">
      <div>
        <h2 style="font-size:24px;font-weight:800">Revenue Dashboard</h2>
        <p style="font-size:13px;color:var(--gray-500)">Paystack successful transactions · <?php echo sanitize($label); ?></p>
      </div>
      <div class="export-btns" style="display:flex;gap:8px">
        <a href="?<?php echo http_build_query(array_merge($_GET, ['export'=>'csv'])); ?>" class="btn btn-white btn-sm" style="background:#fff;border:1px solid var(--gray-200)"><i class="fa-solid fa-file-csv"></i> Export CSV</a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['export'=>'excel'])); ?>" class="btn btn-dark btn-sm"><i class="fa-solid fa-file-excel"></i> Export Excel</a>
      </div>
    </div>

    <?php if (!$conn): ?><div class="alert alert-info"><i class="fa-solid fa-circle-info"></i> Database not connected. Import <code>database.sql</code>.</div><?php endif; ?>

    <!-- FILTER -->
    <div class="filter-tabs" style="margin-bottom:14px">
      <a href="?filter=today"  class="<?php echo $filter=='today'?'active':''; ?>">Today</a>
      <a href="?filter=week"   class="<?php echo $filter=='week'?'active':''; ?>">This Week</a>
      <a href="?filter=month"  class="<?php echo $filter=='month'?'active':''; ?>">This Month</a>
      <a href="?filter=custom" class="<?php echo $filter=='custom'?'active':''; ?>">Custom Range</a>
      <form method="get" style="margin-left:auto">
        <input type="hidden" name="filter" value="custom">
        <input type="date" name="from" value="<?php echo sanitize($custom_from); ?>" required>
        <input type="date" name="to"   value="<?php echo sanitize($custom_to); ?>" required>
        <button type="submit"><i class="fa-solid fa-magnifying-glass"></i> Apply</button>
      </form>
    </div>

    <!-- MAIN CARDS -->
    <div class="rev-grid" style="margin-bottom:14px">
      <div class="rev-card"><h3>Today's Revenue</h3><div class="val"><?php echo format_naira($data['today']); ?></div><div class="sub"><?php echo sanitize($today_start); ?></div></div>
      <div class="rev-card"><h3>This Week</h3><div class="val"><?php echo format_naira($data['week']); ?></div><div class="sub">Since Monday</div></div>
      <div class="rev-card"><h3>This Month</h3><div class="val"><?php echo format_naira($data['month']); ?></div><div class="sub"><?php echo date('F Y'); ?></div></div>
      <div class="rev-card"><h3>This Year</h3><div class="val"><?php echo format_naira($data['year']); ?></div><div class="sub"><?php echo date('Y'); ?></div></div>
      <div class="rev-card"><h3>Total Revenue</h3><div class="val" style="color:var(--primary)"><?php echo format_naira($data['total']); ?></div><div class="sub">All-time</div></div>
    </div>

    <!-- STATUS CARDS -->
    <div class="rev-grid" style="margin-bottom:14px">
      <div class="rev-card"><h3>Pending Payments</h3><div class="val" style="color:var(--warning)"><?php echo $data['pending_cnt']; ?></div><div class="sub"><?php echo format_naira($data['pending_amt']); ?></div></div>
      <div class="rev-card"><h3>Successful Payments</h3><div class="val" style="color:var(--success)"><?php echo $data['success_cnt']; ?></div><div class="sub"><?php echo format_naira($data['success_amt']); ?></div></div>
      <div class="rev-card"><h3>Failed Payments</h3><div class="val" style="color:var(--danger)"><?php echo $data['failed_cnt']; ?></div><div class="sub">Excluded from revenue</div></div>
      <div class="rev-card"><h3>Cancelled</h3><div class="val"><?php echo $data['cancelled_cnt']; ?></div><div class="sub">Excluded from revenue</div></div>
      <div class="rev-card"><h3>Refunds</h3><div class="val"><?php echo $data['refund_cnt']; ?></div><div class="sub">No refunds recorded</div></div>
    </div>

    <!-- BREAKDOWN + CHARTS -->
    <div class="rev-grid-2" style="margin-bottom:14px">
      <div class="chart-box">
        <h3>Revenue Breakdown — <?php echo sanitize($label); ?></h3>
        <div class="chart-canvas"><canvas id="breakdownChart"></canvas></div>
        <div style="margin-top:10px;display:grid;grid-template-columns:1fr 1fr;gap:8px;font-size:13px">
          <div style="display:flex;justify-content:space-between;padding:6px 8px;background:#f8fafc;border-radius:6px"><span>Employer Subscriptions</span><strong><?php echo format_naira($data['sub_emp']); ?></strong></div>
          <div style="display:flex;justify-content:space-between;padding:6px 8px;background:#f8fafc;border-radius:6px"><span>Driver Verified+</span><strong><?php echo format_naira($data['verified_plus']); ?></strong></div>
          <div style="display:flex;justify-content:space-between;padding:6px 8px;background:#f8fafc;border-radius:6px"><span>Single Driver Unlocks</span><strong><?php echo format_naira($data['unlock_single']); ?></strong></div>
          <div style="display:flex;justify-content:space-between;padding:6px 8px;background:#f8fafc;border-radius:6px"><span>Other Payments</span><strong><?php echo format_naira($data['other']); ?></strong></div>
        </div>
      </div>
      <div class="chart-box">
        <h3>Monthly Revenue · <?php echo date('Y'); ?></h3>
        <div class="chart-canvas"><canvas id="monthlyChart"></canvas></div>
      </div>
    </div>

    <div class="rev-grid-2" style="margin-bottom:14px">
      <div class="chart-box">
        <h3>Daily Revenue · <?php echo sanitize($label); ?></h3>
        <div class="chart-canvas"><canvas id="dailyChart"></canvas></div>
      </div>
      <div class="chart-box">
        <h3>Top Selling Plans</h3>
        <div class="chart-canvas"><canvas id="plansChart"></canvas></div>
      </div>
    </div>

    <!-- NEW EMPLOYERS + DRIVERS -->
    <div class="rev-grid-2" style="margin-bottom:14px">
      <div class="chart-box">
        <h3>New Employers · Last 6 Months</h3>
        <div class="chart-canvas"><canvas id="newEmplChart"></canvas></div>
      </div>
      <div class="chart-box">
        <h3>New Drivers · Last 6 Months</h3>
        <div class="chart-canvas"><canvas id="newDrvChart"></canvas></div>
      </div>
    </div>

    <!-- RECENT TRANSACTIONS -->
    <div class="chart-box" style="margin-bottom:14px">
      <h3>Recent Transactions</h3>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Type</th><th>Employer</th><th>Driver</th><th>Plan</th><th>Amount</th><th>Status</th><th>Reference</th><th>Method</th><th>Date</th></tr></thead>
          <tbody>
            <?php if (empty($recent_tx)): ?>
              <tr><td colspan="9" style="padding:20px;text-align:center;color:var(--gray-500)">No transactions in this period</td></tr>
            <?php else: foreach ($recent_tx as $t): ?>
              <tr style="font-size:12px">
                <td><?php echo sanitize($t['kind']); ?></td>
                <td><?php echo sanitize($t['party_name'] ?? '—'); ?></td>
                <td><?php echo sanitize($t['driver_name'] ?? '—'); ?></td>
                <td><?php echo $t['kind']==='subscription' ? 'Subscription' : ($t['kind']==='unlock' ? 'Driver Unlock' : '—'); ?></td>
                <td style="font-weight:700"><?php echo format_naira($t['amount']); ?></td>
                <td>
                  <?php $s = $t['payment_status']; ?>
                  <span class="badge <?php echo $s==='paid'?'badge-low':($s==='pending'?'badge-medium':'badge-high'); ?>" style="text-transform:uppercase;font-size:10px"><?php echo sanitize($s); ?></span>
                </td>
                <td style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($t['payment_ref'] ?? '—'); ?></td>
                <td><?php echo sanitize($t['method']); ?></td>
                <td style="font-size:11px"><?php echo sanitize(substr($t['created_at'],0,16)); ?></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- TOP METRICS -->
    <div class="rev-grid-3">
      <div class="rev-card">
        <h3>Most Purchased Plan</h3>
        <div class="val"><?php echo $most_plan ? sanitize(ucwords(str_replace('_',' ',$most_plan['plan']))) : '—'; ?></div>
        <div class="sub"><?php echo $most_plan ? (int)$most_plan['cnt'] . ' purchases · ' . format_naira($most_plan['total']) : 'No data yet'; ?></div>
      </div>
      <div class="rev-card">
        <h3>Most Active Employer</h3>
        <div class="val"><?php echo $most_employer ? sanitize($most_employer['company_name']) : '—'; ?></div>
        <div class="sub"><?php echo $most_employer ? (int)$most_employer['cnt'] . ' unlocks' : 'No data yet'; ?></div>
      </div>
      <div class="rev-card">
        <h3>Most Viewed Driver</h3>
        <div class="val"><?php echo $most_viewed_driver ? sanitize($most_viewed_driver['full_name']) : '—'; ?></div>
        <div class="sub"><?php echo $most_viewed_driver ? number_format($most_viewed_driver['profile_views']) . ' views' : 'No data yet'; ?></div>
      </div>
      <div class="rev-card">
        <h3>Most Unlocked Driver</h3>
        <div class="val"><?php echo $most_unlocked_driver ? sanitize($most_unlocked_driver['full_name']) : '—'; ?></div>
        <div class="sub"><?php echo $most_unlocked_driver ? (int)$most_unlocked_driver['cnt'] . ' unlocks' : 'No data yet'; ?></div>
      </div>
      <div class="rev-card">
        <h3>Highest Revenue Day</h3>
        <div class="val"><?php echo format_naira($highest_day['amount']); ?></div>
        <div class="sub"><?php echo sanitize($highest_day['date']); ?></div>
      </div>
      <div class="rev-card">
        <h3>Monthly Recurring Revenue</h3>
        <div class="val" style="color:#0e9f6e"><?php echo format_naira($mrr ?? 0); ?></div>
        <div class="sub">Active unlimited subscribers × monthly price</div>
      </div>
      <div class="rev-card">
        <h3>Avg Revenue / Employer</h3>
        <div class="val"><?php echo format_naira($avg_emp ?? 0); ?></div>
        <div class="sub">Lifetime value per employer</div>
      </div>
      <div class="rev-card">
        <h3>Avg Revenue / Driver</h3>
        <div class="val"><?php echo format_naira($avg_drv ?? 0); ?></div>
        <div class="sub">Total revenue per registered driver</div>
      </div>
      <div class="rev-card">
        <h3>Selected Period</h3>
        <div class="val" style="color:var(--primary)"><?php echo format_naira($data['period']); ?></div>
        <div class="sub"><?php echo sanitize($label); ?></div>
      </div>
    </div>

  </main>
</div>
<div class="admin-sidebar-overlay" id="adminSidebarOverlay"></div>
<script>
document.getElementById('adminMobileToggle').addEventListener('click', function() {
    document.getElementById('adminSidebar').classList.toggle('open');
    document.getElementById('adminSidebarOverlay').classList.toggle('active');
});
document.getElementById('adminSidebarOverlay').addEventListener('click', function() {
    document.getElementById('adminSidebar').classList.remove('open');
    document.getElementById('adminSidebarOverlay').classList.remove('active');
});

// Charts
const baseOpts = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { labels: { font: { size: 11 } } } },
    scales: { y: { beginAtZero: true, ticks: { font: { size: 10 } } }, x: { ticks: { font: { size: 10 } } } }
};

new Chart(document.getElementById('breakdownChart'), {
    type: 'doughnut',
    data: {
        labels: ['Employer Subscriptions','Driver Verified+','Single Driver Unlocks','Other'],
        datasets: [{ data: [<?php echo $data['sub_emp']; ?>, <?php echo $data['verified_plus']; ?>, <?php echo $data['unlock_single']; ?>, <?php echo $data['other']; ?>], backgroundColor: ['#0e9f6e','#6366f1','#f59e0b','#94a3b8'], borderWidth: 0 }]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { font: { size: 11 } } } } }
});

new Chart(document.getElementById('monthlyChart'), {
    type: 'bar',
    data: { labels: <?php echo $monthly_labels_json; ?>, datasets: [{ label: 'Revenue (₦)', data: <?php echo $monthly_values_json; ?>, backgroundColor: '#0e9f6e', borderRadius: 4 }] },
    options: baseOpts
});

new Chart(document.getElementById('dailyChart'), {
    type: 'line',
    data: { labels: <?php echo $daily_labels_json ?: '[]'; ?>, datasets: [{ label: 'Daily Revenue (₦)', data: <?php echo $daily_values_json ?: '[]'; ?>, borderColor: '#6366f1', backgroundColor: 'rgba(99,102,241,.12)', fill: true, tension: .3, pointRadius: 3 }] },
    options: baseOpts
});

<?php
$plan_labels = []; $plan_values = [];
foreach ($top_plans as $p) { $plan_labels[] = ucwords(str_replace('_',' ',$p['plan'])); $plan_values[] = (float)$p['cnt']; }
?>
new Chart(document.getElementById('plansChart'), {
    type: 'bar',
    data: { labels: <?php echo json_encode($plan_labels ?: ['No data']); ?>, datasets: [{ label: 'Purchases', data: <?php echo json_encode($plan_values ?: [0]); ?>, backgroundColor: '#f59e0b', borderRadius: 4 }] },
    options: { ...baseOpts, indexAxis: 'y' }
});

<?php
// New employers & drivers per month (last 6)
$ne_labels = []; $ne_values = []; $nd_values = [];
for ($i = 5; $i >= 0; $i--) {
    $d = (clone $now)->modify("-$i month")->format('Y-m');
    $ne_labels[] = date('M', strtotime($d . '-01'));
    $rs = @mysqli_query($conn, "SELECT COUNT(*) as c FROM employers WHERE DATE_FORMAT(created_at,'%Y-%m')='$d'");
    $ne_values[] = $rs ? (int)mysqli_fetch_assoc($rs)['c'] : 0;
    $rs = @mysqli_query($conn, "SELECT COUNT(*) as c FROM drivers WHERE DATE_FORMAT(created_at,'%Y-%m')='$d'");
    $nd_values[] = $rs ? (int)mysqli_fetch_assoc($rs)['c'] : 0;
}
?>
new Chart(document.getElementById('newEmplChart'), {
    type: 'line',
    data: { labels: <?php echo json_encode($ne_labels); ?>, datasets: [{ label: 'New Employers', data: <?php echo json_encode($ne_values); ?>, borderColor: '#0e9f6e', backgroundColor: 'rgba(14,159,110,.12)', fill: true, tension: .3 }] },
    options: baseOpts
});
new Chart(document.getElementById('newDrvChart'), {
    type: 'line',
    data: { labels: <?php echo json_encode($ne_labels); ?>, datasets: [{ label: 'New Drivers', data: <?php echo json_encode($nd_values); ?>, borderColor: '#6366f1', backgroundColor: 'rgba(99,102,241,.12)', fill: true, tension: .3 }] },
    options: baseOpts
});
</script>
</body>
</html>
