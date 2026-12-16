<?php
$page_title = 'Employer Dashboard';
require_once 'includes/header.php';

if (!employer_logged_in()) {
    header('Location: login.php');
    exit;
}

$eid = $_SESSION['employer_id'];
$employer = null;
$saved = [];
$unlocks = [];
$payments = [];

if ($conn) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM employers WHERE id=? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $eid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) $employer = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
    }
    
    // Saved drivers
    $stmt = mysqli_prepare($conn, "SELECT d.*, sd.created_at as saved_at FROM saved_drivers sd JOIN drivers d ON d.id=sd.driver_id WHERE sd.employer_id=? ORDER BY sd.created_at DESC LIMIT 20");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $eid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $saved[] = $r;
        mysqli_stmt_close($stmt);
    }
    
    // Recent unlocks — include phone/email/whatsapp for unlocked status
    $stmt = mysqli_prepare($conn, "SELECT cu.*, d.full_name, d.driver_type, d.phone, d.email, d.whatsapp, d.status as driver_status FROM contact_unlocks cu LEFT JOIN drivers d ON d.id=cu.driver_id WHERE cu.employer_id=? ORDER BY cu.created_at DESC LIMIT 10");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $eid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $unlocks[] = $r;
        mysqli_stmt_close($stmt);
    }
    
    // Payments
    $stmt = mysqli_prepare($conn, "SELECT * FROM employer_payments WHERE employer_id=? ORDER BY created_at DESC LIMIT 10");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $eid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $payments[] = $r;
        mysqli_stmt_close($stmt);
    }
}

$plan = $employer['plan'] ?? 'free';
$plan_info = EMPLOYER_PLANS[$plan] ?? EMPLOYER_PLANS['free'];
$unlocks_info = employer_available_unlocks($conn, $eid);

// Get dashboard stats in a single query
$employer_stats = get_employer_dashboard_stats($conn, $eid);
$saved_count = $employer_stats['saved_count'];
$unlocks_this_month = $employer_stats['unlocks_this_month'];

$completion = employer_profile_completion($employer ?? []);
$verified = !empty($employer['verified_employer']);
require_once __DIR__ . '/includes/dash-nav.php';
$sub_info = employer_subscription_info($conn, $eid);
$company = $employer['company_name'] ?? ($_SESSION['employer_company'] ?? 'Your company');
$contact_first = get_first_name($employer['contact_person'] ?? ($_SESSION['employer_name'] ?? ''));
$unlocked_count = count($unlocks);
$jobs_ready = file_exists(__DIR__ . '/jobs.php') && function_exists('employer_jobs');
$my_jobs = $jobs_ready ? employer_jobs($conn, (int)$eid, 5) : [];
$pending_id = (int)($_SESSION['unlock_intent_driver_id'] ?? 0);
$pending_driver = null;
if ($pending_id && $conn) {
    $r = @mysqli_query($conn, "SELECT id, full_name, driver_type, state, overall_score, passport_photo FROM drivers WHERE id=$pending_id AND status='approved' LIMIT 1");
    if ($r) $pending_driver = mysqli_fetch_assoc($r);
}
$logo = (string)($employer['company_logo'] ?? '');

dash_open('employer', 'home', $company, $logo, $verified ? 'Verified employer' : 'Employer');
?>

<!-- Hero -->
<div class="dash-hero">
  <?php echo dash_avatar($company, $logo, 'lg'); ?>
  <div class="grow">
    <h1>Welcome back<?php echo $contact_first ? ', ' . sanitize($contact_first) : ''; ?> 👋</h1>
    <p><?php echo sanitize($company); ?> · <?php echo sanitize(employer_plan_label($plan)); ?> plan</p>
    <?php if ($verified): ?><span class="pill live"><span class="dot"></span>Verified employer</span><?php endif; ?>
    <?php if ($sub_info['active'] && $sub_info['type'] === 'UNLIMITED_MONTHLY'): ?><span class="pill live"><span class="dot"></span>Unlimited · <?php echo (int)$sub_info['days_remaining']; ?> days left</span><?php endif; ?>
  </div>
  <div class="actions" style="width:100%">
    <a href="find-drivers.php" class="btn btn-yellow btn-sm"><i class="fa-solid fa-magnifying-glass"></i> Find drivers</a>
    <?php if ($jobs_ready): ?><a href="employer-post-job.php" class="btn btn-white btn-sm"><i class="fa-solid fa-plus"></i> Post a job (free)</a><?php endif; ?>
    <a href="employer-profile.php" class="btn btn-white btn-sm"><i class="fa-solid fa-building"></i> Company profile</a>
  </div>
