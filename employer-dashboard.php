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
?>

<section class="section" style="padding-top:32px">
  <div class="container">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;flex-wrap:wrap;gap:12px">
      <div>
        <h1 style="font-size:28px;margin:0">Dashboard</h1>
        <p style="color:var(--gray-600);font-size:14px;margin:4px 0 0">Welcome back, <?php echo sanitize($_SESSION['employer_name'] ?? ''); ?></p>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <a href="find-drivers.php" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Browse Drivers</a>
        <a href="employer-profile.php" class="btn btn-dark"><i class="fa-solid fa-building"></i> Company Profile</a>
      </div>
    </div>

    <?php if ($verified): ?>
    <div class="alert alert-success" style="margin-bottom:20px">
      <i class="fa-solid fa-badge-check"></i> <strong>Verified Employer</strong> — Your company is verified and trusted.
    </div>
    <?php endif; ?>

    <?php
      // Subscription status banner
      $sub_info = employer_subscription_info($conn, $eid);
      $plan = $employer['plan'] ?? 'free';
    ?>
    <?php if ($sub_info['active'] && $sub_info['type'] === 'UNLIMITED_MONTHLY'): ?>
    <div style="background:linear-gradient(135deg,#0e9f6e 0%,#0a7a52 100%);color:white;padding:18px 22px;border-radius:14px;margin-bottom:20px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;box-shadow:0 4px 14px rgba(14,159,110,.25)">
      <div>
        <div style="font-size:13px;opacity:.85;letter-spacing:.08em;text-transform:uppercase;margin-bottom:4px"><i class="fa-solid fa-circle" style="font-size:10px"></i> 🟢 Subscription Active</div>
        <div style="font-size:18px;font-weight:800">Unlimited Monthly Active</div>
        <div style="font-size:13px;opacity:.9;margin-top:2px">Unlimited Driver Unlocks Included • <?php echo $sub_info['days_remaining']; ?> days remaining</div>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a href="find-drivers.php" class="btn btn-sm" style="background:white;color:#0e9f6e;font-weight:700"><i class="fa-solid fa-magnifying-glass"></i> Browse Drivers</a>
        <a href="employer-payment.php" class="btn btn-sm" style="background:rgba(255,255,255,.18);color:white;font-weight:700;border:1px solid rgba(255,255,255,.3)">Manage</a>
      </div>
    </div>
    <?php elseif ($sub_info['type'] === 'UNLIMITED_MONTHLY' && !$sub_info['active']): ?>
    <div class="alert alert-warning" style="margin-bottom:20px">
      <i class="fa-solid fa-circle-exclamation"></i> <strong>Your Unlimited Monthly subscription has expired.</strong> <a href="employer-payment.php" class="btn btn-primary btn-sm" style="margin-left:8px">Renew Now</a>
    </div>
    <?php endif; ?>

    <?php
      // Show pending unlock intent driver (if employer tried to unlock before login/register)
      $pending_id = (int)($_SESSION['unlock_intent_driver_id'] ?? 0);
      $pending_driver = null;
      if ($pending_id && $conn) {
        $r = @mysqli_query($conn, "SELECT id, full_name, driver_type, state, lga, overall_score, passport_photo FROM drivers WHERE id=$pending_id LIMIT 1");
        if ($r) $pending_driver = mysqli_fetch_assoc($r);
      }
      if ($pending_id && $pending_driver):
    ?>
    <div class="form-card" style="padding:0;overflow:hidden;border:1px solid #E0E7FF;margin-bottom:20px">
      <div style="background:linear-gradient(135deg, var(--primary-soft) 0%, #F5F7FF 100%);padding:14px 18px;display:flex;gap:12px;align-items:center">
        <div style="width:48px;height:48px;border-radius:12px;background:var(--primary-light);color:var(--primary);display:grid;place-items:center;font-weight:800;font-size:18px;overflow:hidden">
          <?php if (!empty($pending_driver['passport_photo']) && file_exists(__DIR__.'/uploads/'.$pending_driver['passport_photo'])): ?>
            <img src="uploads/<?php echo sanitize($pending_driver['passport_photo']); ?>" alt="" style="width:100%;height:100%;object-fit:cover">
          <?php else: ?>
            <span><?php echo strtoupper(substr(get_first_name($pending_driver['full_name']),0,1)); ?></span>
          <?php endif; ?>
        </div>
        <div style="flex:1;min-width:0">
          <div style="font-size:12px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--primary)">Pending unlock</div>
          <div style="font-size:15px;font-weight:700"><?php echo sanitize(get_first_name($pending_driver['full_name'])); ?> • <?php echo sanitize($pending_driver['driver_type']); ?> • <?php echo sanitize($pending_driver['state']); ?> <span class="badge badge-soft" style="margin-left:6px">Trust <?php echo (int)$pending_driver['overall_score']; ?></span></div>
        </div>
        <div class="score-ring score-ring-sm" style="--pct:<?php echo (int)$pending_driver['overall_score']; ?>%"><span><?php echo (int)$pending_driver['overall_score']; ?></span></div>
      </div>
      <div style="padding:12px 18px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
        <div>
          <div style="font-weight:700;font-size:14px">You're one step away from contacting this driver.</div>
          <div style="font-size:12px;color:var(--gray-600)">Choose a plan below to continue — phone & email revealed instantly.</div>
        </div>
        <a href="employer-unlock.php?driver_id=<?php echo $pending_id; ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-lock-open"></i> Continue to Unlock</a>
      </div>
    </div>
    <?php endif; ?>

    <!-- Stats Cards: Plan, Available Unlocks, Saved, Unlocked, Hiring History count, Payments count, Completion -->
    <?php
      $unlocked_count = count($unlocks);
      $payment_count = count($payments);
      $sub_info = employer_subscription_info($conn, $eid);
      $unlocked_this_month = $employer_stats['unlocks_this_month'] ?? 0;
    ?>
    <div class="stat-grid" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-bottom:24px">
      <div class="stat-card">
        <h3>Current Plan</h3>
        <div class="val" style="font-size:20px"><?php echo sanitize(employer_plan_label($plan)); ?></div>
        <div style="font-size:12px;color:var(--gray-500)"><?php echo $plan === 'unlimited' ? 'Unlimited unlocks' : 'Pay per unlock'; ?></div>
      </div>
      <?php if ($sub_info['type'] === 'UNLIMITED_MONTHLY'): ?>
      <div class="stat-card">
        <h3>Subscription</h3>
        <div class="val" style="font-size:20px;color:<?php echo $sub_info['active'] ? 'var(--success)' : 'var(--danger)'; ?>"><?php echo $sub_info['active'] ? 'Active' : 'Expired'; ?></div>
        <div style="font-size:12px;color:var(--gray-500)"><?php echo $sub_info['expiry_date'] ? 'Until ' . sanitize(substr($sub_info['expiry_date'], 0, 10)) : 'No expiry'; ?></div>
      </div>
      <div class="stat-card">
        <h3>Days Remaining</h3>
        <div class="val" style="font-size:20px"><?php echo $sub_info['days_remaining']; ?></div>
        <div style="font-size:12px;color:var(--gray-500)">Unlimited Plan</div>
      </div>
      <div class="stat-card">
        <h3>Drivers Unlocked This Month</h3>
        <div class="val" style="font-size:20px"><?php echo $unlocked_this_month; ?></div>
        <div style="font-size:12px;color:var(--gray-500)">Unlimited Plan</div>
      </div>
      <?php endif; ?>
      <div class="stat-card">
        <h3>Available Unlocks</h3>
        <div class="val"><?php echo $unlocks_info['unlimited'] ? '∞' : $unlocks_info['count']; ?></div>
        <div style="font-size:12px;color:var(--gray-500)"><?php echo $unlocks_info['used'] ?? 0; ?> used</div>
      </div>
      <div class="stat-card">
        <h3>Saved Drivers</h3>
        <div class="val"><?php echo $saved_count; ?></div>
        <div style="font-size:12px;color:var(--gray-500)"><a href="compare.php" style="color:var(--primary)">Compare →</a></div>
      </div>
      <div class="stat-card">
        <h3>Unlocked Drivers</h3>
        <div class="val"><?php echo $unlocked_count; ?></div>
        <div style="font-size:12px;color:var(--gray-500)"><a href="employer-history.php" style="color:var(--primary)">History →</a></div>
      </div>
      <div class="stat-card">
        <h3>Hiring History</h3>
        <div class="val"><?php echo $unlocked_count; ?></div>
        <div style="font-size:12px;color:var(--gray-500)">Total unlocks</div>
      </div>
      <div class="stat-card">
        <h3>Payments</h3>
        <div class="val"><?php echo $payment_count; ?></div>
        <div style="font-size:12px;color:var(--gray-500)"><a href="employer-payment.php" style="color:var(--primary)">Plans →</a></div>
      </div>
      <div class="stat-card">
        <h3>Profile Completion</h3>
        <div class="val"><?php echo $completion; ?>%</div>
        <div style="font-size:12px;color:var(--gray-500)"><a href="employer-profile.php" style="color:var(--primary)">Edit →</a></div>
      </div>
    </div>

    <!-- Quick Actions -->
    <div class="form-card" style="padding:18px;margin-bottom:24px">
      <h3 style="font-size:15px;margin-bottom:12px">Quick Actions</h3>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <a href="find-drivers.php" class="btn btn-primary btn-sm"><i class="fa-solid fa-magnifying-glass"></i> Browse Drivers</a>
        <a href="compare.php" class="btn btn-dark btn-sm"><i class="fa-solid fa-bookmark"></i> Saved Drivers</a>
        <a href="compare.php" class="btn btn-dark btn-sm"><i class="fa-solid fa-scale-balanced"></i> Compare</a>
        <a href="employer-payment.php" class="btn btn-white btn-sm"><i class="fa-solid fa-credit-card"></i> Upgrade Plan</a>
        <a href="employer-profile.php" class="btn btn-white btn-sm"><i class="fa-solid fa-building"></i> Profile</a>
        <a href="employer-logout.php" class="btn btn-white btn-sm"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
      </div>
    </div>

    <div class="dashboard-split" style="display:grid;grid-template-columns:1fr 1fr;gap:20px">
      <!-- Saved Drivers -->
      <div>
        <div class="form-card" style="padding:18px">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
            <h3 style="font-size:15px;margin:0">Saved Drivers</h3>
            <?php if (count($saved) >= 2): ?>
            <a href="compare.php" class="btn btn-dark btn-sm" style="padding:6px 12px;font-size:12px">Compare</a>
            <?php endif; ?>
          </div>
          <?php if (empty($saved)): ?>
            <p style="color:var(--gray-500);font-size:13px;text-align:center;padding:20px 0">No saved drivers yet. <a href="find-drivers.php" style="color:var(--primary)">Browse drivers</a> and save favorites.</p>
          <?php else: ?>
            <div style="display:grid;gap:10px">
              <?php foreach (array_slice($saved, 0, 5) as $d): ?>
              <div style="display:flex;gap:12px;align-items:center;padding:10px;border:1px solid var(--gray-100);border-radius:10px">
                <div class="driver-avatar" style="width:44px;height:44px;font-size:16px">
                  <?php if (!empty($d['passport_photo']) && file_exists(__DIR__.'/uploads/'.$d['passport_photo'])): ?>
                    <img src="uploads/<?php echo sanitize($d['passport_photo']); ?>" alt="">
                  <?php else: ?>
                    <span><?php echo strtoupper(substr(get_first_name($d['full_name']),0,1)); ?></span>
                  <?php endif; ?>
                </div>
                <div style="flex:1;min-width:0">
                  <div style="font-weight:600;font-size:13px"><?php echo sanitize(get_first_name($d['full_name'])); ?></div>
                  <div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($d['driver_type']); ?> • <?php echo sanitize($d['state']); ?></div>
                </div>
                <div class="score-ring score-ring-sm" style="--pct:<?php echo (int)$d['overall_score']; ?>%"><span><?php echo (int)$d['overall_score']; ?></span></div>
                <a href="driver-profile.php?id=<?php echo (int)$d['id']; ?>" class="btn btn-white btn-sm" style="padding:5px 8px;font-size:11px">View</a>
              </div>
              <?php endforeach; ?>
            </div>
            <?php if (count($saved) > 5): ?>
            <div style="text-align:center;margin-top:12px"><a href="compare.php" style="font-size:12px;color:var(--primary)">View all <?php echo count($saved); ?> saved →</a></div>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>

      <!-- Recent Unlocks -->
      <div>
        <div class="form-card" style="padding:18px">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
            <h3 style="font-size:15px;margin:0">Unlocked Drivers</h3>
            <a href="employer-history.php" style="font-size:12px;color:var(--primary)">View all →</a>
          </div>
          <?php if (empty($unlocks)): ?>
            <p style="color:var(--gray-500);font-size:13px;text-align:center;padding:20px 0">No unlocks yet. Unlock driver contacts when ready to hire.</p>
          <?php else: ?>
            <div style="display:grid;gap:10px">
              <?php foreach (array_slice($unlocks, 0, 5) as $u): ?>
              <div style="display:grid;gap:8px;padding:12px;border:1px solid var(--gray-100);border-radius:10px">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
                  <div>
                    <div style="font-weight:600;font-size:13px"><?php echo sanitize($u['full_name'] ?? 'Driver'); ?></div>
                    <div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($u['driver_type'] ?? ''); ?> • Unlocked <?php echo substr($u['created_at'], 0, 10); ?></div>
                  </div>
                  <span class="badge <?php echo $u['payment_status']==='unlocked'?'badge-low':'badge-medium'; ?>" style="font-size:10px"><?php echo sanitize($u['payment_status']); ?></span>
                </div>
                <?php if ($u['payment_status']==='unlocked'): ?>
                <div style="display:grid;gap:4px;font-size:12px">
                  <?php if (!empty($u['phone'])): ?><div><i class="fa-solid fa-phone" style="color:var(--primary);width:16px"></i> <a href="tel:<?php echo sanitize($u['phone']); ?>" style="color:var(--dark);font-weight:600"><?php echo sanitize($u['phone']); ?></a></div><?php endif; ?>
                  <?php if (!empty($u['email'])): ?><div><i class="fa-solid fa-envelope" style="color:var(--primary);width:16px"></i> <a href="mailto:<?php echo sanitize($u['email']); ?>" style="color:var(--dark);font-weight:600"><?php echo sanitize($u['email']); ?></a></div><?php endif; ?>
                  <?php
                    $wa_dash = !empty($u['whatsapp']) ? $u['whatsapp'] : $u['phone'];
                    if (!empty($wa_dash)):
                  ?>
                  <a href="<?php echo whatsapp_chat($wa_dash, 'Hello, I found you on SpringHire and would like to discuss a driving opportunity.'); ?>" target="_blank" rel="noopener" class="btn btn-sm" style="justify-content:flex-start;padding:4px 10px;font-size:11px;background:#25D366;color:white;border-color:#25D366"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a>
                  <?php endif; ?>
                </div>
                <?php endif; ?>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                  <?php if (!empty($u['driver_id'])): ?>
                  <a href="driver-profile.php?id=<?php echo (int)$u['driver_id']; ?>" class="btn btn-white btn-sm" style="padding:4px 10px;font-size:11px">Profile</a>
                  <?php endif; ?>
                </div>
              </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Payment History -->
    <?php if (!empty($payments)): ?>
    <div class="form-card" style="padding:18px;margin-top:20px">
      <h3 style="font-size:15px;margin-bottom:14px">Payment History</h3>
      <div class="table-wrap">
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
    </div>
    <?php endif; ?>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
