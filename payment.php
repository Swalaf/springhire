<?php
$page_title = 'Payment';
require_once 'includes/header.php';

$type = $_GET['type'] ?? 'unlock'; // unlock | verified_plus
$driver_id = (int)($_GET['driver_id'] ?? 0);
$success = isset($_GET['success']);
$status = $_GET['status'] ?? '';
$ref = $_GET['ref'] ?? '';
$simulate = isset($_POST['simulate_pay']);

$driver = null;
$amount = ($type === 'verified_plus') ? VERIFIED_PLUS_PRICE : UNLOCK_PRICE;
$normal = ($type === 'verified_plus') ? VERIFIED_PLUS_NORMAL : UNLOCK_PRICE_NORMAL;
$title = ($type === 'verified_plus') ? 'Become Verified+' : 'Unlock Driver Contact';

// STEP 1 & 2: Auth gate — if not logged in as employer and unlocking driver, redirect to employer login
if ($type === 'unlock' && $driver_id > 0 && !employer_logged_in()) {
    $_SESSION['unlock_intent_driver_id'] = $driver_id;
    require_once __DIR__ . '/includes/onboarding.php';
    ob_track($conn, 'emp_unlock_click', 0);
    // New visitors are sent to the free sign-up (it links to login for existing employers).
    header('Location: employer-register.php?next='.$driver_id);
    exit;
}

// Auth gate for Verified+ — must be logged in as the driver being upgraded
if ($type === 'verified_plus' && $driver_id > 0 && !driver_logged_in()) {
    header('Location: driver-login.php');
    exit;
}

// Security: Verify unlock is legitimate before showing contact details
$verified_unlock = false;
if ($success && $driver_id > 0 && employer_logged_in() && $conn) {
    $eid = (int)$_SESSION['employer_id'];
    $did = (int)$driver_id;
    $safe_ref = mysqli_real_escape_string($conn, $ref);
    // Check if this employer actually has a valid unlock for this driver
    $q = @mysqli_query($conn, "SELECT id FROM contact_unlocks WHERE employer_id=$eid AND driver_id=$did AND payment_status IN ('paid','unlocked') AND payment_ref='$safe_ref' LIMIT 1");
    $verified_unlock = ($q && mysqli_num_rows($q) > 0);
    // Also check if unlimited/enterprise plan
    if (!$verified_unlock) {
        if (employer_has_active_unlimited($conn, $eid) || employer_has_active_enterprise($conn, $eid)) {
            $verified_unlock = true;
        }
    }
}

if ($conn && $driver_id > 0) {
    $res = @mysqli_query($conn, "SELECT id, full_name, phone, email, driver_type FROM drivers WHERE id=$driver_id LIMIT 1");
    if ($res) $driver = mysqli_fetch_assoc($res);
}

// Employer session for checks
$eid_logged = employer_logged_in() ? (int)$_SESSION['employer_id'] : 0;

