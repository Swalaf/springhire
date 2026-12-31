<?php
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';

$message = '';
if ($conn) {
    if (isset($_GET['suspend'])) {
        $id = (int)$_GET['suspend'];
        $stmt = mysqli_prepare($conn, "UPDATE employers SET status='suspended' WHERE id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        $message = "Employer #$id suspended.";
    }
    if (isset($_GET['activate'])) {
        $id = (int)$_GET['activate'];
        $stmt = mysqli_prepare($conn, "UPDATE employers SET status='active' WHERE id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        $message = "Employer #$id activated.";
    }
    if (isset($_GET['make_unlimited'])) {
        $id = (int)$_GET['make_unlimited'];
        $stmt = mysqli_prepare($conn, "UPDATE employers SET plan='unlimited', verified_employer=1, subscription_status='ACTIVE', subscription_type='UNLIMITED_MONTHLY', expiry_date=DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        $message = "Employer #$id set to Unlimited + Verified Employer Badge.";
    }
    if (isset($_GET['delete'])) {
        $id = (int)$_GET['delete'];
        $stmt = mysqli_prepare($conn, "DELETE FROM employers WHERE id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        $stmt = mysqli_prepare($conn, "DELETE FROM saved_drivers WHERE employer_id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        $message = "Employer #$id deleted.";
    }
}

$search = trim($_GET['search'] ?? '');
$employers = [];
if ($conn) {
    $where = "1=1";
    $params = [];
    $types = '';
    if ($search !== '') {
        $where .= " AND (company_name LIKE ? OR contact_person LIKE ? OR email LIKE ? OR phone LIKE ?)";
        $search_param = '%' . $search . '%';
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
        $types .= 'ssss';
    }
    $stmt = mysqli_prepare($conn, "SELECT e.*, (SELECT COUNT(*) FROM contact_unlocks u WHERE u.employer_email=e.email OR u.employer_id=e.id) as unlock_count, (SELECT COUNT(*) FROM saved_drivers sd WHERE sd.employer_id=e.id) as saved_count FROM employers e WHERE $where ORDER BY e.created_at DESC LIMIT 100");
    if ($stmt) {
        if (!empty($params)) {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) $employers[] = $r;
        mysqli_stmt_close($stmt);
    }
}

$view = null;
$view_unlocks = [];
if (isset($_GET['view']) && $conn) {
    $id = (int)$_GET['view'];
    $stmt = mysqli_prepare($conn, "SELECT * FROM employers WHERE id=? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) $view = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
    }
    if ($view) {
        $stmt = mysqli_prepare($conn, "SELECT u.*, d.full_name FROM contact_unlocks u LEFT JOIN drivers d ON d.id=u.driver_id WHERE u.employer_id=? OR u.employer_email=? ORDER BY u.created_at DESC");
        if ($stmt) {
            $email = $view['email'];
            mysqli_stmt_bind_param($stmt, "is", $id, $email);
            mysqli_stmt_execute($stmt);
            $ures = mysqli_stmt_get_result($stmt);
            if ($ures) while ($u = mysqli_fetch_assoc($ures)) $view_unlocks[] = $u;
            mysqli_stmt_close($stmt);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Employers - SpringHire Admin</title>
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
      <a href="employers.php" class="active"><i class="fa-solid fa-building"></i> Employers</a>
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
    <?php if ($view): ?>
    <div class="admin-top">
      <div>
        <a href="employers.php" style="font-size:12px;color:var(--gray-500)"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <h2 style="font-size:22px;font-weight:800;margin-top:4px"><?php echo sanitize($view['company_name']); ?></h2>
        <p style="font-size:12px;color:var(--gray-500)"><?php echo sanitize($view['contact_person']); ?> • <?php echo sanitize($view['email']); ?></p>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap">
        <?php if (($view['status'] ?? 'active') === 'suspended'): ?>
        <a href="employers.php?activate=<?php echo $view['id']; ?>&view=<?php echo $view['id']; ?>" class="btn btn-dark btn-sm">Activate</a>
        <?php else: ?>
        <a href="employers.php?suspend=<?php echo $view['id']; ?>&view=<?php echo $view['id']; ?>" class="btn btn-sm" style="background:#FEF3C7;color:#92400E;border:1px solid #FDE68A">Suspend</a>
        <?php endif; ?>
        <form method="POST" action="impersonate.php" style="display:inline">
          <input type="hidden" name="user_type" value="employer">
          <input type="hidden" name="user_id" value="<?php echo (int)$view['id']; ?>">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrf_token()); ?>">
          <button type="submit" class="btn btn-sm" style="background:#0F3BFF;color:white;border:1px solid #0F3BFF"><i class="fa-solid fa-user-secret"></i> Login As Employer</button>
        </form>
        <a href="employers.php?delete=<?php echo $view['id']; ?>" onclick="return confirm('Delete employer?')" class="btn btn-sm" style="background:#FEE2E2;color:#991B1B;border:1px solid #FECACA">Delete</a>
      </div>
    </div>
    <?php if ($message): ?><div class="alert alert-success"><?php echo sanitize($message); ?></div><?php endif; ?>
    <div class="form-card" style="padding:18px;margin-bottom:14px">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;font-size:13px">
        <div><span class="label-sm">Phone</span><?php echo sanitize($view['phone']); ?></div>
        <div><span class="label-sm">Status</span><span class="badge <?php echo ($view['status']??'active')==='active'?'badge-low':'badge-high'; ?>"><?php echo sanitize($view['status'] ?? 'active'); ?></span></div>
        <div><span class="label-sm">Plan</span><?php echo sanitize(employer_plan_label($view['plan'] ?? 'free')); ?> <?php if (!empty($view['verified_employer'])): ?><span class="badge badge-low">Verified Employer</span><?php endif; ?></div>
        <div><span class="label-sm">Location</span><?php echo sanitize($view['lga']); ?>, <?php echo sanitize($view['state']); ?></div>
        <div><span class="label-sm">Company Type</span><?php echo sanitize($view['company_type'] ?? '—'); ?></div>
        <div><span class="label-sm">CAC / Website</span><?php echo sanitize($view['cac_number'] ?? '—'); ?> / <?php echo sanitize($view['company_website'] ?? '—'); ?></div>
        <div><span class="label-sm">Joined</span><?php echo sanitize($view['created_at']); ?></div>
        <div><span class="label-sm">Profile Completion</span><?php echo employer_profile_completion($view); ?>%</div>
      </div>
      <?php if (!empty($view['company_description'])): ?><div style="margin-top:12px;font-size:13px"><span class="label-sm">Company Description</span><div><?php echo sanitize($view['company_description']); ?></div></div><?php endif; ?>
      <?php if (!empty($view['company_logo']) && file_exists(__DIR__.'/../uploads/'.$view['company_logo'])): ?><div style="margin-top:12px"><span class="label-sm">Company Logo</span><br><img src="../uploads/<?php echo sanitize($view['company_logo']); ?>" style="width:100px;height:100px;object-fit:cover;border-radius:12px;border:1px solid var(--gray-100)"></div><?php endif; ?>
    </div>

    <h3 style="font-size:14px;font-weight:700;margin-bottom:10px">Saved Drivers (Company Profile) — Editable via Company Profile</h3>
    <?php
      $saved_view = [];
      $res = @mysqli_query($conn, "SELECT d.id, d.full_name, d.driver_type, d.state, d.lga, d.overall_score FROM saved_drivers sd JOIN drivers d ON d.id=sd.driver_id WHERE sd.employer_id=".(int)$view['id']." ORDER BY sd.created_at DESC LIMIT 20");
      if ($res) while ($r = mysqli_fetch_assoc($res)) $saved_view[] = $r;
    ?>
    <div class="form-card" style="padding:14px;margin-bottom:16px">
      <?php if (empty($saved_view)): ?><div style="font-size:12px;color:var(--gray-500)">No saved drivers</div>
      <?php else: ?>
      <div class="table-wrap"><table><thead><tr><th>Driver</th><th>Type</th><th>State</th><th>Score</th></tr></thead><tbody>
      <?php foreach ($saved_view as $sv): ?><tr><td style="font-size:12px;font-weight:600"><?php echo sanitize($sv['full_name']); ?></td><td style="font-size:12px"><?php echo sanitize($sv['driver_type']); ?></td><td style="font-size:12px"><?php echo sanitize($sv['state']); ?></td><td style="font-weight:700"><?php echo (int)$sv['overall_score']; ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    </div>

    <?php
      $pay_hist = [];
      $res = @mysqli_query($conn, "SELECT * FROM employer_payments WHERE employer_id=".(int)$view['id']." ORDER BY created_at DESC LIMIT 20");
      if ($res) while ($r = mysqli_fetch_assoc($res)) $pay_hist[] = $r;
    ?>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:14px">
      <div>
        <h3 style="font-size:14px;font-weight:700;margin-bottom:10px">Employer Payments</h3>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Date</th><th>Plan</th><th>Amount</th><th>Status</th></tr></thead>
            <tbody>
            <?php if (empty($pay_hist)): ?><tr><td colspan="4" style="padding:12px;text-align:center;color:var(--gray-500);font-size:12px">No payments</td></tr>
            <?php else: foreach ($pay_hist as $ph): ?><tr><td style="font-size:11px"><?php echo substr($ph['created_at'],0,10); ?></td><td style="font-size:12px"><?php echo sanitize(employer_plan_label($ph['plan'])); ?></td><td style="font-size:12px;font-weight:600"><?php echo format_naira($ph['amount']); ?></td><td><span class="badge <?php echo in_array($ph['payment_status'],['paid','unlocked'])?'badge-low':'badge-medium'; ?>" style="font-size:10px"><?php echo $ph['payment_status']; ?></span></td></tr><?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div>
        <h3 style="font-size:14px;font-weight:700;margin-bottom:10px">Unlock Requests / Payment Status</h3>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Date</th><th>Driver</th><th>Amount</th><th>Type</th><th>Status</th><th>Ref</th></tr></thead>
        <tbody>
          <?php if (empty($view_unlocks)): ?><tr><td colspan="6" style="padding:16px;text-align:center;color:var(--gray-500)">No unlocks</td></tr>
          <?php else: foreach ($view_unlocks as $u): ?>
          <tr>
            <td style="font-size:11px"><?php echo substr($u['created_at'],0,16); ?></td>
            <td style="font-size:12px"><?php echo sanitize($u['full_name'] ?? '—'); ?></td>
            <td style="font-weight:700"><?php echo format_naira($u['amount']); ?></td>
            <td style="font-size:11px"><?php echo sanitize($u['payment_type'] ?? 'unlock'); ?></td>
            <td><span class="badge <?php echo in_array($u['payment_status'],['paid','unlocked'])?'badge-low':($u['payment_status']=='failed'?'badge-high':'badge-medium'); ?>" style="text-transform:uppercase;font-size:10px"><?php echo $u['payment_status']; ?></span></td>
            <td style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($u['payment_ref'] ?? '—'); ?></td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="admin-top">
      <div><h2 style="font-size:22px;font-weight:800">Employers</h2><p style="font-size:12px;color:var(--gray-500)">Manage employers — approve, suspend, delete, view payments, unlocks, saved, dashboard</p></div>
    </div>
    <?php if ($message): ?><div class="alert alert-success"><?php echo sanitize($message); ?></div><?php endif; ?>
    <form method="GET" style="display:flex;gap:8px;margin-bottom:14px;background:white;padding:12px;border:1px solid var(--gray-100);border-radius:12px;flex-wrap:wrap">
      <input type="text" name="search" value="<?php echo sanitize($search); ?>" placeholder="Search company, contact, email..." class="input" style="max-width:280px;padding:8px 12px">
      <button type="submit" class="btn btn-dark btn-sm">Search</button>
      <a href="employers.php" class="btn btn-white btn-sm">Reset</a>
    </form>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Company</th><th>Contact</th><th>Plan</th><th>Location</th><th>Status</th><th>Unlocks</th><th>Saved</th><th>Actions</th></tr></thead>
        <tbody>
          <?php if (!$conn): ?><tr><td colspan="8" style="padding:20px;text-align:center;color:var(--gray-500)">DB not connected</td></tr>
          <?php elseif (empty($employers)): ?><tr><td colspan="8" style="padding:20px;text-align:center;color:var(--gray-500)">No employers</td></tr>
          <?php else: foreach ($employers as $e): ?>
          <tr>
            <td style="font-weight:700;font-size:13px"><?php echo sanitize($e['company_name']); ?> <?php if (!empty($e['verified_employer'])): ?><span class="badge badge-low" style="font-size:9px">Verified</span><?php endif; ?></td>
            <td style="font-size:12px"><div><?php echo sanitize($e['contact_person']); ?></div><div style="color:var(--gray-500)"><?php echo sanitize($e['email']); ?></div></td>
            <td style="font-size:11px"><?php echo sanitize(employer_plan_label($e['plan'] ?? 'free')); ?></td>
            <td style="font-size:12px"><?php echo sanitize($e['lga']); ?>, <?php echo sanitize($e['state']); ?></td>
            <td><span class="badge <?php echo ($e['status']??'active')==='active'?'badge-low':'badge-high'; ?>" style="text-transform:uppercase;font-size:10px"><?php echo $e['status'] ?? 'active'; ?></span></td>
            <td style="font-weight:600"><?php echo (int)($e['unlock_count'] ?? 0); ?></td>
            <td style="font-weight:600"><?php echo (int)($e['saved_count'] ?? 0); ?></td>
            <td>
              <a href="employers.php?view=<?php echo $e['id']; ?>" class="btn btn-white btn-sm" style="padding:5px 8px;font-size:11px" title="View dashboard / profile / payments / unlocks / saved"><i class="fa-solid fa-eye"></i></a>
              <?php if (($e['status']??'active')!=='suspended'): ?>
              <a href="employers.php?suspend=<?php echo $e['id']; ?>" class="btn btn-sm" style="padding:5px 8px;font-size:11px;background:#FEF3C7;color:#92400E;border:1px solid #FDE68A">Suspend</a>
              <?php else: ?>
              <a href="employers.php?activate=<?php echo $e['id']; ?>" class="btn btn-dark btn-sm" style="padding:5px 8px;font-size:11px">Activate</a>
              <?php endif; ?>
              <?php if (($e['plan'] ?? 'free') !== 'unlimited'): ?>
              <a href="employers.php?make_unlimited=<?php echo $e['id']; ?>" class="btn btn-dark btn-sm" style="padding:5px 8px;font-size:11px" title="Make Unlimited + Verified">Unlimited</a>
              <?php endif; ?>
              <a href="employers.php?delete=<?php echo $e['id']; ?>" onclick="return confirm('Delete?')" class="btn btn-sm" style="padding:5px 8px;font-size:11px;background:#FEE2E2;color:#991B1B;border:1px solid #FECACA"><i class="fa-solid fa-trash"></i></a>
            </td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </main>
</div>
</body>
</html>
