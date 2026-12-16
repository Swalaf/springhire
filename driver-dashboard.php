<?php
$page_title = 'Driver Dashboard';
require_once 'includes/header.php';

if (!driver_logged_in()) {
    header('Location: driver-login.php');
    exit;
}

$did = (int)$_SESSION['driver_id'];
$driver = null;
$unlocks = [];
$reviews = [];
$saved_count = 0;
$dashboard_stats = [];

if ($conn) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM drivers WHERE id=? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $did);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) $driver = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
    }

    // Get all dashboard stats in a single query
    $dashboard_stats = get_driver_dashboard_stats($conn, $did);
    
    $unlocks = driver_recent_unlocks($conn, $did, 10);
    $reviews = driver_recent_reviews($conn, $did, 10);
    $saved_count = $dashboard_stats['saved_count'];
}

$profile_views = $dashboard_stats['profile_views'] ?? 0;
$search_appearances = $dashboard_stats['search_appearances'] ?? 0;
$saved_by_employers = $dashboard_stats['saved_by_employers'] ?? 0;
$contact_unlocks = $dashboard_stats['contact_unlocks'] ?? 0;
$unlock_count = $dashboard_stats['unlock_count'] ?? 0;
$completion = $driver ? profile_completion($driver) : 0;
$ds = driver_session();

// Sub-views
$verification = $driver ? driver_verification_status($driver) : ['pct'=>0,'status'=>'unverified','uploaded'=>0,'total'=>0,'missing'=>[],'docs'=>[]];
$subscription = $driver ? driver_subscription_info($driver) : ['plan'=>'free','status'=>'INACTIVE','expiry_date'=>null,'verified_plus'=>false,'featured'=>false];
$notifications = $driver ? driver_notifications($conn, $driver) : [];
$payment_history = $conn ? driver_payment_history($conn, $did, 5) : [];

// Profile status label
$profile_status = $driver['status'] ?? 'pending';
$profile_status_label = ucfirst($profile_status);

// Verification status label
$ver_labels = ['unverified'=>'Unverified','incomplete'=>'Incomplete','partial'=>'Partially Verified','verified'=>'Fully Verified'];
$ver_label = $ver_labels[$verification['status']] ?? 'Unverified';

// Subscription status label
$sub_label = $subscription['verified_plus'] ? 'Verified+' : 'FREE';
$sub_color = $subscription['verified_plus'] ? 'success' : 'soft';

require_once __DIR__ . '/includes/dash-nav.php';
require_once __DIR__ . '/includes/onboarding.php';

// Where the driver stands: still signing up, waiting to be listed, or live.
$ob_step = (int)($driver['onboarding_step'] ?? 0);
$gaps = $driver ? driver_listing_gaps($driver) : [];
$is_live = $profile_status === 'approved';
$first = get_first_name($driver['full_name'] ?? $ds['name']);
$photo = (string)($driver['passport_photo'] ?? '');
$score = (int)($driver['overall_score'] ?? 0);
$db_alerts = $conn ? get_notifications($conn, $did, 'driver', 5) : [];
$jobs_ready = file_exists(__DIR__ . '/jobs.php') && function_exists('jobs_for_driver');
$job_matches = $jobs_ready && $driver ? jobs_for_driver($conn, $driver, 4) : [];

if ($is_live)                         { $pill = ['live', 'Live: employers can find you']; }
elseif ($profile_status === 'suspended') { $pill = ['off', 'Suspended']; }
elseif ($profile_status === 'rejected')  { $pill = ['off', 'Not approved']; }
else                                  { $pill = ['wait', 'Not listed yet']; }

dash_open('driver', 'home', $driver['full_name'] ?? $ds['name'], $photo, $driver['driver_type'] ?: 'Driver');
?>

<?php if (!empty($_SESSION['onboarding_done'])): unset($_SESSION['onboarding_done']); ?>
  <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <strong>Registration complete!</strong>
    <?php echo $is_live ? 'You are now listed, so employers can find you.' : 'Finish the items below and you will be listed automatically.'; ?>
    <?php require_once __DIR__ . '/includes/check-email-notice.php'; echo sh_check_email_notice('SpringHire — Registration Received', $driver['email'] ?? '', 'compact'); ?>
  </div>
<?php endif; ?>

<!-- Hero -->
<div class="dash-hero">
  <?php echo dash_avatar($driver['full_name'] ?? '', $photo, 'lg'); ?>
  <div class="grow">
    <h1>Hi <?php echo sanitize($first); ?> 👋</h1>
    <p><?php echo sanitize(trim(($driver['driver_type'] ?: 'Driver') . ($driver['state'] ? ' · ' . $driver['state'] : ''))); ?></p>
    <span class="pill <?php echo $pill[0]; ?>"><span class="dot"></span><?php echo sanitize($pill[1]); ?></span>
  </div>
  <?php if ($score > 0): ?>
    <div class="dash-ring" style="--v:<?php echo $score; ?>" title="SpringTrust score"><span><?php echo $score; ?><small>Trust</small></span></div>
  <?php endif; ?>
  <div class="actions" style="width:100%">
    <a href="driver-profile.php?id=<?php echo $did; ?>" class="btn btn-white btn-sm"><i class="fa-solid fa-eye"></i> View my profile</a>
    <a href="driver-edit-profile.php" class="btn btn-white btn-sm"><i class="fa-solid fa-pen"></i> Edit profile</a>
    <?php if ($jobs_ready): ?><a href="jobs.php" class="btn btn-yellow btn-sm"><i class="fa-solid fa-briefcase"></i> Find jobs</a><?php endif; ?>
  </div>