// Handle Paystack payment initiation
$paystack_error = '';
if (isset($_POST['pay_with_paystack']) && $amount > 0) {
    $employer_name = trim($_POST['employer_name'] ?? ($_SESSION['employer_company'] ?? 'Employer'));
    $employer_email = trim($_POST['employer_email'] ?? ($_SESSION['employer_email'] ?? ''));
    $employer_phone = trim($_POST['employer_phone'] ?? '');

    if (empty($employer_email)) {
        $paystack_error = 'Please provide your email address.';
    } elseif (!filter_var($employer_email, FILTER_VALIDATE_EMAIL)) {
        $paystack_error = 'Please provide a valid email address.';
    } elseif (!paystack_enabled()) {
        $paystack_error = 'Payment gateway is not configured. Please contact support.';
    } else {
        $pay_type = ($type === 'verified_plus') ? 'verified_plus' : 'unlock';
        $ref = 'SH' . time() . rand(100, 999);

        // Create pending record
        if ($conn && $driver_id > 0) {
            if ($eid_logged) {
                $stmt = mysqli_prepare($conn, "INSERT INTO contact_unlocks (driver_id, employer_id, employer_name, employer_email, employer_phone, amount, payment_type, payment_status, payment_ref) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?)");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "iisssdss", $driver_id, $eid_logged, $employer_name, $employer_email, $employer_phone, $amount, $pay_type, $ref);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
            } else {
                $stmt = mysqli_prepare($conn, "INSERT INTO contact_unlocks (driver_id, employer_name, employer_email, employer_phone, amount, payment_type, payment_status, payment_ref) VALUES (?,?,?,?,?,?,'pending',?)");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "isssdss", $driver_id, $employer_name, $employer_email, $employer_phone, $amount, $pay_type, $ref);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
            }
        }

        // Build callback URL
        $callback_url = BASE_URL . '/paystack-callback.php?ref=' . urlencode($ref) . '&type=' . urlencode($type) . '&driver_id=' . $driver_id;

        // Initialize Paystack
        $metadata = [
            'driver_id' => $driver_id,
            'type' => $pay_type,
            'employer_name' => $employer_name,
        ];
        $result = paystack_initialize($employer_email, $amount, $ref, $callback_url, $metadata);

        if ($result && !empty($result['authorization_url'])) {
            header('Location: ' . $result['authorization_url']);
            exit;
        } else {
            $paystack_error = 'Could not initialize payment. Please try again or contact support.';
        }
    }
}