</div>

<?php if ($sub_info['type'] === 'UNLIMITED_MONTHLY' && !$sub_info['active']): ?>
  <div class="alert alert-warning"><i class="fa-solid fa-circle-exclamation"></i> <strong>Your Unlimited Monthly plan has expired.</strong> <a href="employer-payment.php" class="btn btn-primary btn-sm" style="margin-left:8px">Renew</a></div>
<?php endif; ?>

<?php if ($pending_driver): ?>
<div class="dcard dash-get-listed" style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
  <?php echo dash_avatar($pending_driver['full_name'], (string)$pending_driver['passport_photo'], 'lg'); ?>
  <div style="flex:1;min-width:200px">
    <div style="font-size:12px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--primary)">You were about to contact</div>
    <b><?php echo sanitize(get_first_name($pending_driver['full_name'])); ?></b> · <?php echo sanitize($pending_driver['driver_type']); ?> · <?php echo sanitize($pending_driver['state']); ?> · Trust <?php echo (int)$pending_driver['overall_score']; ?>
  </div>
  <a href="employer-unlock.php?driver_id=<?php echo $pending_id; ?>" class="btn btn-primary"><i class="fa-solid fa-lock-open"></i> See their phone number</a>
</div>
<?php endif; ?>

<!-- Key numbers -->
<div class="dash-tiles">
  <a class="dtile" href="employer-payment.php"><i class="fa-solid fa-lock-open"></i><b><?php echo $unlocks_info['unlimited'] ? '∞' : (int)$unlocks_info['count']; ?></b><span>Unlocks available</span></a>
  <a class="dtile" href="compare.php"><i class="fa-solid fa-bookmark" style="background:#fef3c7;color:#92400e"></i><b><?php echo (int)$saved_count; ?></b><span>Saved drivers</span></a>
  <a class="dtile" href="employer-history.php"><i class="fa-solid fa-user-check" style="background:var(--success-light);color:var(--success)"></i><b><?php echo $unlocked_count; ?></b><span>Drivers contacted</span></a>
  <a class="dtile" href="employer-profile.php"><i class="fa-solid fa-building" style="background:#e0f2fe;color:#0369a1"></i><b><?php echo (int)$completion; ?>%</b><span>Profile complete</span></a>
</div>

<?php if ($jobs_ready): ?>
<!-- Jobs & applicants -->
<div class="dcard" <?php echo $my_jobs ? 'data-push-prompt="employer"' : ''; ?>>
  <div class="dcard-head"><h2><i class="fa-solid fa-briefcase" style="color:var(--primary)"></i> Your jobs & applicants</h2><a href="employer-post-job.php">+ Post a job</a></div>
  <?php if (!$my_jobs): ?>
    <div class="dempty"><i class="fa-solid fa-bullhorn"></i>Post a job for free and drivers who match get an alert on their phone. <br><a href="employer-post-job.php" class="btn btn-primary btn-sm" style="margin-top:10px">Post your first job</a></div>
  <?php else: ?>
    <div class="dlist">
      <?php foreach ($my_jobs as $j): ?>
        <a class="dlist-item" href="employer-post-job.php?id=<?php echo (int)$j['id']; ?>#applicants">
          <div class="dash-avatar" style="width:38px;height:38px"><i class="fa-solid fa-briefcase"></i></div>
          <div class="t"><b><?php echo sanitize($j['title']); ?></b><small><?php echo sanitize(job_subtitle($j)); ?> · <?php echo sanitize(ucfirst($j['status'])); ?></small></div>
          <span class="badge <?php echo (int)$j['new_applicants'] ? 'badge-low' : 'badge-soft'; ?>"><?php echo (int)$j['applications_count']; ?> applicant<?php echo (int)$j['applications_count'] === 1 ? '' : 's'; ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php sh_promo(1); ?>
