<?php
$page_title = 'Plans & Payment';
require_once 'includes/header.php';

if (!employer_logged_in()) {
    header('Location: login.php');
    exit;
}

$eid = (int)$_SESSION['employer_id'];
$employer = null;
if ($conn) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM employers WHERE id=? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $eid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) $employer = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
    }
}

$current_plan = $employer['plan'] ?? 'free';
$success = null;
$paystack_error = '';
$subscription_error = $_GET['error'] ?? '';

// Handle Paystack payment initiation for plans
if (isset($_POST['pay_plan']) && $conn) {
    $plan = $_POST['plan'] ?? 'unlimited';
    $allowed = ['unlimited'];
    if (!in_array($plan, $allowed)) $plan = 'unlimited';

    $price = UNLIMITED_MONTHLY_PRICE;
    $ref = 'SH' . time() . rand(100, 999);

    if (!paystack_enabled()) {
        $paystack_error = 'Payment gateway is not configured. Add your Paystack API keys in includes/config.php to enable real payments.';
    } else {
        // Create pending payment record
        $stmt = mysqli_prepare($conn, "INSERT INTO employer_payments (employer_id, plan, amount, payment_status, payment_ref) VALUES (?, ?, ?, 'pending', ?)");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "isds", $eid, $plan, $price, $ref);
            mysqli_stmt_execute($stmt);
            $pid = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            // Build callback URL
            $callback_url = BASE_URL . '/paystack-callback.php?ref=' . urlencode($ref) . '&type=employer_plan&plan=' . urlencode($plan);

            // Initialize Paystack
            $email = $employer['email'] ?? $_SESSION['employer_email'] ?? '';
            $metadata = [
                'employer_id' => $eid,
                'plan' => $plan,
                'company_name' => $employer['company_name'] ?? '',
            ];
            $result = paystack_initialize($email, $price, $ref, $callback_url, $metadata);

            if ($result && !empty($result['authorization_url'])) {
                header('Location: ' . $result['authorization_url']);
                exit;
            } else {
                $paystack_error = 'Could not initialize payment. Please try again or contact support.';
                // Clean up pending record
                @mysqli_query($conn, "DELETE FROM employer_payments WHERE id=$pid");
            }
        }
    }
}

// Handle simulate payment — DEVELOPMENT MODE ONLY
if (isset($_POST['simulate_plan']) && $conn && is_dev_payment_mode()) {
    $plan = $_POST['plan'] ?? 'unlimited';
    $allowed = ['unlimited'];
    if (!in_array($plan, $allowed)) $plan = 'unlimited';

    $price = UNLIMITED_MONTHLY_PRICE;
    $ref = 'SH' . time() . rand(100, 999);

    $stmt = mysqli_prepare($conn, "INSERT INTO employer_payments (employer_id, plan, amount, payment_status, payment_ref) VALUES (?, ?, ?, 'pending', ?)");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "isds", $eid, $plan, $price, $ref);
        mysqli_stmt_execute($stmt);
        $pid = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);

        // Simulate success
        @mysqli_query($conn, "UPDATE employer_payments SET payment_status='paid' WHERE id=$pid");
        @mysqli_query($conn, "UPDATE employer_payments SET payment_status='unlocked' WHERE id=$pid");

        if ($plan === 'unlimited') {
            @mysqli_query($conn, "UPDATE employers SET plan='unlimited', verified_employer=1, subscription_status='ACTIVE', subscription_type='UNLIMITED_MONTHLY', expiry_date=DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id=$eid");
            $_SESSION['employer_plan'] = 'unlimited';
            $_SESSION['employer_verified'] = 1;
            $current_plan = 'unlimited';
            send_plan_upgraded_email($employer['email'], $employer['company_name'], $plan);
            notify_admin('Employer Upgraded to Unlimited (Simulated)', '<p>' . sanitize($employer['company_name']) . ' upgraded to Unlimited Monthly.</p>');
            $success = 'Upgraded to Unlimited Monthly — verified badge added. (Simulated)';
        }
    }
}
?>

