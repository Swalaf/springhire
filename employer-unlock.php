<?php
// STEP 5 — Unlock Contact pricing gate + Unlimited Monthly auto-unlock
$page_title = 'Unlock Contact';
require_once 'includes/header.php';

// Step 1: Is employer logged in?
if (!employer_logged_in()) {
    $did = (int)($_GET['driver_id'] ?? $_GET['id'] ?? 0);
    if ($did) $_SESSION['unlock_intent_driver_id'] = $did;
    header('Location: login.php'.($did ? '?next='.$did : ''));
    exit;
}

$driver_id = (int)($_GET['driver_id'] ?? $_SESSION['unlock_intent_driver_id'] ?? 0);
$eid = (int)$_SESSION['employer_id'];

if (!$driver_id) {
    header('Location: find-drivers.php');
    exit;
}

$driver = null;
$employer = null;
if ($conn) {
    $stmt = mysqli_prepare($conn, "SELECT id, full_name, driver_type, state, lga, overall_score, avg_rating, years_experience, phone, email, whatsapp FROM drivers WHERE id=? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $driver_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) $driver = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
    }
    $stmt = mysqli_prepare($conn, "SELECT * FROM employers WHERE id=? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $eid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) $employer = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
    }
}

if (!$driver) {
    header('Location: find-drivers.php');
    exit;
}

$sub = employer_subscription_info($conn, $eid);

// Step 3: If employer has already unlocked this driver before, just show the driver profile.
$already_unlocked = false;
if ($conn && $eid && $driver_id) {
    $q = @mysqli_query($conn, "SELECT id FROM contact_unlocks WHERE employer_id=$eid AND driver_id=$driver_id AND payment_status IN ('paid','unlocked') LIMIT 1");
    $already_unlocked = $q && mysqli_num_rows($q) > 0;
}
if ($already_unlocked) {
    $_SESSION['unlock_intent_driver_id'] = 0;
    header('Location: driver-profile.php?id='.$driver_id.'&unlock=already');
    exit;
}

// Step 2: Active Unlimited Monthly subscription -> auto unlock, no payment page.
if ($sub['active'] && $sub['type'] === 'UNLIMITED_MONTHLY') {
    if ($conn) {
        employer_create_unlimited_unlock($conn, $employer, $driver_id);
        // Notify driver
        if (!empty($driver['email'])) {
            send_driver_unlock_notification($driver['email'], $driver['full_name'] ?? 'Driver', $employer['contact_person'] ?? 'Employer', $employer['company_name'] ?? 'Employer');
        }
        notify_admin('Unlimited Monthly Unlock', '<p>' . sanitize($employer['company_name'] ?? 'Employer') . ' unlocked driver #' . (int)$driver_id . ' via Unlimited Monthly subscription.</p>');
        // In-app: notify driver & employer, audit
        if (!empty($driver['id'])) send_notification($conn, (int)$driver['id'], 'driver', 'unlock_successful', 'An employer unlocked your contact', ($employer['company_name'] ?? 'An employer') . ' can now call or email you', 'driver-dashboard.php');
        send_notification($conn, (int)$eid, 'employer', 'unlock_successful', 'Driver unlocked via Unlimited Monthly', ($driver['full_name'] ?? 'A driver') . ' unlocked instantly', 'driver-profile.php?id=' . (int)$driver_id);
        audit_log($conn, 'unlock_contact', 'Unlimited Monthly: driver #' . (int)$driver_id);
    }
    $_SESSION['unlock_intent_driver_id'] = 0;
    header('Location: driver-profile.php?id='.$driver_id.'&unlock=unlimited');
    exit;
}

// Step 4: Unlimited subscription has expired -> redirect to subscription/payment page.
if ($sub['type'] === 'UNLIMITED_MONTHLY' && !$sub['active']) {
    header('Location: employer-payment.php?error='.urlencode('Your Unlimited Monthly subscription has expired.'));
    exit;
}

// Step 5: Pay As You Go / other plans -> continue existing payment logic below.
$plan = $employer['plan'] ?? 'free';