// Handle simulate payment — DEVELOPMENT MODE ONLY
if ($simulate && $amount > 0 && is_dev_payment_mode()) {
    $employer_name = trim($_POST['employer_name'] ?? ($_SESSION['employer_company'] ?? 'Employer'));
    $employer_email = trim($_POST['employer_email'] ?? ($_SESSION['employer_email'] ?? ''));
    $employer_phone = trim($_POST['employer_phone'] ?? '');
    $outcome = $_POST['simulate_outcome'] ?? 'success';
    if (!in_array($outcome, ['success','failed','cancelled'], true)) $outcome = 'success';
    $ref = 'SH' . time() . rand(100, 999);
    $pay_type = ($type === 'verified_plus') ? 'verified_plus' : 'unlock';

    if ($conn && $driver_id > 0) {
        if ($eid_logged) {
            $stmt = mysqli_prepare($conn, "INSERT INTO contact_unlocks (driver_id, employer_id, employer_name, employer_email, employer_phone, amount, payment_type, payment_status, payment_ref) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?)");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "iisssdss", $driver_id, $eid_logged, $employer_name, $employer_email, $employer_phone, $amount, $pay_type, $ref);
                mysqli_stmt_execute($stmt);
                $unlock_id = mysqli_insert_id($conn);
                mysqli_stmt_close($stmt);
            }
        } else {
            $stmt = mysqli_prepare($conn, "INSERT INTO contact_unlocks (driver_id, employer_name, employer_email, employer_phone, amount, payment_type, payment_status, payment_ref) VALUES (?,?,?,?,?,?,'pending',?)");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "isssdss", $driver_id, $employer_name, $employer_email, $employer_phone, $amount, $pay_type, $ref);
                mysqli_stmt_execute($stmt);
                $unlock_id = mysqli_insert_id($conn);
                mysqli_stmt_close($stmt);
            }
        }
        if ($unlock_id > 0) {
            if ($outcome === 'success') {
                @mysqli_query($conn, "UPDATE contact_unlocks SET payment_status='paid' WHERE id=$unlock_id");
                @mysqli_query($conn, "UPDATE contact_unlocks SET payment_status='unlocked' WHERE id=$unlock_id");
            } else {
                $st = ($outcome === 'failed') ? 'failed' : 'cancelled';
                @mysqli_query($conn, "UPDATE contact_unlocks SET payment_status='$st' WHERE id=$unlock_id");
            }

            if ($outcome === 'success' && $pay_type === 'unlock') {
                @mysqli_query($conn, "UPDATE drivers SET unlock_count = unlock_count + 1 WHERE id=$driver_id");
                $res = @mysqli_query($conn, "SELECT phone, email, full_name FROM drivers WHERE id=$driver_id LIMIT 1");
                if ($res) $driver = array_merge($driver ?: [], mysqli_fetch_assoc($res) ?: []);
                if ($employer_email) {
                    send_email($employer_email, 'SpringHire — Contact Unlocked', email_template('Contact Unlocked',
                        '<p>Hi ' . sanitize($employer_name) . ',</p>
                        <p>Contact unlocked for <strong>' . sanitize($driver['full_name'] ?? 'Driver') . '</strong>.</p>
                        <p><strong>Phone:</strong> ' . sanitize($driver['phone'] ?? '') . '<br><strong>Email:</strong> ' . sanitize($driver['email'] ?? '') . '</p>
                        <p>Ref: ' . $ref . ' • Status: Unlocked (Simulated)</p>'));
                }
                // Notify driver
                if (!empty($driver['email']) && $eid_logged) {
                    $emp_res = @mysqli_query($conn, "SELECT company_name, contact_person FROM employers WHERE id=$eid_logged LIMIT 1");
                    if ($emp_res && $emp = mysqli_fetch_assoc($emp_res)) {
                        send_driver_unlock_notification($driver['email'], $driver['full_name'] ?? 'Driver', $emp['contact_person'] ?? $employer_name, $emp['company_name'] ?? 'Employer');
                    }
                }
                notify_admin('New Unlock Request' . ($amount == 0 ? ' (Free)' : ' (Simulated)'), '<p>' . sanitize($employer_name) . ' unlocked driver #' . $driver_id . ' — ₦' . number_format($amount) . '</p>');
            } elseif ($outcome === 'success' && $pay_type === 'verified_plus') {
                // Apply Verified+ benefits and store a clean payment record for the driver history
                $expires = date('Y-m-d H:i:s', strtotime('+30 days'));
                @mysqli_query($conn, "UPDATE drivers SET verified_plus=1, featured=1, featured_expires='$expires' WHERE id=$driver_id");
                @mysqli_query($conn, "INSERT INTO driver_payments (driver_id, plan, amount, payment_status, payment_ref) VALUES (" . (int)$driver_id . ", 'verified_plus', " . (float)$amount . ", 'paid', '" . mysqli_real_escape_string($conn, $ref) . "')");
                notify_admin('New Verified+ Upgrade (Simulated)', '<p>Driver #' . $driver_id . ' upgraded to Verified+ — ₦' . number_format($amount) . '</p>');
                if ($employer_email) {
                    send_email($employer_email, 'Verified+ Upgraded', email_template('Verified+ active', '<p>Driver #' . $driver_id . ' is now Verified+.</p>'));
                }
            } else {
                // Failed or cancelled — record the attempt in driver_payments for history visibility
                $st = $outcome;
                @mysqli_query($conn, "INSERT INTO driver_payments (driver_id, plan, amount, payment_status, payment_ref) VALUES (" . (int)$driver_id . ", 'verified_plus', " . (float)$amount . ", '$st', '" . mysqli_real_escape_string($conn, $ref) . "')");
                notify_admin('Driver Payment ' . ucfirst($outcome) . ' (Simulated)', '<p>Driver #' . $driver_id . ' payment ' . $outcome . ' — ₦' . number_format($amount) . ' — Ref: ' . sanitize($ref) . '</p>');
            }
        }
    }

    if ($pay_type === 'unlock' && $eid_logged && $outcome === 'success') {
        unset($_SESSION['unlock_intent_driver_id']);
    }

    if ($outcome === 'success') {
        if ($type === 'unlock' && $driver_id) {
            header('Location: driver-profile.php?id=' . (int)$driver_id . '&unlock=success');
        } elseif ($type === 'verified_plus') {
            header('Location: driver-dashboard.php?payment=success');
        } else {
            header('Location: employer-dashboard.php?payment=success');
        }
    } else {
        header('Location: payment.php?type=' . urlencode($type) . '&driver_id=' . $driver_id . '&success=0&status=' . $outcome . '&ref=' . urlencode($ref));
    }
    exit;
}
?>