</div>

<?php if (!$is_live && $profile_status === 'pending'): ?>
<!-- Get listed checklist -->
<div class="dcard dash-get-listed">
  <div class="dcard-head">
    <h2><i class="fa-solid fa-rocket" style="color:var(--primary)"></i> Finish your profile to get hired</h2>
    <span class="badge badge-soft"><?php echo (int)$completion; ?>% done</span>
  </div>
  <div class="dbar"><div style="width:<?php echo max(5, (int)$completion); ?>%"></div></div>
  <p style="font-size:13px;color:var(--gray-600);margin:10px 0 0">Employers only see complete profiles. As soon as everything below is done, you're listed automatically, with no waiting for approval.</p>
  <div class="checklist">
    <?php foreach (ONBOARDING_STEPS as $n => $label):
      $done = $ob_step === 0 || $n < $ob_step; $now = !$done && $n === $ob_step; ?>
      <a class="check-item <?php echo $done ? 'done' : ($now ? 'now' : ''); ?>" href="<?php echo $done || $now ? 'register.php?step=' . $n : '#'; ?>">
        <span class="box"><?php echo $done ? '<i class="fa-solid fa-check"></i>' : $n; ?></span>
        <?php echo sanitize($label); ?><?php if ($now): ?><i class="fa-solid fa-arrow-right" style="margin-left:auto"></i><?php endif; ?>
      </a>
    <?php endforeach; ?>
    <?php if ($ob_step === 0): foreach ($gaps as $g): ?>
      <a class="check-item now" href="driver-verification.php"><span class="box">!</span><?php echo sanitize($g); ?><i class="fa-solid fa-arrow-right" style="margin-left:auto"></i></a>
    <?php endforeach; endif; ?>
  </div>
  <?php if ($ob_step > 0): ?>
    <a href="register.php?step=<?php echo $ob_step; ?>" class="btn btn-primary btn-block btn-lg">Continue: <?php echo sanitize(ONBOARDING_STEPS[$ob_step]); ?> <i class="fa-solid fa-arrow-right"></i></a>
  <?php elseif ($gaps): ?>
    <a href="driver-verification.php" class="btn btn-primary btn-block btn-lg">Finish now <i class="fa-solid fa-arrow-right"></i></a>
  <?php endif; ?>
</div>
<?php elseif ($profile_status === 'rejected' || $profile_status === 'suspended'): ?>
  <div class="alert alert-danger"><i class="fa-solid fa-circle-xmark"></i> <strong>Your profile is not visible to employers.</strong> Please contact support on WhatsApp so we can help you fix it.</div>
<?php endif; ?>

<!-- Activity -->
<div class="dash-tiles">
  <div class="dtile"><i class="fa-solid fa-eye"></i><b><?php echo number_format($profile_views); ?></b><span>Profile views</span></div>
  <div class="dtile"><i class="fa-solid fa-bookmark" style="background:#fef3c7;color:#92400e"></i><b><?php echo number_format($saved_by_employers); ?></b><span>Saved by employers</span></div>
  <div class="dtile"><i class="fa-solid fa-phone" style="background:var(--success-light);color:var(--success)"></i><b><?php echo number_format($contact_unlocks); ?></b><span>Employers contacted you</span></div>
  <div class="dtile"><i class="fa-solid fa-star" style="background:#fef3c7;color:#d97706"></i><b><?php echo number_format((float)($driver['avg_rating'] ?? 0), 1); ?></b><span><?php echo (int)($driver['review_count'] ?? 0); ?> reviews</span></div>
</div>

<?php if ($jobs_ready): ?>
<!-- Jobs for you -->
<div class="dcard" data-push-prompt="jobs">
  <div class="dcard-head"><h2><i class="fa-solid fa-briefcase" style="color:var(--primary)"></i> Jobs for you</h2><a href="jobs.php">See all jobs</a></div>
  <button type="button" class="btn btn-white btn-sm" data-push-enable style="margin:-4px 0 12px"><i class="fa-solid fa-bell"></i> Alert me about new <?php echo sanitize(strtolower($driver['driver_type'] ?: 'driver')); ?> jobs<?php echo $driver['state'] ? ' in ' . sanitize($driver['state']) : ''; ?></button>
  <?php if (!$job_matches): ?>
    <div class="dempty"><i class="fa-solid fa-briefcase"></i>No matching jobs right now. Turn on job alerts and we'll tell you the moment one is posted.</div>
  <?php else: ?>
    <div class="dlist">
      <?php foreach ($job_matches as $j): ?>
        <a class="dlist-item" href="<?php echo sanitize(job_url($j)); ?>">
          <div class="dash-avatar" style="width:38px;height:38px"><i class="fa-solid fa-briefcase"></i></div>
          <div class="t"><b><?php echo sanitize($j['title']); ?></b><small><?php echo sanitize(job_subtitle($j)); ?></small></div>
          <i class="fa-solid fa-chevron-right" style="color:var(--gray-300)"></i>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php sh_promo(1); ?>