?>
<section class="section">
  <div class="container">
    <a href="driver-profile.php?id=<?php echo $driver_id; ?>" class="small" style="color:var(--gray-500)"><i class="fa-solid fa-arrow-left"></i> Back to driver</a>

    <?php
      // Enh small fetch for photo if available
      $driver_full = null;
      if ($conn && $driver_id) {
        $r = @mysqli_query($conn, "SELECT id, full_name, driver_type, state, passport_photo, overall_score FROM drivers WHERE id=$driver_id LIMIT 1");
        if ($r) $driver_full = mysqli_fetch_assoc($r);
      }
      $first = $driver ? get_first_name($driver['full_name']) : ($driver_full ? get_first_name($driver_full['full_name']) : 'Driver');
      $dType = $driver['driver_type'] ?? $driver_full['driver_type'] ?? 'Driver';
      $dState = $driver['state'] ?? $driver_full['state'] ?? '';
      $dScore = (int)($driver['overall_score'] ?? $driver_full['overall_score'] ?? 0);
      $dPhoto = $driver_full['passport_photo'] ?? '';
    ?>

    <div style="max-width:900px;margin:18px auto 20px">
      <div class="form-card" style="padding:0;overflow:hidden;border:1px solid #E0E7FF">
        <div style="background:linear-gradient(135deg, var(--primary-soft) 0%, #F5F7FF 100%);padding:16px 18px;display:flex;gap:14px;align-items:center">
          <div style="width:56px;height:56px;border-radius:14px;background:var(--primary-light);color:var(--primary);display:grid;place-items:center;font-weight:800;font-size:22px;flex:0 0 56px;overflow:hidden">
            <?php if ($dPhoto && file_exists(__DIR__.'/uploads/'.$dPhoto)): ?>
              <img src="uploads/<?php echo sanitize($dPhoto); ?>" alt="" style="width:100%;height:100%;object-fit:cover">
            <?php else: ?>
              <span><?php echo strtoupper(substr($first,0,1)); ?></span>
            <?php endif; ?>
          </div>
          <div style="flex:1;min-width:0">
            <div style="font-size:13px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--primary);margin-bottom:2px">You're unlocking</div>
            <div style="font-size:18px;font-weight:800;display:flex;gap:8px;align-items:center;flex-wrap:wrap">
              <span><?php echo sanitize($first); ?></span>
              <span style="font-weight:500;color:var(--gray-600);font-size:14px">• <?php echo sanitize($dType); ?></span>
              <?php if ($dState): ?><span style="font-weight:500;color:var(--gray-500);font-size:13px"><i class="fa-solid fa-location-dot"></i> <?php echo sanitize($dState); ?></span><?php endif; ?>
              <?php if ($dScore): ?><span class="badge badge-soft" style="margin-left:4px">Trust <?php echo $dScore; ?></span><?php endif; ?>
            </div>
          </div>
          <?php if ($dScore): ?>
          <div class="score-ring score-ring-sm" style="--pct:<?php echo $dScore; ?>%"><span><?php echo $dScore; ?></span></div>
          <?php endif; ?>
        </div>
        <div style="padding:14px 18px;background:white;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
          <div style="flex:1;min-width:220px">
            <div style="font-size:15px;font-weight:700;color:var(--dark)">You're one step away from contacting this driver.</div>
            <div style="font-size:13px;color:var(--gray-600);margin-top:2px">Choose a plan below to continue — phone & email revealed instantly after payment.</div>
          </div>
          <div style="font-size:12px;color:var(--gray-500)"><i class="fa-solid fa-shield-halved" style="color:var(--primary)"></i> SpringTrust™ verified</div>
        </div>
      </div>
    </div>

    <div class="pricing-grid" style="max-width:1100px;margin:0 auto">
      <!-- Pay As You Go -->
      <div class="pricing-card">
        <div class="pricing-label">Pay As You Go</div>
        <h3>Unlock This Driver</h3>
        <div class="pricing-price">₦<?php echo number_format(UNLOCK_PRICE); ?> <span class="pricing-old">₦<?php echo number_format(UNLOCK_PRICE_NORMAL); ?></span></div>
        <ul class="pricing-list">
          <li><i class="fa-solid fa-check"></i> Unlock Contact For One Driver</li>
          <li><i class="fa-solid fa-check"></i> Instant phone & email</li>
        </ul>
        <a href="payment.php?type=unlock&driver_id=<?php echo $driver_id; ?>" class="btn btn-dark btn-block btn-sm">Unlock — ₦<?php echo number_format(UNLOCK_PRICE); ?></a>
      </div>

      <!-- Unlimited -->
      <div class="pricing-card pricing-featured">
        <div class="pricing-badge">MOST POPULAR</div>
        <div class="pricing-label">Unlimited Monthly</div>
        <h3>Unlimited</h3>
        <div class="pricing-price">₦<?php echo number_format(UNLIMITED_MONTHLY_PRICE); ?> <span class="pricing-old">₦<?php echo number_format(UNLIMITED_MONTHLY_NORMAL); ?></span></div>
        <ul class="pricing-list">
          <li><i class="fa-solid fa-check"></i> Unlimited Contact Unlocks</li>
          <li><i class="fa-solid fa-check"></i> Unlimited Searches</li>
          <li><i class="fa-solid fa-check"></i> Unlimited Saved Drivers</li>
          <li><i class="fa-solid fa-check"></i> Unlimited Driver Comparisons</li>
          <li><i class="fa-solid fa-check"></i> Verified Employer Badge</li>
          <li><i class="fa-solid fa-check"></i> Hiring History</li>
          <li><i class="fa-solid fa-check"></i> Priority Email Support</li>
        </ul>
        <?php if ($plan === 'unlimited' || $sub['type'] === 'UNLIMITED_MONTHLY'): ?>
          <?php if ($sub['active']): ?>
            <span class="btn btn-primary btn-block btn-sm" style="opacity:.7"><i class="fa-solid fa-check"></i> Active Unlimited</span>
          <?php else: ?>
            <span class="btn btn-white btn-block btn-sm" style="opacity:.7">Expired</span>
            <div style="margin-top:8px"><a href="employer-payment.php?error=<?php echo urlencode('Your Unlimited Monthly subscription has expired.'); ?>" class="btn btn-primary btn-block btn-sm">Renew Unlimited</a></div>
          <?php endif; ?>
        <?php else: ?>
          <form method="POST" action="employer-payment.php" style="margin:0">
            <input type="hidden" name="plan" value="unlimited">
            <button type="submit" name="pay_plan" class="btn btn-primary btn-block">Upgrade to Unlimited — ₦<?php echo number_format(UNLIMITED_MONTHLY_PRICE); ?></button>
          </form>
          <div style="margin-top:8px;text-align:center;font-size:11px;color:var(--gray-500)">Then come back to unlock</div>
        <?php endif; ?>
      </div>

      <!-- Enterprise -->
      <div class="pricing-card">
        <div class="pricing-label">Enterprise</div>
        <h3>Enterprise</h3>
        <div class="pricing-price">Custom</div>
        <ul class="pricing-list">
          <li><i class="fa-solid fa-check"></i> Large Companies / Fleet Owners</li>
          <li><i class="fa-solid fa-check"></i> Recruitment Agencies</li>
          <li><i class="fa-solid fa-check"></i> Dedicated support</li>
        </ul>
        <a href="contact.php" class="btn btn-white btn-block btn-sm">Contact Us</a>
      </div>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
