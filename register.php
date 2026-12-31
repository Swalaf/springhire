<?php
if (session_status() === PHP_SESSION_NONE) session_start();

$page_title = 'Register as Driver';
$page_desc = 'Register free as a verified driver on SpringHire. Complete SpringTrust assessment and get hired across Nigeria.';

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/google-auth.php';
require_once __DIR__ . '/includes/onboarding.php';

/*
 * Driver sign-up in two parts:
 *   1. Quick account (not logged in): name, email, phone, password (or Google). The account
 *      is created straight away, so a driver who stops later is not lost.
 *   2. Finish profile (logged in, drivers.onboarding_step 1..4): one step per page, each
 *      saved as soon as the driver presses Next, so they can stop and come back.
 */

$success = false;
$error_msg = '';
$driver_id = 0;
$step_errors = [];
$quick_errors = [];
$quick = ['full_name' => '', 'email' => '', 'phone' => ''];

ob_remember_source();
$google_signup = google_signup_pending('driver');
if ($google_signup) {
    $quick['full_name'] = $google_signup['name'];
    $quick['email'] = $google_signup['email'];
}

$me = driver_logged_in() ? ob_driver($conn, (int)$_SESSION['driver_id']) : null;
$mode = 'quick';
if ($me) {
    if ((int)($me['onboarding_step'] ?? 0) === 0) {
        header('Location: driver-dashboard.php');
        exit;
    }
    $mode = 'finish';
}