<section class="section">
  <div class="container">
    <div class="form-wrap" style="max-width:520px">
      <?php if ($success && $verified_unlock): ?>
        <script>if (window.fbq) { fbq('track', 'Purchase', {value: <?php echo (float)$amount; ?>, currency: 'NGN'}, {eventID: '<?php echo preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$ref); ?>'}); }</script>
        <div class="form-card text-center" style="padding:40px 28px" data-aos="fade-up">
          <div style="width:72px;height:72px;border-radius:50%;background:var(--success-light);color:var(--success);display:grid;place-items:center;margin:0 auto 18px;font-size:28px"><i class="fa-solid fa-check"></i></div>
          <h2 style="margin-bottom:10px">Payment Successful!</h2>
          <?php if ($type === 'unlock' && $driver): ?>
            <p style="color:var(--gray-600);margin-bottom:20px">Contact details for <strong><?php echo sanitize(get_first_name($driver['full_name'])); ?></strong> are now unlocked.</p>
            <div style="background:var(--gray-50);border:1px solid var(--gray-100);border-radius:14px;padding:20px;text-align:left;margin-bottom:20px">
              <div style="margin-bottom:12px">
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-500)">Phone</div>
                <div style="font-size:18px;font-weight:800"><a href="tel:<?php echo sanitize($driver['phone'] ?? ''); ?>" style="color:var(--primary)"><?php echo sanitize($driver['phone'] ?? '—'); ?></a></div>
              </div>
              <div>
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-500)">Email</div>
                <div style="font-size:16px;font-weight:700"><a href="mailto:<?php echo sanitize($driver['email'] ?? ''); ?>" style="color:var(--primary)"><?php echo sanitize($driver['email'] ?? '—'); ?></a></div>
              </div>
              <?php if ($ref): ?><div style="margin-top:12px;font-size:11px;color:var(--gray-400)">Ref: <?php echo sanitize($ref); ?></div><?php endif; ?>
              <?php
                $wa_success = !empty($driver['whatsapp']) ? $driver['whatsapp'] : ($driver['phone'] ?? '');
                if (!empty($wa_success)):
              ?>
              <a href="<?php echo whatsapp_chat($wa_success, 'Hello, I found you on SpringHire and would like to discuss a driving opportunity.'); ?>" target="_blank" rel="noopener" class="btn btn-primary btn-block" style="margin-top:12px;background:#25D366;border-color:#25D366"><i class="fa-brands fa-whatsapp"></i> Chat on WhatsApp</a>
              <?php endif; ?>
            </div>
            <p style="font-size:13px;color:var(--gray-500);margin-bottom:16px">Contact the driver directly to arrange an interview or hire.</p>
          <?php else: ?>
            <p style="color:var(--gray-600);margin-bottom:20px">Your Verified+ upgrade is active. Higher ranking and badge applied.</p>
          <?php endif; ?>
          <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
            <a href="find-drivers.php" class="btn btn-dark">Browse More Drivers</a>
            <?php if ($driver_id): ?><a href="driver-profile.php?id=<?php echo $driver_id; ?>" class="btn btn-white">View Profile</a><?php endif; ?>
          </div>
        </div>
      <?php elseif ($success && !$verified_unlock): ?>
        <div class="form-card text-center" style="padding:40px 28px" data-aos="fade-up">
          <div style="width:72px;height:72px;border-radius:50%;background:var(--gray-100);color:var(--gray-500);display:grid;place-items:center;margin:0 auto 18px;font-size:28px"><i class="fa-solid fa-lock"></i></div>
          <h2 style="margin-bottom:10px">Access Denied</h2>
          <p style="color:var(--gray-600);margin-bottom:20px">This unlock is not associated with your account. Please unlock drivers from your dashboard.</p>
          <a href="employer-dashboard.php" class="btn btn-dark">Go to Dashboard</a>
        </div>
      <?php elseif (!$success && in_array($status, ['failed','cancelled'], true)): ?>
        <?php
          $is_failed = $status === 'failed';
          $icon = $is_failed ? 'fa-circle-xmark' : 'fa-ban';
          $color = $is_failed ? '#FEE2E2' : 'var(--gray-100)';
          $ic = $is_failed ? '#991B1B' : 'var(--gray-500)';
          $heading = $is_failed ? 'Payment Failed' : 'Payment Cancelled';
          $msg = $is_failed
            ? 'We could not process your payment. No money was charged. Please try again or use a different payment method.'
            : 'You cancelled the payment. No money was charged. You can try again whenever you are ready.';
        ?>
        <div class="form-card text-center" style="padding:40px 28px" data-aos="fade-up">
          <div style="width:72px;height:72px;border-radius:50%;background:<?php echo $color; ?>;color:<?php echo $ic; ?>;display:grid;place-items:center;margin:0 auto 18px;font-size:28px"><i class="fa-solid <?php echo $icon; ?>"></i></div>
          <h2 style="margin-bottom:10px"><?php echo $heading; ?></h2>
          <p style="color:var(--gray-600);margin-bottom:20px"><?php echo $msg; ?></p>
          <?php if (!empty($ref)): ?><p style="font-size:12px;color:var(--gray-400);margin-bottom:14px">Reference: <?php echo sanitize($ref); ?></p><?php endif; ?>
          <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
            <a href="<?php echo $driver_id ? 'payment.php?type=' . urlencode($type) . '&driver_id=' . (int)$driver_id : 'payment.php?type=' . urlencode($type); ?>" class="btn btn-primary"><i class="fa-solid fa-rotate"></i> Try Again</a>
            <a href="<?php echo $driver_id ? 'driver-profile.php?id=' . (int)$driver_id : 'find-drivers.php'; ?>" class="btn btn-white">Back</a>
          </div>
        </div>
      <?php else: ?>
        <div class="form-card" style="padding:28px" data-aos="fade-up">
          <div style="text-align:center;margin-bottom:20px">
            <span class="kicker"><i class="fa-solid fa-credit-card"></i> Payment</span>
            <h2 style="margin:10px 0 6px"><?php echo sanitize($title); ?></h2>
            <?php if ($driver): ?>
            <p style="color:var(--gray-600);font-size:14px"><?php echo sanitize(get_first_name($driver['full_name'])); ?> • <?php echo sanitize($driver['driver_type'] ?? ''); ?></p>
            <?php endif; ?>
          </div>

          <div style="background:var(--primary-soft);border:1px solid #C7D2FE;border-radius:14px;padding:18px;text-align:center;margin-bottom:20px">
            <div style="font-size:32px;font-weight:800;color:var(--dark)">₦<?php echo number_format($amount); ?></div>
            <div style="font-size:13px;color:var(--gray-400);text-decoration:line-through">₦<?php echo number_format($normal); ?></div>
            <div style="font-size:12px;color:var(--success);font-weight:600;margin-top:4px">Launch Price — Save ₦<?php echo number_format($normal - $amount); ?></div>
          </div>

          <?php if ($type === 'unlock'): ?>
          <ul style="font-size:13px;color:var(--gray-700);list-style:none;display:grid;gap:8px;margin-bottom:20px">
            <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Full phone number revealed</li>
            <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Email address revealed</li>
            <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Hire directly — no middleman</li>
          </ul>
          <?php else: ?>
          <ul style="font-size:13px;color:var(--gray-700);list-style:none;display:grid;gap:8px;margin-bottom:20px">
            <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Verified+ badge on profile</li>
            <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Higher search ranking</li>
            <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Featured profile placement</li>
            <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Priority visibility</li>
          </ul>
          <?php endif; ?>

          <?php if ($paystack_error): ?>
          <div class="alert alert-danger" style="margin-bottom:16px;font-size:13px"><?php echo sanitize($paystack_error); ?></div>
          <?php endif; ?>

          <?php if ($amount > 0): ?>
          <form method="POST">
            <?php
            // Pre-fill payer details based on payment type
            if ($type === 'verified_plus') {
                $payer_name = $_SESSION['driver_name'] ?? '';
                $payer_email = $_SESSION['driver_email'] ?? '';
                $payer_phone = $_SESSION['driver_phone'] ?? '';
                $name_label = 'Driver Name *';
                $email_label = 'Driver Email *';
                $phone_label = 'Driver Phone';
                $name_placeholder = 'Your full name';
                $email_placeholder = 'you@example.com';
            } else {
                $payer_name = $_SESSION['employer_company'] ?? $_SESSION['employer_name'] ?? '';
                $payer_email = $_SESSION['employer_email'] ?? '';
                $payer_phone = $_SESSION['employer_phone'] ?? '';
                $name_label = 'Your Name *';
                $email_label = 'Your Email *';
                $phone_label = 'Your Phone';
                $name_placeholder = 'Company or full name';
                $email_placeholder = 'you@company.ng';
            }
            ?>
            <div class="form-group">
              <label><?php echo sanitize($name_label); ?></label>
              <input type="text" name="employer_name" class="input" required placeholder="<?php echo sanitize($name_placeholder); ?>" value="<?php echo sanitize($payer_name); ?>">
            </div>
            <div class="form-group">
              <label><?php echo sanitize($email_label); ?></label>
              <input type="email" name="employer_email" class="input" required placeholder="<?php echo sanitize($email_placeholder); ?>" value="<?php echo sanitize($payer_email); ?>">
            </div>
            <div class="form-group">
              <label><?php echo sanitize($phone_label); ?></label>
              <input type="tel" name="employer_phone" class="input" placeholder="080..." value="<?php echo sanitize($payer_phone); ?>">
            </div>

            <?php if (paystack_enabled()): ?>
            <button type="submit" name="pay_with_paystack" class="btn btn-primary btn-block btn-lg" style="margin-bottom:10px">
              <i class="fa-solid fa-lock"></i> Pay with Paystack — ₦<?php echo number_format($amount); ?>
            </button>
            <?php elseif (is_dev_payment_mode()): ?>
              <div class="alert alert-warning" style="font-size:12px;margin-bottom:14px">
                <i class="fa-solid fa-flask"></i> <strong>Development Mode</strong> — Payment simulation only. No real charges.
              </div>
              <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin-bottom:10px">
                <button type="submit" name="simulate_pay" value="Simulate Successful Payment" onclick="this.form.simulate_outcome.value='success'" class="btn btn-success btn-block">
                  <i class="fa-solid fa-circle-check"></i> Simulate Success
                </button>
                <button type="submit" name="simulate_pay" value="Simulate Failed Payment" onclick="this.form.simulate_outcome.value='failed'" class="btn btn-danger btn-block">
                  <i class="fa-solid fa-circle-xmark"></i> Simulate Failed
                </button>
                <button type="submit" name="simulate_pay" value="Simulate Cancelled Payment" onclick="this.form.simulate_outcome.value='cancelled'" class="btn btn-dark btn-block">
                  <i class="fa-solid fa-ban"></i> Simulate Cancelled
                </button>
              </div>
              <input type="hidden" name="simulate_outcome" value="success">
            <?php else: ?>
              <div class="alert alert-error" style="font-size:13px;margin-bottom:16px">
                <i class="fa-solid fa-circle-exclamation"></i> <strong>Payments temporarily unavailable.</strong> Please contact support or try again later.
              </div>
              <a href="contact.php" class="btn btn-dark btn-block">Contact Support</a>
            <?php endif; ?>
          </form>
          <?php else: ?>
          <div class="alert alert-error" style="font-size:13px;margin-bottom:16px">
            <i class="fa-solid fa-circle-exclamation"></i> <strong>Payment required.</strong> Please select a plan to unlock this driver.
          </div>
          <a href="employer-unlock.php?driver_id=<?php echo (int)$driver_id; ?>" class="btn btn-dark btn-block">Back to Plans</a>
          <?php endif; ?>

          <div style="text-align:center;margin-top:14px">
            <a href="<?php echo $driver_id ? 'driver-profile.php?id='.$driver_id : 'find-drivers.php'; ?>" class="small" style="color:var(--gray-500)"><i class="fa-solid fa-arrow-left"></i> Cancel</a>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