<section class="section">
  <div class="container">
    <a href="employer-dashboard.php" class="small" style="color:var(--gray-500)"><i class="fa-solid fa-arrow-left"></i> Back to dashboard</a>
    <div class="section-head" style="margin:18px 0 24px">
      <span class="kicker"><i class="fa-solid fa-credit-card"></i> Pricing</span>
      <h2>Choose Your Plan</h2>
      <p>Current: <strong><?php echo sanitize(employer_plan_label($current_plan)); ?></strong> <?php if (!empty($employer['verified_employer'])): ?><span class="badge badge-low"><i class="fa-solid fa-badge-check"></i> Verified Employer</span><?php endif; ?></p>
    </div>

    <?php if ($success): ?><div class="alert alert-success"><?php echo sanitize($success); ?></div><?php endif; ?>
    <?php if (($_GET['success'] ?? '') === '1' && !empty($_GET['ref']) && (($employer['plan'] ?? 'free') !== 'free')): ?><script>if (window.fbq) { fbq('track', 'Purchase', {value: <?php echo (float)UNLIMITED_MONTHLY_PRICE; ?>, currency: 'NGN'}, {eventID: '<?php echo preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$_GET['ref']); ?>'}); }</script><?php endif; ?>
    <?php if ($paystack_error): ?><div class="alert alert-danger"><?php echo sanitize($paystack_error); ?></div><?php endif; ?>
    <?php if ($subscription_error): ?><div class="alert alert-danger"><?php echo sanitize($subscription_error); ?></div><?php endif; ?>

    <div class="pricing-grid" style="max-width:1100px;margin:0 auto">
      <!-- Free -->
      <div class="pricing-card">
        <div class="pricing-label">Free</div>
        <h3>Employer Free</h3>
        <div class="pricing-price">₦0</div>
        <ul class="pricing-list">
          <li><i class="fa-solid fa-check"></i> Browse Drivers</li>
          <li><i class="fa-solid fa-check"></i> Search Drivers</li>
          <li><i class="fa-solid fa-check"></i> Save Drivers</li>
          <li><i class="fa-solid fa-check"></i> Compare Drivers</li>
          <li><i class="fa-solid fa-check"></i> View SpringTrust Score</li>
          <li><i class="fa-solid fa-check"></i> <strong>1 Free Contact Unlock</strong></li>
        </ul>
        <?php if ($current_plan === 'free'): ?>
          <span class="btn btn-white btn-block btn-sm" style="opacity:.7">Current Plan</span>
        <?php else: ?>
          <span class="btn btn-white btn-block btn-sm">Included in all plans</span>
        <?php endif; ?>
      </div>

      <!-- Pay As You Go -->
      <div class="pricing-card">
        <div class="pricing-label">Pay As You Go</div>
        <h3>Unlock Contact</h3>
        <div class="pricing-price">₦<?php echo number_format(UNLOCK_PRICE); ?> <span class="pricing-old">₦<?php echo number_format(UNLOCK_PRICE_NORMAL); ?></span></div>
        <ul class="pricing-list">
          <li><i class="fa-solid fa-check"></i> Unlock Contact For One Driver</li>
          <li><i class="fa-solid fa-check"></i> No Subscription</li>
          <li><i class="fa-solid fa-check"></i> Instant phone & email</li>
          <li><i class="fa-solid fa-check"></i> Hire directly</li>
        </ul>
        <a href="find-drivers.php" class="btn btn-dark btn-block btn-sm">Browse Drivers to Unlock</a>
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
          <li><i class="fa-solid fa-check"></i> Unlimited Comparisons</li>
          <li><i class="fa-solid fa-check"></i> Employer Dashboard</li>
          <li><i class="fa-solid fa-check"></i> Hiring History</li>
          <li><i class="fa-solid fa-check"></i> <strong>Verified Employer Badge</strong></li>
          <li><i class="fa-solid fa-check"></i> Priority Email Support</li>
        </ul>
        <?php if ($current_plan === 'unlimited'): ?>
          <span class="btn btn-primary btn-block btn-sm" style="opacity:.7"><i class="fa-solid fa-check"></i> Active</span>
        <?php else: ?>
          <?php if (paystack_enabled()): ?>
          <form method="POST">
            <input type="hidden" name="plan" value="unlimited">
            <button type="submit" name="pay_plan" class="btn btn-primary btn-block">Upgrade — ₦<?php echo number_format(UNLIMITED_MONTHLY_PRICE); ?>/mo</button>
          </form>
          <?php elseif (is_dev_payment_mode()): ?>
          <form method="POST">
            <input type="hidden" name="plan" value="unlimited">
            <button type="submit" name="simulate_plan" class="btn btn-primary btn-block">Simulate Upgrade — ₦<?php echo number_format(UNLIMITED_MONTHLY_PRICE); ?>/mo</button>
          </form>
          <?php else: ?>
          <a href="contact.php" class="btn btn-dark btn-block">Contact Support to Upgrade</a>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <!-- Enterprise -->
      <div class="pricing-card">
        <div class="pricing-label">Enterprise</div>
        <h3>Enterprise</h3>
        <div class="pricing-price">Custom</div>
        <ul class="pricing-list">
          <li><i class="fa-solid fa-check"></i> Large Companies</li>
          <li><i class="fa-solid fa-check"></i> Fleet Owners</li>
          <li><i class="fa-solid fa-check"></i> Recruitment Agencies</li>
          <li><i class="fa-solid fa-check"></i> Dedicated support</li>
          <li><i class="fa-solid fa-check"></i> API (future)</li>
        </ul>
        <a href="contact.php" class="btn btn-white btn-block btn-sm">Contact Us</a>
      </div>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
