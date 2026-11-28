<?php
if (session_status() === PHP_SESSION_NONE) session_start();

$page_title = 'Register as Driver';
$page_desc = 'Register free as a verified driver on SpringHire. Complete SpringTrust assessment and get hired across Nigeria.';

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';

$success = false;
$error_msg = '';
$driver_id = 0;
$current_step = 1;
$step_errors = [];

// Initialize session draft
if (!isset($_SESSION['reg_draft'])) {
    $_SESSION['reg_draft'] = [];
}

// Started with "Continue with Google": prefill name and email
require_once __DIR__ . '/includes/google-auth.php';
$google_signup = google_signup_pending('driver');
if ($google_signup && empty($_SESSION['reg_draft']['email'])) {
    $_SESSION['reg_draft']['email'] = $google_signup['email'];
    if (empty($_SESSION['reg_draft']['full_name'])) $_SESSION['reg_draft']['full_name'] = $google_signup['name'];
}

// Restore draft data for form repopulation
$draft = $_SESSION['reg_draft'];

// Handle step navigation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['go_next'])) {
        $current_step = (int)($_POST['current_step'] ?? 1);
        $step_errors = validate_registration_step($current_step, $_POST, $_FILES, $conn);
        if (empty($step_errors)) {
            // Save valid data to session draft
            $_SESSION['reg_draft'] = array_merge($_SESSION['reg_draft'], $_POST);
            $current_step++;
            $_SESSION['reg_current_step'] = $current_step;
        }
    } elseif (isset($_POST['go_prev'])) {
        $current_step = max(1, (int)($_POST['current_step'] ?? 1) - 1);
        $_SESSION['reg_current_step'] = $current_step;
    } elseif (isset($_POST['submit_application'])) {
        $current_step = 4;
        // Final submission - validate all steps
        $all_valid = true;
        for ($i = 1; $i <= 4; $i++) {
            $errors = validate_registration_step($i, $_POST, $_FILES, $conn);
            if (!empty($errors)) {
                $step_errors[$i] = $errors;
                $all_valid = false;
            }
        }
        if ($all_valid) {
            // Process registration
            $full_name = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $whatsapp = trim($_POST['whatsapp'] ?? $phone);
            $password_raw = trim($_POST['password'] ?? '');
            $password_hash = password_hash($password_raw, PASSWORD_DEFAULT);
            $dob = $_POST['dob'] ?? null;
            $gender = trim($_POST['gender'] ?? 'Male');
            $valid_genders = ['Male', 'Female', 'Other'];
            if (!in_array($gender, $valid_genders, true)) {
                $lower = strtolower($gender);
                $map = ['male' => 'Male', 'female' => 'Female', 'other' => 'Other'];
                $gender = $map[$lower] ?? 'Male';
            }
            $driver_type = $_POST['driver_type'] ?? 'Dispatch Rider';
            $state = $_POST['state'] ?? '';
            $lga = trim($_POST['lga'] ?? '');
            $preferred_work_state = $_POST['preferred_work_state'] ?? $state;
            $preferred_work_lga = trim($_POST['preferred_work_lga'] ?? $lga);
            $country_id = (int)($_POST['country_id'] ?? 0);
            $state_id = (int)($_POST['state_id'] ?? 0);
            $lga_id = (int)($_POST['lga_id'] ?? 0);
            $preferred_work_state_id = (int)($_POST['preferred_work_state_id'] ?? 0);
            $preferred_work_lga_id = (int)($_POST['preferred_work_lga_id'] ?? 0);
            $willing_to_relocate = isset($_POST['willing_to_relocate']) ? 1 : 0;
            $years_experience = (int)($_POST['years_experience'] ?? 0);
            $salary_expectation = $_POST['salary_expectation'] !== '' ? (float)$_POST['salary_expectation'] : 0;
            $employment_preference = trim($_POST['employment_preference'] ?? 'Either');
            $valid_prefs = ['Salary', 'Remittance', 'Either'];
            if (!in_array($employment_preference, $valid_prefs, true)) {
                $lower = strtolower($employment_preference);
                $map = ['salary' => 'Salary', 'remittance' => 'Remittance', 'either' => 'Either'];
                $employment_preference = $map[$lower] ?? 'Either';
            }
            $can_ride_manual = isset($_POST['can_ride_manual']) ? 1 : 0;
            $can_ride_automatic = isset($_POST['can_ride_automatic']) ? 1 : 0;
            $license_class = trim($_POST['license_class'] ?? '');
            $nin = trim($_POST['nin'] ?? '');
            $emergency_contact = trim($_POST['emergency_contact'] ?? '');
            $available_immediately = isset($_POST['available_immediately']) ? 1 : 0;

            $answers = [];
            for ($i = 1; $i <= 10; $i++) {
                $answers['q'.$i] = $_POST['q'.$i] ?? 'a';
            }

            $score_data = calculate_springscore($answers);
            $experience_score = calculate_experience_score($years_experience);
            $final_overall = (int)round(($score_data['overall'] * 0.9) + ($experience_score * 0.1));

            $passport_photo = handle_upload('passport_photo', 'passport');
            $drivers_licence = handle_upload('drivers_licence', 'licence');
            $utility_bill = handle_upload('utility_bill', 'utility');
            $selfie = handle_upload('selfie', 'selfie');

            if ($conn) {
                $stmt = mysqli_prepare($conn, "INSERT INTO drivers
                (full_name, email, phone, password, whatsapp, dob, gender, driver_type, state, lga, preferred_work_state, preferred_work_lga, country_id, state_id, lga_id, preferred_work_state_id, preferred_work_lga_id, willing_to_relocate, years_experience, salary_expectation, employment_preference, can_ride_manual, can_ride_automatic, license_class, nin, emergency_contact, available_immediately, passport_photo, drivers_licence, utility_bill, selfie, assessment_answers, overall_score, integrity_score, reliability_score, professionalism_score, customer_care_score, financial_score, responsibility_score, experience_score, risk_level, recommendation, status)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");

                if ($stmt) {
                    $answers_json = json_encode($answers);
                    $status = 'pending';
                    if (empty($dob)) $dob = date('Y-m-d');
                    if (empty($passport_photo)) $passport_photo = '';
                    if (empty($drivers_licence)) $drivers_licence = '';
                    if (empty($utility_bill)) $utility_bill = '';
                    if (empty($selfie)) $selfie = '';
                    if (empty($whatsapp)) $whatsapp = $phone;

                    $types = "ssssssssssssiiiiiiidsiisssisssssiiiiiiiisss";

                    mysqli_stmt_bind_param($stmt, $types,
                        $full_name, $email, $phone, $password_hash, $whatsapp, $dob, $gender, $driver_type, $state, $lga,
                        $preferred_work_state, $preferred_work_lga, $country_id, $state_id, $lga_id, $preferred_work_state_id, $preferred_work_lga_id,
                        $willing_to_relocate, $years_experience,
                        $salary_expectation, $employment_preference, $can_ride_manual, $can_ride_automatic,
                        $license_class, $nin, $emergency_contact, $available_immediately,
                        $passport_photo, $drivers_licence, $utility_bill, $selfie, $answers_json,
                        $final_overall, $score_data['integrity'], $score_data['reliability'], $score_data['professionalism'],
                        $score_data['customer_care'], $score_data['financial'], $score_data['responsibility'], $experience_score,
                        $score_data['risk'], $score_data['recommendation'], $status
                    );

                    if (mysqli_stmt_execute($stmt)) {
                        $driver_id = mysqli_insert_id($conn);
                        update_profile_completion($conn, $driver_id);
                        
                        // Auto-verify email (verification disabled for now)
                        @mysqli_query($conn, "UPDATE drivers SET email_verified=1 WHERE id=" . (int)$driver_id);
                        google_link_new_account($conn, 'driver', (int)$driver_id, $email);

                        // Auto-login the driver
                        $_SESSION['driver_id'] = $driver_id;
                        $_SESSION['driver_name'] = $full_name;
                        $_SESSION['driver_email'] = $email;
                        $_SESSION['driver_phone'] = $phone;
                        
                        // Email notifications
                        $body = email_template('Registration Received',
                            '<p>Hi '.sanitize($full_name).',</p>
                            <p>Your SpringHire driver registration has been received. We will review your documents and SpringTrust™ assessment within 24–48 hours.</p>
                            <p>You will appear in employer search once approved and profile is 80%+ complete.</p>
                            <p><strong>Optional:</strong> Upgrade to Verified+ for higher ranking (₦'.number_format(VERIFIED_PLUS_PRICE).' launch price).</p>');
                        send_email($email, 'SpringHire — Registration Received', $body);
                        notify_admin('New Driver Registration: '.$full_name, '<p>'.sanitize($full_name).' ('.sanitize($driver_type).') registered from '.sanitize($state).'.</p>');
                        send_notification($conn, 0, 'admin', 'new_driver', 'New Driver: ' . $full_name, $full_name . ' (' . $driver_type . ') from ' . $state, 'admin/drivers.php?view=' . (int)$driver_id);
                        audit_log($conn, 'driver_registration', $full_name . ' (' . $driver_type . ') from ' . $state);

                        // Clear registration draft and redirect to driver dashboard
                        unset($_SESSION['reg_draft'], $_SESSION['reg_current_step']);
                        header('Location: driver-dashboard.php');
                        exit;
                    } else {
                        $error_msg = "Database error: " . mysqli_stmt_error($stmt);
                    }
                    mysqli_stmt_close($stmt);
                } else {
                    $error_msg = "Prepare failed: " . mysqli_error($conn);
                }
            } else {
                $error_msg = 'Service temporarily unavailable. Please try again later.';
            }
        } else {
            // Go to first step with errors
            $current_step = array_key_first($step_errors);
            $_SESSION['reg_current_step'] = $current_step;
        }
    }
} else {
    // GET request - restore step from session or default to 1
    $current_step = $_SESSION['reg_current_step'] ?? 1;
}

/**
 * Validate a specific registration step
 * Returns array of field => error_message
 */
function validate_registration_step($step, $post, $files, $conn) {
    $errors = [];
    
    if ($step === 1) {
        // Personal Information
        $full_name = trim($post['full_name'] ?? '');
        $email = trim($post['email'] ?? '');
        $phone = trim($post['phone'] ?? '');
        $whatsapp = trim($post['whatsapp'] ?? $phone);
        $password = trim($post['password'] ?? '');
        $dob = $post['dob'] ?? '';
        $gender = $post['gender'] ?? '';
        $driver_type = $post['driver_type'] ?? '';
        $emergency_contact = trim($post['emergency_contact'] ?? '');
        
        if ($full_name === '') {
            $errors['full_name'] = 'Full name is required.';
        } elseif (strlen($full_name) < 2) {
            $errors['full_name'] = 'Full name must be at least 2 characters.';
        }
        
        if ($email === '') {
            $errors['email'] = 'Email address is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address (e.g. you@example.com).';
        } elseif ($conn && email_exists($conn, $email, 'drivers')) {
            $errors['email'] = 'An account with this email already exists. Please login or use a different email.';
        }
        
        if ($phone === '') {
            $errors['phone'] = 'Phone number is required.';
        } elseif (!validate_ng_phone($phone)) {
            $errors['phone'] = 'Please enter a valid Nigerian phone number (e.g. 08012345678 or 2348012345678).';
        } elseif ($conn && phone_exists($conn, $phone, 'drivers')) {
            $errors['phone'] = 'An account with this phone number already exists. Please login or use a different number.';
        }
        
        if ($whatsapp === '') {
            $errors['whatsapp'] = 'WhatsApp number is required.';
        } elseif (!validate_ng_phone($whatsapp)) {
            $errors['whatsapp'] = 'Please enter a valid WhatsApp number (e.g. 08012345678).';
        }
        
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        } else {
            $pw_err = validate_password_strength($password);
            if ($pw_err !== '') {
                $errors['password'] = $pw_err;
            }
        }
        
        if ($dob === '') {
            $errors['dob'] = 'Date of birth is required.';
        }
        
        if ($gender === '') {
            $errors['gender'] = 'Please select your gender.';
        }
        
        if ($driver_type === '') {
            $errors['driver_type'] = 'Please select a driver type.';
        }
        
        if ($emergency_contact === '') {
            $errors['emergency_contact'] = 'Emergency contact is required. Please provide name and phone number.';
        } elseif (strlen($emergency_contact) < 7) {
            $errors['emergency_contact'] = 'Emergency contact seems too short. Please include name and phone number.';
        }
        
    } elseif ($step === 2) {
        // Location, Experience & Preferences
        $state_id = (int)($post['state_id'] ?? 0);
        $lga_id = (int)($post['lga_id'] ?? 0);
        $years_experience = (int)($post['years_experience'] ?? 0);
        $employment_preference = $post['employment_preference'] ?? '';
        $nin = trim($post['nin'] ?? '');
        
        if ($state_id === 0) {
            $errors['state_id'] = 'Please select your state.';
        }
        
        if ($lga_id === 0) {
            $errors['lga_id'] = 'Please select your LGA.';
        }
        
        if ($employment_preference === '') {
            $errors['employment_preference'] = 'Please select your employment preference.';
        }
        
        if ($nin === '') {
            $errors['nin'] = 'NIN (National Identification Number) is required.';
        } elseif (!preg_match('/^\d{11}$/', $nin)) {
            $errors['nin'] = 'NIN must be exactly 11 digits. Please enter a valid NIN.';
        }
        
    } elseif ($step === 3) {
        // Documents
        $passport_photo = $files['passport_photo'] ?? null;
        $drivers_licence = $files['drivers_licence'] ?? null;
        $utility_bill = $files['utility_bill'] ?? null;
        $selfie = $files['selfie'] ?? null;
        
        if (!$passport_photo || $passport_photo['error'] === 4 || $passport_photo['size'] === 0) {
            $errors['passport_photo'] = 'Passport photo is required. Please upload a clear photo of yourself.';
        } elseif ($passport_photo['error'] !== 0) {
            $errors['passport_photo'] = 'Error uploading passport photo. Please try again.';
        } elseif ($passport_photo['size'] > 5 * 1024 * 1024) {
            $errors['passport_photo'] = 'Passport photo must be under 5MB.';
        }
        
        if (!$drivers_licence || $drivers_licence['error'] === 4 || $drivers_licence['size'] === 0) {
            $errors['drivers_licence'] = 'Driver\'s licence is required. Please upload a clear image or PDF.';
        } elseif ($drivers_licence['error'] !== 0) {
            $errors['drivers_licence'] = 'Error uploading driver\'s licence. Please try again.';
        } elseif ($drivers_licence['size'] > 5 * 1024 * 1024) {
            $errors['drivers_licence'] = 'Driver\'s licence must be under 5MB.';
        }
        
        if (!$utility_bill || $utility_bill['error'] === 4 || $utility_bill['size'] === 0) {
            $errors['utility_bill'] = 'Utility bill is required. Please upload a recent bill (not older than 3 months).';
        } elseif ($utility_bill['error'] !== 0) {
            $errors['utility_bill'] = 'Error uploading utility bill. Please try again.';
        } elseif ($utility_bill['size'] > 5 * 1024 * 1024) {
            $errors['utility_bill'] = 'Utility bill must be under 5MB.';
        }
        
        if (!$selfie || $selfie['error'] === 4 || $selfie['size'] === 0) {
            $errors['selfie'] = 'Selfie with licence is required. Please hold your licence next to your face and take a photo.';
        } elseif ($selfie['error'] !== 0) {
            $errors['selfie'] = 'Error uploading selfie. Please try again.';
        } elseif ($selfie['size'] > 5 * 1024 * 1024) {
            $errors['selfie'] = 'Selfie must be under 5MB.';
        }
        
    } elseif ($step === 4) {
        // SpringTrust Assessment
        for ($i = 1; $i <= 10; $i++) {
            $answer = $post['q'.$i] ?? '';
            if ($answer === '' || $answer === null) {
                $errors['q'.$i] = 'Please answer question ' . $i . '.';
            }
        }
    }
    
    return $errors;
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
    <?php else: ?>
    <div class="section-head" data-aos="fade-up">
      <span class="kicker"><i class="fa-solid fa-user-plus"></i> Free Registration</span>
      <h2>Register as a Driver</h2>
      <p>Complete 4 steps. Get your SpringTrust™ score. Get hired across Nigeria. 100% free.</p>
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

      <form method="POST" enctype="multipart/form-data" class="form-card" id="registrationForm">
        <input type="hidden" name="current_step" value="<?php echo (int)$current_step; ?>">
        
        <!-- Step 1 -->
        <div class="step <?php echo $current_step === 1 ? 'active' : ''; ?>">
          <?php if ($google_signup): ?>
            <div class="alert alert-info" style="margin-bottom:16px;font-size:13px">
              <i class="fa-brands fa-google"></i> Signed in with Google as <strong><?php echo sanitize($google_signup['email']); ?></strong>.
              Finish the steps below to create your driver account. Next time you can log in with Google.
            </div>
          <?php elseif ($current_step === 1): ?>
            <?php echo google_button('driver', 'Sign up with Google'); ?>
            <?php echo google_divider(); ?>
          <?php endif; ?>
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
            <div class="form-group full">
              <label>Full Name *</label>
              <input type="text" name="full_name" class="input" required placeholder="e.g. Tunde Adebayo" value="<?php echo sanitize($draft['full_name'] ?? ''); ?>">
              <span class="field-error" data-field="full_name"></span>
            </div>
            <div class="form-group">
              <label>Email *</label>
              <input type="email" name="email" class="input" required placeholder="you@example.com" value="<?php echo sanitize($draft['email'] ?? ''); ?>">
              <span class="field-error" data-field="email"></span>
            </div>
            <div class="form-group">
              <label>Phone *</label>
              <input type="tel" name="phone" class="input" required placeholder="080..." value="<?php echo sanitize($draft['phone'] ?? ''); ?>">
              <span class="field-error" data-field="phone"></span>
            </div>
            <div class="form-group">
              <label>Password *</label>
              <input type="password" name="password" class="input" required placeholder="Min 6 characters" minlength="6">
              <span class="field-error" data-field="password"></span>
            </div>
            <div class="form-group">
              <label>WhatsApp Number *</label>
              <input type="tel" name="whatsapp" class="input" required placeholder="080... or 23480..." value="<?php echo sanitize($draft['whatsapp'] ?? ''); ?>">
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
            <button type="submit" name="go_next" class="btn btn-primary btn-next">Next <i class="fa-solid fa-arrow-right"></i></button>
          </div>
        </div>

        <!-- Step 2 -->
        <div class="step <?php echo $current_step === 2 ? 'active' : ''; ?>">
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
                <option value="0">Less than 1 year</option>
                <option value="1">1 year</option>
                <option value="2">2 years</option>
                <option value="3">3 years</option>
                <option value="4">4 years</option>
                <option value="5">5 years</option>
                <option value="6">6 years</option>
                <option value="7">7+ years</option>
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
            <button type="submit" name="go_prev" class="btn btn-white btn-prev"><i class="fa-solid fa-arrow-left"></i> Back</button>
            <button type="submit" name="go_next" class="btn btn-primary btn-next">Next <i class="fa-solid fa-arrow-right"></i></button>
          </div>
        </div>

        <!-- Step 3 -->
        <div class="step <?php echo $current_step === 3 ? 'active' : ''; ?>">
          <h3 style="margin-bottom:6px">Upload Documents</h3>
          <p class="help-text" style="margin-bottom:14px">Max 5MB each. JPG, PNG, WEBP, PDF. All documents are manually verified.</p>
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
            <div class="form-group">
              <label>Passport Photo * <span class="file-name" style="font-weight:400;color:var(--gray-500)"><?php echo isset($draft['passport_photo']) ? '(Already uploaded)' : ''; ?></span></label>
              <input type="file" name="passport_photo" class="file-input" accept="image/*" required>
              <span class="field-error" data-field="passport_photo"></span>
            </div>
            <div class="form-group">
              <label>Driver's Licence * <span class="file-name" style="font-weight:400;color:var(--gray-500)"><?php echo isset($draft['drivers_licence']) ? '(Already uploaded)' : ''; ?></span></label>
              <input type="file" name="drivers_licence" class="file-input" accept="image/*,.pdf" required>
              <span class="field-error" data-field="drivers_licence"></span>
            </div>
            <div class="form-group">
              <label>Utility Bill * <span class="file-name" style="font-weight:400;color:var(--gray-500)"><?php echo isset($draft['utility_bill']) ? '(Already uploaded)' : ''; ?></span></label>
              <input type="file" name="utility_bill" class="file-input" accept="image/*,.pdf" required>
              <span class="field-error" data-field="utility_bill"></span>
            </div>
            <div class="form-group">
              <label>Selfie with Licence * <span class="file-name" style="font-weight:400;color:var(--gray-500)"><?php echo isset($draft['selfie']) ? '(Already uploaded)' : ''; ?></span></label>
              <input type="file" name="selfie" class="file-input" accept="image/*" required>
              <span class="field-error" data-field="selfie"></span>
            </div>
          </div>
          <div style="margin-top:18px;display:flex;justify-content:space-between">
            <button type="submit" name="go_prev" class="btn btn-white btn-prev"><i class="fa-solid fa-arrow-left"></i> Back</button>
            <button type="submit" name="go_next" class="btn btn-primary btn-next">Next — Assessment <i class="fa-solid fa-brain"></i></button>
          </div>
        </div>

        <!-- Step 4: SpringTrust Assessment -->
        <div class="step <?php echo $current_step === 4 ? 'active' : ''; ?>">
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
            <button type="submit" name="go_prev" class="btn btn-white btn-prev"><i class="fa-solid fa-arrow-left"></i> Back</button>
            <button type="submit" name="submit_application" class="btn btn-primary btn-lg"><i class="fa-solid fa-paper-plane"></i> Submit Registration</button>
          </div>
        </div>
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