<div class="dash-cols">
  <!-- Employer interest -->
  <div class="dcard">
    <div class="dcard-head"><h2>Employers who contacted you</h2></div>
    <?php if (empty($unlocks)): ?>
      <div class="dempty"><i class="fa-solid fa-building"></i><?php echo $is_live ? 'No employer has unlocked your contact yet. A complete profile with a clear photo gets more calls.' : 'Once you are listed, employers who unlock your contact show up here.'; ?></div>
    <?php else: ?>
      <div class="dlist">
        <?php foreach (array_slice($unlocks, 0, 5) as $u): ?>
          <div class="dlist-item">
            <?php echo dash_avatar($u['company_name'] ?? 'E'); ?>
            <div class="t"><b><?php echo sanitize($u['company_name'] ?? 'Employer'); ?></b><small><?php echo sanitize($u['contact_person'] ?? ''); ?> · <?php echo sanitize(date('j M', strtotime($u['created_at']))); ?></small></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Alerts -->
  <div class="dcard">
    <div class="dcard-head"><h2>Latest alerts</h2><a href="notifications.php">See all</a></div>
    <?php $list = $db_alerts ?: array_slice($notifications, 0, 5); ?>
    <?php if (!$list): ?>
      <div class="dempty"><i class="fa-regular fa-bell"></i>No alerts yet.</div>
    <?php else: ?>
      <div class="dlist">
        <?php foreach ($list as $n): ?>
          <a class="dlist-item" href="<?php echo sanitize($n['link'] ?? 'notifications.php'); ?>">
            <div class="dash-avatar" style="width:36px;height:36px;border-radius:10px"><i class="fa-solid <?php echo sanitize($n['icon'] ?? 'fa-bell'); ?>"></i></div>
            <div class="t"><b><?php echo sanitize($n['title']); ?></b><small><?php echo sanitize($n['body']); ?></small></div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($reviews)): ?>
<div class="dcard">
  <div class="dcard-head"><h2><i class="fa-solid fa-star" style="color:#d97706"></i> What employers say</h2></div>
  <div class="dlist">
    <?php foreach (array_slice($reviews, 0, 3) as $r):
      $stars = (int)round(((int)$r['professionalism'] + (int)$r['communication'] + (int)$r['attendance'] + (int)$r['vehicle_care'] + (int)$r['reliability']) / 5);
      $stars = max(0, min(5, $stars)); ?>
      <div class="dlist-item"><div class="t"><b style="color:#d97706"><?php echo str_repeat('★', $stars) . str_repeat('☆', 5 - $stars); ?> <span style="color:var(--gray-700);font-weight:600">· <?php echo sanitize($r['employer_name'] ?? 'Employer'); ?></span></b><small><?php echo sanitize($r['comment'] ?? ''); ?></small></div></div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php if ($is_live && !$subscription['verified_plus']): ?>
<div class="dcard" style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;background:linear-gradient(135deg,#fffbeb,#fff)">
  <div style="font-size:30px">🏅</div>
  <div style="flex:1;min-width:200px"><b>Get Verified+ and appear at the top of searches</b><div style="font-size:13px;color:var(--gray-600)">Verified badge, higher ranking and a featured profile. ₦<?php echo number_format(VERIFIED_PLUS_PRICE); ?> launch price.</div></div>
  <a href="driver-subscription.php" class="btn btn-dark btn-sm">See Verified+</a>
</div>
<?php endif; ?>

<?php if ($score > 0): ?>
<details class="dcard">
  <summary style="cursor:pointer;font-weight:700;font-size:15px">SpringTrust™ breakdown <span style="font-weight:400;color:var(--gray-500);font-size:13px">(what employers see)</span></summary>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-top:14px">
    <?php foreach (['Integrity' => 'integrity_score', 'Reliability' => 'reliability_score', 'Professionalism' => 'professionalism_score', 'Customer Care' => 'customer_care_score', 'Financial' => 'financial_score', 'Responsibility' => 'responsibility_score', 'Experience' => 'experience_score'] as $name => $col):
      $v = (int)($driver[$col] ?? 0); $c = get_score_color($v); ?>
      <div>
        <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:4px"><span style="font-weight:600"><?php echo $name; ?></span><span style="font-weight:700;color:<?php echo $c; ?>"><?php echo $v; ?>%</span></div>
        <div class="dbar" style="height:8px"><div style="width:<?php echo $v; ?>%;background:<?php echo $c; ?>"></div></div>
      </div>
    <?php endforeach; ?>
  </div>
</details>
<?php endif; ?>

<?php dash_close(); require_once 'includes/footer.php'; ?>
