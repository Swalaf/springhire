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
    
    // Profile not finished yet: send the driver back to the step they stopped at.
    if ($driver && (int)($driver['onboarding_step'] ?? 0) > 0) {
        header('Location: register.php');
        exit;
    }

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
?>
<section class="section" style="padding-top:32px">
  <div class="container">
    <?php if (!empty($_SESSION['onboarding_done'])): unset($_SESSION['onboarding_done']); ?>
      <div class="alert alert-success" style="margin-bottom:18px"><i class="fa-solid fa-circle-check"></i> <strong>Registration complete!</strong> Our team will review your documents within 24–48 hours. Once approved, employers can find you.
        <?php require_once __DIR__ . '/includes/check-email-notice.php'; echo sh_check_email_notice('SpringHire — Registration Received', $driver['email'] ?? '', 'compact'); ?>
      </div>
    <?php endif; ?>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;flex-wrap:wrap;gap:12px">
      <div>
        <h1 style="font-size:28px;margin:0">Driver Dashboard</h1>
        <p style="color:var(--gray-600);font-size:14px;margin:4px 0 0">Welcome back, <?php echo sanitize($ds['name']); ?></p>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <a href="driver-edit-profile.php" class="btn btn-white"><i class="fa-solid fa-pen-to-square"></i> Edit Profile</a>
        <a href="driver-profile.php?id=<?php echo $did; ?>" class="btn btn-primary" target="_blank"><i class="fa-solid fa-eye"></i> View Public Profile</a>
        <a href="driver-logout.php" class="btn btn-white"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
      </div>
    </div>

    <!-- Quick links bar -->
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px">
      <a href="driver-verification.php" class="btn btn-sm btn-white"><i class="fa-solid fa-id-card"></i> Verification</a>
      <a href="driver-subscription.php" class="btn btn-sm btn-white"><i class="fa-solid fa-badge-check"></i> Subscription</a>
      <a href="driver-payments.php" class="btn btn-sm btn-white"><i class="fa-solid fa-receipt"></i> Payment History</a>
      <a href="driver-edit-profile.php" class="btn btn-sm btn-white"><i class="fa-solid fa-user-pen"></i> Edit Profile</a>
    </div>

    <!-- Status alerts -->
    <?php if ($driver && $driver['status'] === 'pending'): ?>
    <div class="alert alert-info" style="margin-bottom:20px">
      <i class="fa-solid fa-clock"></i> <strong>Profile pending approval.</strong> Your documents are being reviewed. You will appear in employer search once approved.
    </div>
    <?php elseif ($driver && $driver['status'] === 'rejected'): ?>
    <div class="alert alert-danger" style="margin-bottom:20px">
      <i class="fa-solid fa-circle-xmark"></i> <strong>Profile not approved.</strong> Please update your documents and re-register if needed.
    </div>
    <?php endif; ?>

    <!-- Overview: 4 status cards -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:20px">
      <div class="form-card" style="padding:18px">
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
          <div style="width:36px;height:36px;border-radius:10px;background:var(--primary-soft);color:var(--primary);display:grid;place-items:center"><i class="fa-solid fa-user-check"></i></div>
          <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--gray-500)">Profile Status</div>
        </div>
        <div style="font-size:20px;font-weight:800"><?php echo sanitize($profile_status_label); ?></div>
        <div style="font-size:12px;color:var(--gray-500);margin-top:4px"><?php echo $profile_status === 'approved' ? 'Visible in employer search' : 'Awaiting review'; ?></div>
      </div>
      <div class="form-card" style="padding:18px">
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
          <div style="width:36px;height:36px;border-radius:10px;background:#E0F2FE;color:#0369A1;display:grid;place-items:center"><i class="fa-solid fa-id-card"></i></div>
          <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--gray-500)">Verification Status</div>
        </div>
        <div style="font-size:20px;font-weight:800"><?php echo sanitize($ver_label); ?></div>
        <div style="font-size:12px;color:var(--gray-500);margin-top:4px"><?php echo (int)$verification['uploaded']; ?> / <?php echo (int)$verification['total']; ?> documents uploaded</div>
      </div>
      <div class="form-card" style="padding:18px">
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
          <div style="width:36px;height:36px;border-radius:10px;background:var(--success-light);color:var(--success);display:grid;place-items:center"><i class="fa-solid fa-badge-check"></i></div>
          <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--gray-500)">Subscription Status</div>
        </div>
        <div style="font-size:20px;font-weight:800"><?php echo sanitize($sub_label); ?></div>
        <div style="font-size:12px;color:var(--gray-500);margin-top:4px"><?php
          if ($subscription['verified_plus'] && $subscription['expiry_date']) {
              echo 'Expires ' . sanitize(substr($subscription['expiry_date'], 0, 10));
          } else {
              echo 'Upgrade for higher ranking';
          }
        ?></div>
      </div>
      <div class="form-card" style="padding:18px">
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
          <div style="width:36px;height:36px;border-radius:10px;background:#FEF3C7;color:#92400E;display:grid;place-items:center"><i class="fa-solid fa-shield-halved"></i></div>
          <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--gray-500)">SpringTrust Score</div>
        </div>
        <div style="font-size:20px;font-weight:800;color:<?php echo get_score_color((int)($driver['overall_score'] ?? 0)); ?>"><?php echo (int)($driver['overall_score'] ?? 0); ?> <span style="font-size:12px;color:var(--gray-500)">/ 100</span></div>
        <div style="font-size:12px;color:var(--gray-500);margin-top:4px"><?php echo (int)$completion; ?>% profile complete</div>
      </div>
    </div>

    <!-- Stats grid -->
    <h3 style="font-size:14px;color:var(--gray-500);text-transform:uppercase;letter-spacing:.06em;margin:18px 0 10px">Activity</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px;margin-bottom:20px">
      <div class="form-card" style="padding:18px;text-align:center">
        <div style="font-size:26px;font-weight:800;color:var(--primary)"><?php echo number_format($profile_views); ?></div>
        <div style="font-size:11px;color:var(--gray-500);margin-top:4px">Employer Views</div>
      </div>
      <div class="form-card" style="padding:18px;text-align:center">
        <div style="font-size:26px;font-weight:800;color:var(--primary)"><?php echo number_format($search_appearances); ?></div>
        <div style="font-size:11px;color:var(--gray-500);margin-top:4px">Search Appearances</div>
      </div>
      <div class="form-card" style="padding:18px;text-align:center">
        <div style="font-size:26px;font-weight:800;color:var(--accent)"><?php echo number_format($saved_by_employers); ?></div>
        <div style="font-size:11px;color:var(--gray-500);margin-top:4px">Saved By Employers</div>
      </div>
      <div class="form-card" style="padding:18px;text-align:center">
        <div style="font-size:26px;font-weight:800;color:var(--success)"><?php echo number_format($contact_unlocks); ?></div>
        <div style="font-size:11px;color:var(--gray-500);margin-top:4px">Contact Unlock Count</div>
      </div>
      <div class="form-card" style="padding:18px;text-align:center">
        <div style="font-size:26px;font-weight:800;color:var(--warning)"><?php echo number_format((float)($driver['avg_rating'] ?? 0), 1); ?> <i class="fa-solid fa-star" style="font-size:14px;color:#F59E0B"></i></div>
        <div style="font-size:11px;color:var(--gray-500);margin-top:4px">Employer Rating</div>
      </div>
      <div class="form-card" style="padding:18px;text-align:center">
        <div style="font-size:26px;font-weight:800;color:var(--primary)"><?php echo (int)$completion; ?>%</div>
        <div style="font-size:11px;color:var(--gray-500);margin-top:4px">Profile Completion</div>
      </div>
    </div>

    <!-- SpringTrust Breakdown -->
    <div class="form-card" style="padding:18px;margin-bottom:20px">
      <h3 style="font-size:15px;margin:0 0 14px">SpringTrust™ Breakdown</h3>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
        <?php
        $traits = [
          'Integrity' => $driver['integrity_score'] ?? 0,
          'Reliability' => $driver['reliability_score'] ?? 0,
          'Professionalism' => $driver['professionalism_score'] ?? 0,
          'Customer Care' => $driver['customer_care_score'] ?? 0,
          'Financial' => $driver['financial_score'] ?? 0,
          'Responsibility' => $driver['responsibility_score'] ?? 0,
          'Experience' => $driver['experience_score'] ?? 0,
        ];
        foreach ($traits as $name => $score):
          $color = get_score_color($score);
        ?>
        <div>
          <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:4px"><span style="font-weight:600"><?php echo $name; ?></span><span style="font-weight:700;color:<?php echo $color; ?>"><?php echo (int)$score; ?>%</span></div>
          <div style="height:8px;background:var(--gray-100);border-radius:999px;overflow:hidden"><div style="width:<?php echo (int)$score; ?>%;height:100%;background:<?php echo $color; ?>;border-radius:999px"></div></div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">
      <!-- Recent Unlocks -->
      <div class="form-card" style="padding:18px">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
          <h3 style="font-size:15px;margin:0">Recent Unlocks</h3>
          <span class="badge badge-low" style="font-size:10px"><?php echo number_format($contact_unlocks); ?> total</span>
        </div>
        <?php if (empty($unlocks)): ?>
          <p style="color:var(--gray-500);font-size:13px;text-align:center;padding:20px 0">No unlocks yet. Employers will unlock your contact when ready to hire.</p>
        <?php else: ?>
          <div style="display:grid;gap:10px">
            <?php foreach (array_slice($unlocks, 0, 5) as $u): ?>
            <div style="display:flex;gap:10px;align-items:center;padding:10px;border:1px solid var(--gray-100);border-radius:10px;flex-wrap:wrap">
              <div style="flex:1;min-width:140px">
                <div style="font-weight:600;font-size:13px"><?php echo sanitize($u['company_name'] ?? 'Employer'); ?></div>
                <div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($u['contact_person'] ?? ''); ?> • <?php echo substr($u['created_at'], 0, 10); ?></div>
              </div>
              <span class="badge badge-low" style="font-size:10px"><?php echo sanitize($u['payment_status']); ?></span>
            </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- Recent Notifications -->
      <div class="form-card" style="padding:18px">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
          <h3 style="font-size:15px;margin:0">Recent Notifications</h3>
          <span class="badge badge-soft" style="font-size:10px"><?php echo count($notifications); ?></span>
        </div>
        <?php if (empty($notifications)): ?>
          <p style="color:var(--gray-500);font-size:13px;text-align:center;padding:20px 0">No new notifications.</p>
        <?php else: ?>
          <div style="display:grid;gap:10px;max-height:360px;overflow-y:auto">
            <?php foreach (array_slice($notifications, 0, 8) as $n):
              $bg = 'var(--gray-50)'; $bd = 'var(--gray-100)'; $ic = 'var(--gray-500)';
              if ($n['color'] === 'success') { $bg='#F0FDF4'; $bd='#BBF7D0'; $ic='var(--success)'; }
              elseif ($n['color'] === 'warning') { $bg='#FEF3C7'; $bd='#FDE68A'; $ic='#92400E'; }
              elseif ($n['color'] === 'danger') { $bg='#FEE2E2'; $bd='#FCA5A5'; $ic='#991B1B'; }
              elseif ($n['color'] === 'info') { $bg='#E0F2FE'; $bd='#BAE6FD'; $ic='#0369A1'; }
              elseif ($n['color'] === 'primary') { $bg='var(--primary-soft)'; $bd='#C7D2FE'; $ic='var(--primary)'; }
            ?>
            <a href="<?php echo sanitize($n['link']); ?>" style="display:flex;gap:10px;align-items:flex-start;padding:10px;border:1px solid <?php echo $bd; ?>;background:<?php echo $bg; ?>;border-radius:10px;text-decoration:none;color:inherit">
              <div style="width:32px;height:32px;border-radius:8px;background:white;display:grid;place-items:center;color:<?php echo $ic; ?>;flex-shrink:0"><i class="fa-solid <?php echo sanitize($n['icon']); ?>"></i></div>
              <div style="flex:1;min-width:0">
                <div style="font-weight:600;font-size:13px"><?php echo sanitize($n['title']); ?></div>
                <div style="font-size:12px;color:var(--gray-600)"><?php echo sanitize($n['body']); ?></div>
              </div>
              <div style="font-size:10px;color:var(--gray-400);white-space:nowrap"><?php echo sanitize($n['time']); ?></div>
            </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Profile Completion -->
    <div class="form-card" style="padding:18px;margin-top:20px">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:8px">
        <h3 style="font-size:15px;margin:0">Profile Strength</h3>
        <a href="driver-edit-profile.php" class="btn btn-dark btn-sm"><i class="fa-solid fa-pen-to-square"></i> Edit Profile</a>
      </div>
      <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
        <div style="flex:1;min-width:200px">
          <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:6px">
            <span style="font-weight:600">Completion</span>
            <span style="font-weight:700;color:var(--primary)"><?php echo (int)$completion; ?>%</span>
          </div>
          <div style="height:10px;background:var(--gray-100);border-radius:999px;overflow:hidden">
            <div style="width:<?php echo (int)$completion; ?>%;height:100%;background:var(--primary);border-radius:999px;transition:width .3s"></div>
          </div>
        </div>
      </div>
      <p style="font-size:12px;color:var(--gray-500);margin-top:10px">A complete profile (80%+) is required to appear in the marketplace.</p>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