// ---------- Part 1: quick account ----------
if ($mode === 'quick' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['quick_signup'])) {
    $quick['full_name'] = trim($_POST['full_name'] ?? '');
    $quick['email'] = trim($_POST['email'] ?? '');
    $quick['phone'] = trim($_POST['phone'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if (strlen($quick['full_name']) < 2) $quick_errors['full_name'] = 'Please enter your full name.';
    if (!filter_var($quick['email'], FILTER_VALIDATE_EMAIL)) {
        $quick_errors['email'] = 'Please enter a valid email address (e.g. you@example.com).';
    } elseif ($conn && email_exists($conn, $quick['email'], 'drivers')) {
        $quick_errors['email'] = 'An account with this email already exists. Please log in instead.';
    }
    if (!validate_ng_phone($quick['phone'])) {
        $quick_errors['phone'] = 'Please enter a valid Nigerian phone number (e.g. 08012345678).';
    } elseif ($conn && phone_exists($conn, $quick['phone'], 'drivers')) {
        $quick_errors['phone'] = 'An account with this phone number already exists. Please log in instead.';
    }
    if (($pw_err = validate_password_strength($password)) !== '') $quick_errors['password'] = $pw_err;

    if (!$quick_errors && $conn) {
        $phone = normalize_ng_phone($quick['phone']) ?: $quick['phone'];
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($conn, "INSERT INTO drivers (full_name, email, phone, whatsapp, password, state, lga, status, onboarding_step, email_verified)
                                       VALUES (?,?,?,?,?,'','','pending',1,1)");
        mysqli_stmt_bind_param($stmt, 'sssss', $quick['full_name'], $quick['email'], $phone, $phone, $hash);
        if (mysqli_stmt_execute($stmt)) {
            $driver_id = (int)mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
            google_link_new_account($conn, 'driver', $driver_id, $quick['email']);
            update_profile_completion($conn, $driver_id);
            session_regenerate_id(true);
            $_SESSION['driver_id'] = $driver_id;
            $_SESSION['driver_name'] = $quick['full_name'];
            $_SESSION['driver_email'] = $quick['email'];
            $_SESSION['driver_phone'] = $phone;
            $_SESSION['fb_event'] = 'Lead';
            ob_track($conn, 'account_created', 0, $driver_id);
            // Admin sees new sign-ups straight away, so drivers who stop early can be followed up.
            send_notification($conn, 0, 'admin', 'new_driver', 'New driver sign-up: ' . $quick['full_name'],
                $quick['full_name'] . ' created an account (' . $phone . '). Profile not finished yet.', 'admin/drivers.php?view=' . $driver_id);
            audit_log($conn, 'driver_signup_started', $quick['full_name'] . ' (' . $phone . ')');
            header('Location: register.php');
            exit;
        }
        mysqli_stmt_close($stmt);
        $error_msg = 'We could not create your account. Please try again.';
    } elseif (!$conn) {
        $error_msg = 'Service temporarily unavailable. Please try again later.';
    }
}

// ---------- Part 2: finish profile, one saved step at a time ----------
$current_step = 1;
$draft = [];
if ($mode === 'finish') {
    $driver_id = (int)$me['id'];
    $next_needed = max(1, min(4, (int)$me['onboarding_step']));
    // Drivers may go back to an earlier step, but not skip ahead of what they have done.
    $current_step = (int)($_GET['step'] ?? $_POST['current_step'] ?? $next_needed);
    $current_step = max(1, min($next_needed, $current_step));

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_step'])) {
        $step_errors[$current_step] = validate_registration_step($current_step, $_POST, $_FILES, $conn, $me);
        if (empty($step_errors[$current_step])) {
            if (save_onboarding_step($conn, $me, $current_step, $_POST)) {
                ob_track($conn, 'step_saved', $current_step, $driver_id);
                if ($current_step === 4) {
                    finish_onboarding($conn, $driver_id);
                    ob_track($conn, 'completed', 0, $driver_id);
                    $_SESSION['fb_event'] = 'CompleteRegistration';
                    $_SESSION['onboarding_done'] = 1;
                    header('Location: driver-dashboard.php');
                    exit;
                }
                header('Location: register.php?step=' . ($current_step + 1));
                exit;
            }
            if ($error_msg === '') $error_msg = 'We could not save this step. Please try again.';
        }
        $me = ob_driver($conn, $driver_id);
    }
    // Prefill every step from what is already saved.
    $draft = $me;
    $answers = json_decode((string)($me['assessment_answers'] ?? ''), true);
    if (is_array($answers)) $draft = array_merge($draft, $answers);
    if (!empty($step_errors[$current_step])) $draft = array_merge($draft, $_POST);
    ob_track($conn, 'step_view', $current_step, $driver_id);
} else {
    ob_track($conn, 'signup_view');
}

/**
 * Validate one step of the finish-profile flow.
 * Returns array of field => error message.
 */
function validate_registration_step($step, $post, $files, $conn, $me = []) {
    $errors = [];

    if ($step === 1) {
        $whatsapp = trim($post['whatsapp'] ?? '');
        if ($whatsapp === '') {
            $errors['whatsapp'] = 'WhatsApp number is required.';
        } elseif (!validate_ng_phone($whatsapp)) {
            $errors['whatsapp'] = 'Please enter a valid WhatsApp number (e.g. 08012345678).';
        }
        if (($post['dob'] ?? '') === '') $errors['dob'] = 'Date of birth is required.';
        if (($post['gender'] ?? '') === '') $errors['gender'] = 'Please select your gender.';
        if (($post['driver_type'] ?? '') === '') $errors['driver_type'] = 'Please select a driver type.';
        $emergency_contact = trim($post['emergency_contact'] ?? '');
        if ($emergency_contact === '') {
            $errors['emergency_contact'] = 'Emergency contact is required. Please provide name and phone number.';
        } elseif (strlen($emergency_contact) < 7) {
            $errors['emergency_contact'] = 'Emergency contact seems too short. Please include name and phone number.';
        }

    } elseif ($step === 2) {
        if ((int)($post['state_id'] ?? 0) === 0) $errors['state_id'] = 'Please select your state.';
        if ((int)($post['lga_id'] ?? 0) === 0) $errors['lga_id'] = 'Please select your LGA.';
        if (($post['employment_preference'] ?? '') === '') $errors['employment_preference'] = 'Please select your employment preference.';
        $nin = trim($post['nin'] ?? '');
        if ($nin === '') {
            $errors['nin'] = 'NIN (National Identification Number) is required.';
        } elseif (!preg_match('/^\d{11}$/', $nin)) {
            $errors['nin'] = 'NIN must be exactly 11 digits. Please enter a valid NIN.';
        }

    } elseif ($step === 3) {
        // A document already saved does not have to be uploaded again. Utility bill is optional.
        $docs = [
            'passport_photo'  => ['Passport photo', true],
            'drivers_licence' => ["Driver's licence", true],
            'selfie'          => ['Selfie with licence', true],
            'utility_bill'    => ['Utility bill', false],
        ];
        foreach ($docs as $field => [$label, $required]) {
            $f = $files[$field] ?? null;
            $sent = $f && $f['error'] !== 4 && $f['size'] > 0;
            if (!$sent) {
                if ($required && empty($me[$field])) $errors[$field] = $label . ' is required.';
                continue;
            }
            if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > 5 * 1024 * 1024) {
                $errors[$field] = $label . ' must be under 5MB.';
            } elseif ($f['error'] !== 0) {
                $errors[$field] = 'Error uploading ' . strtolower($label) . '. Please try again.';
            }
        }

    } elseif ($step === 4) {
        for ($i = 1; $i <= 10; $i++) {
            if (($post['q' . $i] ?? '') === '') $errors['q' . $i] = 'Please answer question ' . $i . '.';
        }
    }

    return $errors;
}

/** Save one validated step to the driver's row and move onboarding_step forward. */
function save_onboarding_step($conn, array $me, int $step, array $post): bool {
    if (!$conn) return false;
    $id = (int)$me['id'];
    $next = max((int)$me['onboarding_step'], $step + 1);
    if ($step === 4) $next = 4; // finish_onboarding() sets it to 0
    $ok = false;

    if ($step === 1) {
        $whatsapp = normalize_ng_phone(trim($post['whatsapp'] ?? '')) ?: trim($post['whatsapp'] ?? '');
        $gender = in_array($post['gender'] ?? '', ['Male', 'Female', 'Other'], true) ? $post['gender'] : 'Other';
        $driver_type = trim($post['driver_type'] ?? '');
        $dob = $post['dob'] ?? null;
        $ec = trim($post['emergency_contact'] ?? '');
        $stmt = mysqli_prepare($conn, "UPDATE drivers SET whatsapp=?, dob=?, gender=?, driver_type=?, emergency_contact=?, onboarding_step=? WHERE id=?");
        mysqli_stmt_bind_param($stmt, 'sssssii', $whatsapp, $dob, $gender, $driver_type, $ec, $next, $id);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

    } elseif ($step === 2) {
        $state = trim($post['state'] ?? '');
        $lga = trim($post['lga'] ?? '');
        $state_id = (int)($post['state_id'] ?? 0);
        $lga_id = (int)($post['lga_id'] ?? 0);
        // Fill the text names from the IDs if the browser did not send them.
        if ($state === '' && $state_id > 0) {
            $r = @mysqli_query($conn, "SELECT name FROM states WHERE id=$state_id LIMIT 1");
            if ($r && ($row = mysqli_fetch_assoc($r))) $state = $row['name'];
        }
        if ($lga === '' && $lga_id > 0) {
            $r = @mysqli_query($conn, "SELECT name FROM lgas WHERE id=$lga_id LIMIT 1");
            if ($r && ($row = mysqli_fetch_assoc($r))) $lga = $row['name'];
        }
        $pw_state_id = (int)($post['preferred_work_state_id'] ?? 0);
        $pw_lga_id = (int)($post['preferred_work_lga_id'] ?? 0);
        $pw_state = trim($post['preferred_work_state'] ?? '') ?: $state;
        $pw_lga = trim($post['preferred_work_lga'] ?? '') ?: $lga;
        $country_id = (int)($post['country_id'] ?? 0);
        $years = (int)($post['years_experience'] ?? 0);
        $salary = ($post['salary_expectation'] ?? '') !== '' ? (float)$post['salary_expectation'] : 0;
        $pref = in_array($post['employment_preference'] ?? '', ['Salary', 'Remittance', 'Either'], true) ? $post['employment_preference'] : 'Either';
        $license = trim($post['license_class'] ?? '');
        $nin = trim($post['nin'] ?? '');
        $avail = isset($post['available_immediately']) ? 1 : 0;
        $manual = isset($post['can_ride_manual']) ? 1 : 0;
        $auto = isset($post['can_ride_automatic']) ? 1 : 0;
        $relocate = isset($post['willing_to_relocate']) ? 1 : 0;
        $stmt = mysqli_prepare($conn, "UPDATE drivers SET state=?, lga=?, country_id=?, state_id=?, lga_id=?, preferred_work_state=?, preferred_work_lga=?,
            preferred_work_state_id=?, preferred_work_lga_id=?, years_experience=?, salary_expectation=?, employment_preference=?, license_class=?, nin=?,
            available_immediately=?, can_ride_manual=?, can_ride_automatic=?, willing_to_relocate=?, onboarding_step=? WHERE id=?");
        mysqli_stmt_bind_param($stmt, 'ssiiissiiidsssiiiiii', $state, $lga, $country_id, $state_id, $lga_id, $pw_state, $pw_lga,
            $pw_state_id, $pw_lga_id, $years, $salary, $pref, $license, $nin, $avail, $manual, $auto, $relocate, $next, $id);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

    } elseif ($step === 3) {
        $folders = ['passport_photo' => 'passport', 'drivers_licence' => 'licence', 'utility_bill' => 'utility', 'selfie' => 'selfie'];
        $sets = [];
        $vals = [];
        foreach ($folders as $field => $folder) {
            if (empty($_FILES[$field]) || $_FILES[$field]['error'] === 4) continue;
            $path = handle_upload($field, $folder);
            if (!$path) { $GLOBALS['error_msg'] = 'That file type is not accepted. Please upload a JPG, PNG, WEBP or PDF under 5MB.'; return false; }
            $sets[] = "$field=?";
            $vals[] = $path;
        }
        $sets[] = 'onboarding_step=?';
        $vals[] = $next;
        $vals[] = $id;
        $stmt = mysqli_prepare($conn, 'UPDATE drivers SET ' . implode(', ', $sets) . ' WHERE id=?');
        $types = str_repeat('s', count($vals) - 2) . 'ii';
        mysqli_stmt_bind_param($stmt, $types, ...$vals);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

    } elseif ($step === 4) {
        $answers = [];
        for ($i = 1; $i <= 10; $i++) $answers['q' . $i] = in_array($post['q' . $i] ?? '', ['a', 'b', 'c', 'd'], true) ? $post['q' . $i] : 'a';
        $score = calculate_springscore($answers);
        $exp = calculate_experience_score((int)($me['years_experience'] ?? 0));
        $overall = (int)round(($score['overall'] * 0.9) + ($exp * 0.1));
        $json = json_encode($answers);
        $stmt = mysqli_prepare($conn, "UPDATE drivers SET assessment_answers=?, overall_score=?, integrity_score=?, reliability_score=?, professionalism_score=?,
            customer_care_score=?, financial_score=?, responsibility_score=?, experience_score=?, risk_level=?, recommendation=? WHERE id=?");
        mysqli_stmt_bind_param($stmt, 'siiiiiiiissi', $json, $overall, $score['integrity'], $score['reliability'], $score['professionalism'],
            $score['customer_care'], $score['financial'], $score['responsibility'], $exp, $score['risk'], $score['recommendation'], $id);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    if ($ok) update_profile_completion($conn, $id);
    return (bool)$ok;
}

/** Last step done: mark onboarding finished and send the usual registration messages. */
function finish_onboarding($conn, int $id): void {
    @mysqli_query($conn, "UPDATE drivers SET onboarding_step=0 WHERE id=" . $id);
    update_profile_completion($conn, $id);
    $d = ob_driver($conn, $id);
    if (!$d) return;
    $body = email_template('Registration Received',
        '<p>Hi ' . sanitize($d['full_name']) . ',</p>
        <p>Your SpringHire driver registration has been received. We will review your documents and SpringTrust™ assessment within 24–48 hours.</p>
        <p>You will appear in employer search once approved and profile is 80%+ complete.</p>
        <p><strong>Optional:</strong> Upgrade to Verified+ for higher ranking (₦' . number_format(VERIFIED_PLUS_PRICE) . ' launch price).</p>');
    send_email($d['email'], 'SpringHire — Registration Received', $body);
    notify_admin('New Driver Registration: ' . $d['full_name'], '<p>' . sanitize($d['full_name']) . ' (' . sanitize($d['driver_type']) . ') registered from ' . sanitize($d['state']) . '.</p>');
    send_notification($conn, 0, 'admin', 'new_driver', 'Driver profile completed: ' . $d['full_name'], $d['full_name'] . ' (' . $d['driver_type'] . ') from ' . $d['state'] . ' is ready for review.', 'admin/drivers.php?view=' . $id);
    audit_log($conn, 'driver_registration', $d['full_name'] . ' (' . $d['driver_type'] . ') from ' . $d['state']);
}

require_once 'includes/header.php';
?>

<section class="section">
  <div class="container">
    <?php if ($success): ?>
      <div class="form-wrap" data-aos="fade-up">
        <div class="form-card text-center" style="padding:50px 28px">
          <div style="width:72px;height:72px;border-radius:50%;background:var(--success-light);color:var(--success);display:grid;place-items:center;margin:0 auto 18px;font-size:28px"><i class="fa-solid fa-check"></i></div>
          <h2 style="margin-bottom:10px">Registration Successful!</h2>
          <p style="color:var(--gray-600);margin-bottom:20px">Thank you, <?php echo sanitize($_POST['full_name'] ?? 'Driver'); ?>. Your account has been created. You can now log in to your dashboard.</p>
          <div style="background:var(--gray-50);border:1px solid var(--gray-100);border-radius:14px;padding:18px;display:inline-block;text-align:left;max-width:400px">
            <div style="font-size:12px;font-weight:700;letter-spacing:.08em;color:var(--gray-500);text-transform:uppercase;margin-bottom:8px">What happens next?</div>
            <ul style="font-size:13.5px;color:var(--gray-700);list-style:none;display:grid;gap:6px">
              <li><i class="fa-solid fa-circle-check" style="color:var(--success)"></i> Log in to your driver dashboard</li>
              <li><i class="fa-solid fa-circle-check" style="color:var(--success)"></i> Upload your documents for verification</li>
              <li><i class="fa-solid fa-circle-check" style="color:var(--success)"></i> Documents review (24–48hrs)</li>
              <li><i class="fa-solid fa-circle-check" style="color:var(--success)"></i> SpringTrust™ generated (hidden)</li>
              <li><i class="fa-solid fa-circle-check" style="color:var(--success)"></i> If approved, employers can find you</li>
            </ul>
          </div>
          <div style="margin-top:22px;padding:20px;background:var(--primary-soft);border:1px solid #C7D2FE;border-radius:14px;max-width:440px;margin-left:auto;margin-right:auto;text-align:left">
            <div style="font-weight:800;font-size:16px;margin-bottom:6px;text-align:center">Become SpringTrust Verified+</div>
            <ul style="font-size:13px;color:var(--gray-700);list-style:none;display:grid;gap:6px;margin-bottom:12px">
              <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Verified Badge</li>
              <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Higher Search Ranking</li>
              <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Featured Profile</li>
              <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Priority Visibility</li>
              <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Professional Verification Certificate</li>
            </ul>
            <div style="text-align:center;margin-bottom:12px">
              <span style="font-size:24px;font-weight:800">₦<?php echo number_format(VERIFIED_PLUS_PRICE); ?></span>
              <span style="text-decoration:line-through;color:var(--gray-400);margin-left:6px">₦<?php echo number_format(VERIFIED_PLUS_NORMAL); ?></span>
              <div style="font-size:11px;color:var(--success);font-weight:600">Launch Price</div>
            </div>
            <div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap">
              <a href="payment.php?type=verified_plus&driver_id=<?php echo (int)$driver_id; ?>" class="btn btn-primary btn-sm">Become Verified+</a>
              <a href="index.php" class="btn btn-white btn-sm">Skip for now</a>
            </div>
          </div>
          <div style="margin-top:18px">
            <a href="find-drivers.php" class="btn btn-dark">Browse Drivers</a>
          </div>
        </div>
      </div>
    <?php elseif ($mode === 'quick'): ?>
    <div class="section-head" data-aos="fade-up">
      <span class="kicker"><i class="fa-solid fa-user-plus"></i> Free Registration</span>
      <h2>Register as a Driver</h2>
      <p>Create your free account in 1 minute. Get hired across Nigeria.</p>
    </div>
    <?php if ($error_msg): ?><div class="form-wrap" style="max-width:460px"><div class="alert alert-error"><?php echo sanitize($error_msg); ?></div></div><?php endif; ?>
    <div class="form-wrap" style="max-width:460px" data-aos="fade-up">
      <div class="form-card" style="padding:28px">
        <?php if ($google_signup): ?>
          <div class="alert alert-info" style="font-size:13px;margin-bottom:16px">
            <i class="fa-brands fa-google"></i> Signed in with Google as <strong><?php echo sanitize($google_signup['email']); ?></strong>. Add your phone number and a password to create your account.
          </div>
        <?php else: ?>
          <?php echo google_button('driver', 'Sign up with Google'); ?>
          <?php echo google_divider(); ?>
        <?php endif; ?>
        <form method="POST" novalidate>
          <div class="form-group">
            <label>Full Name *</label>
            <input type="text" name="full_name" class="input" required autocomplete="name" placeholder="e.g. Tunde Adebayo" value="<?php echo sanitize($quick['full_name']); ?>">
            <?php if (!empty($quick_errors['full_name'])): ?><span class="field-error"><?php echo sanitize($quick_errors['full_name']); ?></span><?php endif; ?>
          </div>
          <div class="form-group">
            <label>Phone Number (WhatsApp) *</label>
            <input type="tel" name="phone" class="input" required autocomplete="tel" inputmode="tel" placeholder="080..." value="<?php echo sanitize($quick['phone']); ?>">
            <?php if (!empty($quick_errors['phone'])): ?><span class="field-error"><?php echo sanitize($quick_errors['phone']); ?></span><?php endif; ?>
          </div>
          <div class="form-group">
            <label>Email *</label>
            <input type="email" name="email" class="input" required autocomplete="email" placeholder="you@example.com" value="<?php echo sanitize($quick['email']); ?>">
            <?php if (!empty($quick_errors['email'])): ?><span class="field-error"><?php echo sanitize($quick_errors['email']); ?></span><?php endif; ?>
          </div>
          <div class="form-group">
            <label>Password *</label>
            <input type="password" name="password" class="input" required autocomplete="new-password" minlength="6" placeholder="Min 6 characters">
            <?php if (!empty($quick_errors['password'])): ?><span class="field-error"><?php echo sanitize($quick_errors['password']); ?></span><?php endif; ?>
          </div>
          <button type="submit" name="quick_signup" value="1" class="btn btn-primary btn-block btn-lg"><i class="fa-solid fa-user-plus"></i> Create Free Account</button>
        </form>
        <ul style="list-style:none;margin:18px 0 0;padding:0;display:grid;gap:6px;font-size:13px;color:var(--gray-600)">
          <li><i class="fa-solid fa-check" style="color:var(--success)"></i> 100% free for drivers and riders</li>
          <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Finish your profile at your own pace. Your progress is saved after every step.</li>
          <li><i class="fa-solid fa-lock" style="color:var(--gray-400)"></i> Your NIN and documents are only used to verify you. Employers never see them. <a href="privacy.php">Privacy</a></li>
        </ul>
        <p style="text-align:center;margin:16px 0 0;font-size:13px;color:var(--gray-500)">Already registered? <a href="driver-login.php" style="color:var(--primary);font-weight:600">Log in</a></p>
      </div>
    </div>
    <?php else: ?>
    <div class="section-head" data-aos="fade-up">
      <span class="kicker"><i class="fa-solid fa-user-check"></i> Step <?php echo (int)$current_step; ?> of 4</span>
      <h2>Finish your driver profile</h2>
      <p>Hi <?php echo sanitize(strtok((string)($me['full_name'] ?? ''), ' ')); ?>, your account is created. Each step is saved when you press Next, so you can stop and come back any time by logging in.</p>
    </div>

    <?php if ($error_msg): ?><div class="form-wrap"><div class="alert alert-error"><?php echo sanitize($error_msg); ?></div></div><?php endif; ?>
    <?php if (!$conn): ?><div class="form-wrap"><div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> Service temporarily unavailable. Please try again later.</div></div><?php endif; ?>

    <div class="form-wrap" data-aos="fade-up">
      <div class="progress-bar">
        <div class="progress-step <?php echo $current_step > 1 ? 'done' : ($current_step === 1 ? 'active' : ''); ?>"></div>
        <div class="progress-step <?php echo $current_step > 2 ? 'done' : ($current_step === 2 ? 'active' : ''); ?>"></div>
        <div class="progress-step <?php echo $current_step > 3 ? 'done' : ($current_step === 3 ? 'active' : ''); ?>"></div>
        <div class="progress-step <?php echo $current_step === 4 ? 'active' : ''; ?>"></div>
      </div>
      <div style="display:flex;justify-content:space-between;margin-bottom:20px;font-size:12px;color:var(--gray-500);font-weight:600">
        <span>Personal</span><span>Location & Job</span><span>Documents</span><span>SpringTrust™</span>
      </div>

      <form method="POST" enctype="multipart/form-data" class="form-card" id="registrationForm" data-server-steps="1">
        <input type="hidden" name="current_step" value="<?php echo (int)$current_step; ?>">

        <?php if ($current_step === 1): ?>
        <!-- Step 1 -->
        <div class="step active">
          <h3 style="margin-bottom:16px">Personal Information</h3>
          <?php if (isset($step_errors[1]) && !empty($step_errors[1])): ?>
            <div class="alert alert-error" style="margin-bottom:16px">
              <i class="fa-solid fa-circle-exclamation"></i> <strong>Please fix the following errors in Step 1:</strong>
              <ul style="margin:8px 0 0 16px;font-size:13px">
                <?php foreach ($step_errors[1] as $field => $msg): ?>
                  <li><?php echo sanitize($msg); ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>
          <div class="form-grid">
            <div class="form-group">
              <label>WhatsApp Number *</label>
              <input type="tel" name="whatsapp" class="input" required placeholder="080... or 23480..." value="<?php echo sanitize($draft['whatsapp'] ?? ($draft['phone'] ?? '')); ?>">
              <span class="help-text">Employers will click to chat you directly on WhatsApp after unlocking your contact.</span>
              <span class="field-error" data-field="whatsapp"></span>
            </div>
            <div class="form-group">
              <label>Date of Birth *</label>
              <input type="date" name="dob" class="input" required value="<?php echo sanitize($draft['dob'] ?? ''); ?>">
              <span class="field-error" data-field="dob"></span>
            </div>
            <div class="form-group">
              <label>Gender *</label>
              <select name="gender" class="input" required>
                <option value="">Select Gender</option>
                <option value="Male" <?php echo ($draft['gender'] ?? '') === 'Male' ? 'selected' : ''; ?>>Male</option>
                <option value="Female" <?php echo ($draft['gender'] ?? '') === 'Female' ? 'selected' : ''; ?>>Female</option>
                <option value="Other" <?php echo ($draft['gender'] ?? '') === 'Other' ? 'selected' : ''; ?>>Other</option>
              </select>
              <span class="field-error" data-field="gender"></span>
            </div>
            <div class="form-group">
              <label>Driver Type *</label>
              <select name="driver_type" class="input" required>
                <option value="">Select Type</option>
                <?php foreach (DRIVER_TYPES as $t): ?>
                <option value="<?php echo sanitize($t); ?>" <?php echo ($draft['driver_type'] ?? '') === $t ? 'selected' : ''; ?>><?php echo sanitize($t); ?></option>
                <?php endforeach; ?>
              </select>
              <span class="field-error" data-field="driver_type"></span>
            </div>
            <div class="form-group full">
              <label>Emergency Contact (Name & Phone) *</label>
              <input type="text" name="emergency_contact" class="input" required placeholder="e.g. Brother - 08012345678" value="<?php echo sanitize($draft['emergency_contact'] ?? ''); ?>">
              <span class="field-error" data-field="emergency_contact"></span>
            </div>
          </div>
          <div style="margin-top:18px;display:flex;justify-content:flex-end">
            <button type="submit" name="save_step" value="1" class="btn btn-primary">Save &amp; Next <i class="fa-solid fa-arrow-right"></i></button>
          </div>
        </div>
        <?php endif; ?>

        <?php if ($current_step === 2): ?>
        <!-- Step 2 -->
        <div class="step active">
          <h3 style="margin-bottom:16px">Location, Experience & Preferences</h3>
          <?php if (isset($step_errors[2]) && !empty($step_errors[2])): ?>
            <div class="alert alert-error" style="margin-bottom:16px">
              <i class="fa-solid fa-circle-exclamation"></i> <strong>Please fix the following errors in Step 2:</strong>
              <ul style="margin:8px 0 0 16px;font-size:13px">
                <?php foreach ($step_errors[2] as $field => $msg): ?>
                  <li><?php echo sanitize($msg); ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>
          <div class="form-grid" data-location-group="home">
            <div class="form-group full">
              <label>Country *</label>
              <select name="country_id" data-location="country" class="input" required>
                <option value="Nigeria" selected>Nigeria</option>
              </select>
              <input type="hidden" name="state" data-location-text="state" value="<?php echo sanitize($draft['state'] ?? ''); ?>">
              <input type="hidden" name="lga" data-location-text="lga" value="<?php echo sanitize($draft['lga'] ?? ''); ?>">
            </div>
            <div class="form-group">
              <label>State *</label>
              <select name="state_id" data-location="state" data-placeholder="State" data-selected="<?php echo sanitize($draft['state_id'] ?? ''); ?>" class="input" required>
                <option value="">Select State</option>
              </select>
              <span class="field-error" data-field="state_id"></span>
            </div>
            <div class="form-group">
              <label>LGA *</label>
              <select name="lga_id" data-location="lga" data-placeholder="LGA" data-selected="<?php echo sanitize($draft['lga_id'] ?? ''); ?>" class="input" required>
                <option value="">Select LGA</option>
              </select>
              <span class="field-error" data-field="lga_id"></span>
            </div>
          </div>
          <div class="form-grid" data-location-group="work">
            <div class="form-group full">
              <label>Preferred Work State</label>
              <select name="preferred_work_state_id" data-location="state" data-placeholder="State" data-selected="<?php echo sanitize($draft['preferred_work_state_id'] ?? ''); ?>" class="input">
                <option value="">Same as home</option>
              </select>
              <input type="hidden" name="preferred_work_state" data-location-text="state" value="<?php echo sanitize($draft['preferred_work_state'] ?? ''); ?>">
            </div>
            <div class="form-group">
              <label>Preferred Work LGA</label>
              <select name="preferred_work_lga_id" data-location="lga" data-placeholder="LGA" data-selected="<?php echo sanitize($draft['preferred_work_lga_id'] ?? ''); ?>" class="input">
                <option value="">Select LGA</option>
              </select>
              <input type="hidden" name="preferred_work_lga" data-location-text="lga" value="<?php echo sanitize($draft['preferred_work_lga'] ?? ''); ?>">
            </div>
          </div>
          <div class="form-grid">
            <div class="form-group">
              <label>Years of Experience *</label>
              <select name="years_experience" class="input" required>
                <option value="0" <?php echo (string)($draft['years_experience'] ?? '') === '0' ? 'selected' : ''; ?>>Less than 1 year</option>
                <option value="1" <?php echo (string)($draft['years_experience'] ?? '') === '1' ? 'selected' : ''; ?>>1 year</option>
                <option value="2" <?php echo (string)($draft['years_experience'] ?? '') === '2' ? 'selected' : ''; ?>>2 years</option>
                <option value="3" <?php echo (string)($draft['years_experience'] ?? '') === '3' ? 'selected' : ''; ?>>3 years</option>
                <option value="4" <?php echo (string)($draft['years_experience'] ?? '') === '4' ? 'selected' : ''; ?>>4 years</option>
                <option value="5" <?php echo (string)($draft['years_experience'] ?? '') === '5' ? 'selected' : ''; ?>>5 years</option>
                <option value="6" <?php echo (string)($draft['years_experience'] ?? '') === '6' ? 'selected' : ''; ?>>6 years</option>
                <option value="7" <?php echo (string)($draft['years_experience'] ?? '') === '7' ? 'selected' : ''; ?>>7+ years</option>
              </select>
              <span class="field-error" data-field="years_experience"></span>
            </div>
            <div class="form-group">
              <label>Salary Expectation (₦)</label>
              <input type="number" name="salary_expectation" class="input" placeholder="e.g. 80000" value="<?php echo sanitize($draft['salary_expectation'] ?? ''); ?>">
            </div>
            <div class="form-group">
              <label>Employment Preference *</label>
              <select name="employment_preference" class="input" required>
                <option value="">Select Preference</option>
                <option value="Salary" <?php echo ($draft['employment_preference'] ?? '') === 'Salary' ? 'selected' : ''; ?>>Salary</option>
                <option value="Remittance" <?php echo ($draft['employment_preference'] ?? '') === 'Remittance' ? 'selected' : ''; ?>>Remittance</option>
                <option value="Either" <?php echo ($draft['employment_preference'] ?? '') === 'Either' ? 'selected' : ''; ?>>Either</option>
              </select>
              <span class="field-error" data-field="employment_preference"></span>
            </div>
            <div class="form-group">
              <label>License Class</label>
              <input type="text" name="license_class" class="input" placeholder="e.g. A, B, C, D, E" value="<?php echo sanitize($draft['license_class'] ?? ''); ?>">
            </div>
            <div class="form-group">
              <label>NIN *</label>
              <input type="text" name="nin" class="input" required placeholder="11-digit NIN" value="<?php echo sanitize($draft['nin'] ?? ''); ?>">
              <span class="field-error" data-field="nin"></span>
            </div>
            <div class="form-group">
              <label class="check-group" style="margin-top:28px"><input type="checkbox" name="available_immediately" <?php echo !empty($draft['available_immediately']) ? 'checked' : ''; ?>> Available Immediately</label>
            </div>
            <div class="form-group full">
              <label style="margin-bottom:8px">Can Ride / Drive</label>
              <div style="display:flex;gap:16px;flex-wrap:wrap">
                <label class="check-group"><input type="checkbox" name="can_ride_manual" <?php echo !empty($draft['can_ride_manual']) ? 'checked' : ''; ?>> Manual</label>
                <label class="check-group"><input type="checkbox" name="can_ride_automatic" <?php echo !empty($draft['can_ride_automatic']) ? 'checked' : ''; ?>> Automatic</label>
              </div>
            </div>
          </div>
          <div style="margin-top:18px;display:flex;justify-content:space-between">
            <a href="register.php?step=1" class="btn btn-white"><i class="fa-solid fa-arrow-left"></i> Back</a>
            <button type="submit" name="save_step" value="1" class="btn btn-primary">Save &amp; Next <i class="fa-solid fa-arrow-right"></i></button>
          </div>
        </div>
        <?php endif; ?>

        <?php if ($current_step === 3): ?>
        <!-- Step 3 -->
        <div class="step active">
          <h3 style="margin-bottom:6px">Upload Documents</h3>
          <p class="help-text" style="margin-bottom:14px">Max 5MB each. JPG, PNG, WEBP, PDF. You can take the photos with your phone camera. All documents are checked by our team and never shown to employers.</p>
          <?php if (isset($step_errors[3]) && !empty($step_errors[3])): ?>
            <div class="alert alert-error" style="margin-bottom:16px">
              <i class="fa-solid fa-circle-exclamation"></i> <strong>Please fix the following document upload errors:</strong>
              <ul style="margin:8px 0 0 16px;font-size:13px">
                <?php foreach ($step_errors[3] as $field => $msg): ?>
                  <li><?php echo sanitize($msg); ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>
          <div class="form-grid">
            <?php
            $doc_fields = [
                'passport_photo'  => ['Passport Photo', true, 'image/*', 'A clear photo of your face.'],
                'drivers_licence' => ["Driver's Licence", true, 'image/*,.pdf', 'Front of your licence.'],
                'selfie'          => ['Selfie with Licence', true, 'image/*', 'Hold your licence next to your face.'],
                'utility_bill'    => ['Utility Bill (optional)', false, 'image/*,.pdf', 'Optional now. Needed later for the Verified+ badge.'],
            ];
            foreach ($doc_fields as $field => [$label, $required, $accept, $hint]):
                $saved = !empty($draft[$field]);
            ?>
            <div class="form-group">
              <label><?php echo $label . ($required ? ' *' : ''); ?>
                <?php if ($saved): ?><span style="font-weight:600;color:var(--success)"><i class="fa-solid fa-circle-check"></i> Saved</span><?php endif; ?>
              </label>
              <input type="file" name="<?php echo $field; ?>" class="file-input" accept="<?php echo $accept; ?>" <?php echo ($required && !$saved) ? 'required' : ''; ?>>
              <span class="help-text"><?php echo $saved ? 'Already uploaded. Choose a new file only to replace it.' : $hint; ?></span>
              <?php if (!empty($step_errors[3][$field])): ?><span class="field-error"><?php echo sanitize($step_errors[3][$field]); ?></span><?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
          <div style="margin-top:18px;display:flex;justify-content:space-between">
            <a href="register.php?step=2" class="btn btn-white"><i class="fa-solid fa-arrow-left"></i> Back</a>
            <button type="submit" name="save_step" value="1" class="btn btn-primary">Save &amp; Next <i class="fa-solid fa-brain"></i></button>
          </div>
        </div>
        <?php endif; ?>

        <?php if ($current_step === 4): ?>
        <!-- Step 4: SpringTrust Assessment -->
        <div class="step active">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px">
            <div style="width:38px;height:38px;border-radius:10px;background:var(--dark);color:var(--accent);display:grid;place-items:center"><i class="fa-solid fa-brain"></i></div>
            <h3>SpringTrust™ Assessment</h3>
          </div>
          <p class="help-text" style="margin-bottom:18px">10 situational questions. Answer honestly — your score is NOT shown to you, only to employers after approval.</p>
          <?php if (isset($step_errors[4]) && !empty($step_errors[4])): ?>
            <div class="alert alert-error" style="margin-bottom:16px">
              <i class="fa-solid fa-circle-exclamation"></i> <strong>Please answer all questions before submitting:</strong>
              <ul style="margin:8px 0 0 16px;font-size:13px">
                <?php foreach ($step_errors[4] as $field => $msg): ?>
                  <li><?php echo sanitize($msg); ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>

          <div class="question-card">
            <h4>1. A customer accidentally transfers ₦50,000 instead of ₦5,000. What do you do?</h4>
            <label class="option"><input type="radio" name="q1" value="a" required <?php echo ($draft['q1'] ?? '') === 'a' ? 'checked' : ''; ?>> Immediately refund the excess and send proof.</label>
            <label class="option"><input type="radio" name="q1" value="b" <?php echo ($draft['q1'] ?? '') === 'b' ? 'checked' : ''; ?>> Keep ₦5,000 as tip, refund the rest.</label>
            <label class="option"><input type="radio" name="q1" value="c" <?php echo ($draft['q1'] ?? '') === 'c' ? 'checked' : ''; ?>> Keep the whole excess — customer made the mistake.</label>
            <label class="option"><input type="radio" name="q1" value="d" <?php echo ($draft['q1'] ?? '') === 'd' ? 'checked' : ''; ?>> Report the overpayment to your employer first.</label>
            <span class="field-error" data-field="q1"></span>
          </div>
          <div class="question-card">
            <h4>2. Your employer forgets an expensive phone in the vehicle. What do you do?</h4>
            <label class="option"><input type="radio" name="q2" value="a" required <?php echo ($draft['q2'] ?? '') === 'a' ? 'checked' : ''; ?>> Secure it and immediately message employer.</label>
            <label class="option"><input type="radio" name="q2" value="b" <?php echo ($draft['q2'] ?? '') === 'b' ? 'checked' : ''; ?>> Take the phone to use — they may not remember.</label>
            <label class="option"><input type="radio" name="q2" value="c" <?php echo ($draft['q2'] ?? '') === 'c' ? 'checked' : ''; ?>> Call employer, keep phone untouched, document with photo.</label>
            <label class="option"><input type="radio" name="q2" value="d" <?php echo ($draft['q2'] ?? '') === 'd' ? 'checked' : ''; ?>> Leave it — someone else will handle it.</label>
            <span class="field-error" data-field="q2"></span>
          </div>
          <div class="question-card">
            <h4>3. You are 30 minutes late due to traffic. Customer is calling angrily.</h4>
            <label class="option"><input type="radio" name="q3" value="a" required <?php echo ($draft['q3'] ?? '') === 'a' ? 'checked' : ''; ?>> Apologize, share live location, give realistic ETA.</label>
            <label class="option"><input type="radio" name="q3" value="b" <?php echo ($draft['q3'] ?? '') === 'b' ? 'checked' : ''; ?>> Ignore calls — traffic is not your fault.</label>
            <label class="option"><input type="radio" name="q3" value="c" <?php echo ($draft['q3'] ?? '') === 'c' ? 'checked' : ''; ?>> Say you are 5 minutes away even if 30 minutes away.</label>
            <label class="option"><input type="radio" name="q3" value="d" <?php echo ($draft['q3'] ?? '') === 'd' ? 'checked' : ''; ?>> Text that you are stuck, then inform employer.</label>
            <span class="field-error" data-field="q3"></span>
          </div>
          <div class="question-card">
            <h4>4. Your vehicle develops a fault mid-job with deliveries remaining.</h4>
            <label class="option"><input type="radio" name="q4" value="a" required <?php echo ($draft['q4'] ?? '') === 'a' ? 'checked' : ''; ?>> Secure goods, inform employer immediately, seek authorized help.</label>
            <label class="option"><input type="radio" name="q4" value="b" <?php echo ($draft['q4'] ?? '') === 'b' ? 'checked' : ''; ?>> Abandon vehicle and go home.</label>
            <label class="option"><input type="radio" name="q4" value="c" <?php echo ($draft['q4'] ?? '') === 'c' ? 'checked' : ''; ?>> Take to roadside mechanic without informing employer.</label>
            <label class="option"><input type="radio" name="q4" value="d" <?php echo ($draft['q4'] ?? '') === 'd' ? 'checked' : ''; ?>> Push through to finish first, then worry about fault.</label>
            <span class="field-error" data-field="q4"></span>
          </div>
          <div class="question-card">
            <h4>5. A customer becomes aggressive and insults you over a company delay.</h4>
            <label class="option"><input type="radio" name="q5" value="a" required <?php echo ($draft['q5'] ?? '') === 'a' ? 'checked' : ''; ?>> Stay calm, apologize on behalf of company, report after.</label>
            <label class="option"><input type="radio" name="q5" value="b" <?php echo ($draft['q5'] ?? '') === 'b' ? 'checked' : ''; ?>> Insult back and leave.</label>
            <label class="option"><input type="radio" name="q5" value="c" <?php echo ($draft['q5'] ?? '') === 'c' ? 'checked' : ''; ?>> Argue that it is not your fault.</label>
            <label class="option"><input type="radio" name="q5" value="d" <?php echo ($draft['q5'] ?? '') === 'd' ? 'checked' : ''; ?>> Stay professional but firmly refuse insults, offer solution.</label>
            <span class="field-error" data-field="q5"></span>
          </div>
          <div class="question-card">
            <h4>6. You find a customer's gold wristwatch left in the vehicle days ago.</h4>
            <label class="option"><input type="radio" name="q6" value="a" required <?php echo ($draft['q6'] ?? '') === 'a' ? 'checked' : ''; ?>> Report to employer immediately with photo for return.</label>
            <label class="option"><input type="radio" name="q6" value="b" <?php echo ($draft['q6'] ?? '') === 'b' ? 'checked' : ''; ?>> Keep it — they did not notice for days.</label>
            <label class="option"><input type="radio" name="q6" value="c" <?php echo ($draft['q6'] ?? '') === 'c' ? 'checked' : ''; ?>> Ask colleagues first, then give to security.</label>
            <label class="option"><input type="radio" name="q6" value="d" <?php echo ($draft['q6'] ?? '') === 'd' ? 'checked' : ''; ?>> Keep for a week then sell if nobody asks.</label>
            <span class="field-error" data-field="q6"></span>
          </div>
          <div class="question-card">
            <h4>7. You collect ₦120,000 cash. A friend asks to borrow ₦20,000 till tomorrow.</h4>
            <label class="option"><input type="radio" name="q7" value="a" required <?php echo ($draft['q7'] ?? '') === 'a' ? 'checked' : ''; ?>> Refuse — company money must be remitted 100%.</label>
            <label class="option"><input type="radio" name="q7" value="b" <?php echo ($draft['q7'] ?? '') === 'b' ? 'checked' : ''; ?>> Lend ₦20,000 — friend will pay tomorrow.</label>
            <label class="option"><input type="radio" name="q7" value="c" <?php echo ($draft['q7'] ?? '') === 'c' ? 'checked' : ''; ?>> Lend ₦10,000, remit ₦110,000.</label>
            <label class="option"><input type="radio" name="q7" value="d" <?php echo ($draft['q7'] ?? '') === 'd' ? 'checked' : ''; ?>> Remit all today first; ask employer about borrowing later.</label>
            <span class="field-error" data-field="q7"></span>
          </div>
          <div class="question-card">
            <h4>8. Friends say they earn extra by charging customers ₦500 more. Everyone does it.</h4>
            <label class="option"><input type="radio" name="q8" value="a" required <?php echo ($draft['q8'] ?? '') === 'a' ? 'checked' : ''; ?>> Refuse completely — honesty is why employers trust you.</label>
            <label class="option"><input type="radio" name="q8" value="b" <?php echo ($draft['q8'] ?? '') === 'b' ? 'checked' : ''; ?>> Join them — employer will not know.</label>
            <label class="option"><input type="radio" name="q8" value="c" <?php echo ($draft['q8'] ?? '') === 'c' ? 'checked' : ''; ?>> Consider trying once.</label>
            <label class="option"><input type="radio" name="q8" value="d" <?php echo ($draft['q8'] ?? '') === 'd' ? 'checked' : ''; ?>> Tell employer that friends are pressuring you to cheat.</label>
            <span class="field-error" data-field="q8"></span>
          </div>
          <div class="question-card">
            <h4>9. You are in a hurry. Traffic light turns red. No police around.</h4>
            <label class="option"><input type="radio" name="q9" value="a" required <?php echo ($draft['q9'] ?? '') === 'a' ? 'checked' : ''; ?>> Stop and wait — obey traffic laws.</label>
            <label class="option"><input type="radio" name="q9" value="b" <?php echo ($draft['q9'] ?? '') === 'b' ? 'checked' : ''; ?>> Cross immediately — deadline more important.</label>
            <label class="option"><input type="radio" name="q9" value="c" <?php echo ($draft['q9'] ?? '') === 'c' ? 'checked' : ''; ?>> Check if safe, then cross slowly.</label>
            <label class="option"><input type="radio" name="q9" value="d" <?php echo ($draft['q9'] ?? '') === 'd' ? 'checked' : ''; ?>> Wait and tell customer you cannot break the law to rush.</label>
            <span class="field-error" data-field="q9"></span>
          </div>
          <div class="question-card">
            <h4>10. Your boss wrongly accuses you of losing a package. You have WhatsApp proof.</h4>
            <label class="option"><input type="radio" name="q10" value="a" required <?php echo ($draft['q10'] ?? '') === 'a' ? 'checked' : ''; ?>> Calmly show proof, explain timeline without shouting.</label>
            <label class="option"><input type="radio" name="q10" value="b" <?php echo ($draft['q10'] ?? '') === 'b' ? 'checked' : ''; ?>> Shout back and threaten to leave.</label>
            <label class="option"><input type="radio" name="q10" value="c" <?php echo ($draft['q10'] ?? '') === 'c' ? 'checked' : ''; ?>> Keep quiet even though you have proof.</label>
            <label class="option"><input type="radio" name="q10" value="d" <?php echo ($draft['q10'] ?? '') === 'd' ? 'checked' : ''; ?>> Present evidence respectfully, suggest reviewing confirmation.</label>
            <span class="field-error" data-field="q10"></span>
          </div>

          <div style="margin-top:18px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
            <a href="register.php?step=3" class="btn btn-white"><i class="fa-solid fa-arrow-left"></i> Back</a>
            <button type="submit" name="save_step" value="1" class="btn btn-primary btn-lg"><i class="fa-solid fa-paper-plane"></i> Submit Registration</button>
          </div>
        </div>
        <?php endif; ?>
      </form>
    </div>
    <?php endif; ?>
  </div>
</section>

<!-- Loading Overlay -->
<div class="loading-overlay" id="loadingOverlay">
  <div class="loading-spinner"></div>
  <div class="loading-text">Submitting your registration...</div>
  <div class="loading-subtext">Please wait while we process your application</div>
</div>

<?php require_once 'includes/footer.php'; ?>