<div class="dash-cols">
  <!-- Saved drivers -->
  <div class="dcard">
    <div class="dcard-head"><h2>Saved drivers</h2><?php if (count($saved) >= 2): ?><a href="compare.php">Compare</a><?php endif; ?></div>
    <?php if (empty($saved)): ?>
      <div class="dempty"><i class="fa-regular fa-bookmark"></i>Tap <b>Save</b> on drivers you like to build a shortlist.<br><a href="find-drivers.php" class="btn btn-dark btn-sm" style="margin-top:10px">Browse drivers</a></div>
    <?php else: ?>
      <div class="dlist">
        <?php foreach (array_slice($saved, 0, 5) as $d): ?>
          <a class="dlist-item" href="driver-profile.php?id=<?php echo (int)$d['id']; ?>">
            <?php echo dash_avatar($d['full_name'], (string)$d['passport_photo']); ?>
            <div class="t"><b><?php echo sanitize(get_first_name($d['full_name'])); ?></b><small><?php echo sanitize($d['driver_type']); ?> · <?php echo sanitize($d['state']); ?></small></div>
            <span class="badge badge-soft">Trust <?php echo (int)$d['overall_score']; ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Contacted drivers -->
  <div class="dcard">
    <div class="dcard-head"><h2>Drivers you contacted</h2><a href="employer-history.php">See all</a></div>
    <?php if (empty($unlocks)): ?>
      <div class="dempty"><i class="fa-solid fa-lock"></i>Unlock a driver to see their phone and WhatsApp here.</div>
    <?php else: ?>
      <div class="dlist">
        <?php foreach (array_slice($unlocks, 0, 5) as $u): $open = $u['payment_status'] === 'unlocked' || $u['payment_status'] === 'paid'; $wa = !empty($u['whatsapp']) ? $u['whatsapp'] : ($u['phone'] ?? ''); ?>
          <div class="dlist-item" style="flex-wrap:wrap">
            <?php echo dash_avatar($u['full_name'] ?? 'D'); ?>
            <div class="t"><b><?php echo sanitize($u['full_name'] ?? 'Driver'); ?></b><small><?php echo sanitize($u['driver_type'] ?? ''); ?> · <?php echo sanitize(date('j M', strtotime($u['created_at']))); ?></small></div>
            <?php if ($open && !empty($u['phone'])): ?>
              <a href="tel:<?php echo sanitize($u['phone']); ?>" class="btn btn-white btn-sm" title="Call"><i class="fa-solid fa-phone"></i></a>
              <?php if ($wa): ?><a href="<?php echo whatsapp_chat($wa, 'Hello, I found you on SpringHire and would like to discuss a driving opportunity.'); ?>" target="_blank" rel="noopener" class="btn btn-sm" style="background:#25D366;color:#fff;border-color:#25D366" title="WhatsApp"><i class="fa-brands fa-whatsapp"></i></a><?php endif; ?>
            <?php else: ?>
              <span class="badge badge-medium"><?php echo sanitize($u['payment_status']); ?></span>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($payments)): ?>
<details class="dcard">
  <summary style="cursor:pointer;font-weight:700;font-size:15px">Payment history <span style="font-weight:400;color:var(--gray-500);font-size:13px">(<?php echo count($payments); ?>)</span></summary>
  <div class="table-wrap" style="margin-top:12px">
    <table>
      <thead><tr><th>Date</th><th>Plan</th><th>Amount</th><th>Status</th><th>Reference</th></tr></thead>
      <tbody>
        <?php foreach ($payments as $p): ?>
        <tr>
          <td style="font-size:12px"><?php echo substr($p['created_at'], 0, 10); ?></td>
          <td style="font-size:12px"><?php echo sanitize(employer_plan_label($p['plan'])); ?></td>
          <td style="font-weight:600"><?php echo format_naira($p['amount']); ?></td>
          <td><span class="badge <?php echo $p['payment_status']==='paid'?'badge-low':($p['payment_status']==='pending'?'badge-medium':'badge-high'); ?>" style="font-size:10px"><?php echo sanitize($p['payment_status']); ?></span></td>
          <td style="font-size:11px;color:var(--gray-500);font-family:monospace"><?php echo sanitize($p['payment_ref'] ?? '—'); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</details>
<?php endif; ?>

<?php dash_close(); require_once 'includes/footer.php'; ?>
