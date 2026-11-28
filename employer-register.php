<?php
$page_title = 'Employer Registration';
$page_desc = 'Register your company free. Browse verified drivers, save favorites, compare, and unlock contacts.';
require_once 'includes/header.php';
require_once __DIR__ . '/includes/google-auth.php';

$error = '';
$success = false;
// Started with "Continue with Google": prefill contact name and email
$google_signup = google_signup_pending('employer');

// Capture unlock intent: visitor tried to unlock driver X
$next_driver_id = (int)($_GET['next'] ?? $_POST['next_driver_id'] ?? $_SESSION['unlock_intent_driver_id'] ?? 0);
if ($next_driver_id) $_SESSION['unlock_intent_driver_id'] = $next_driver_id;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $company = trim($_POST['company_name'] ?? '');
    $contact = trim($_POST['contact_person'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $state = $_POST['state'] ?? '';
    $lga = trim($_POST['lga'] ?? '');
    $country_id = (int)($_POST['country_id'] ?? 0);
    $state_id = (int)($_POST['state_id'] ?? 0);
    $lga_id = (int)($_POST['lga_id'] ?? 0);
    $company_type = $_POST['company_type'] ?? '';
    $cac = trim($_POST['cac_number'] ?? '');
    $website = trim($_POST['company_website'] ?? '');
    $next_id = (int)($_POST['next_driver_id'] ?? 0);

    // Server-side validation
    if ($company === '' || $contact === '' || $email === '' || $phone === '') {
        $error = 'Company name, contact person, email and phone are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (!validate_ng_phone($phone)) {
        $error = 'Please enter a valid Nigerian phone number (e.g. 08012345678).';
    } elseif (($pw_err = validate_password_strength($password)) !== '') {
        $error = $pw_err;
    } elseif ($conn && email_exists($conn, $email, 'employers')) {
        $error = 'An account with this email already exists. Please login or use a different email.';
    } elseif ($conn && phone_exists($conn, $phone, 'employers')) {
        $error = 'An account with this phone number already exists. Please login or use a different number.';
    } else {
        $phone = normalize_ng_phone($phone) ?: $phone;
    }
    
    // Populate location text fields from IDs if empty (fallback for no-JS)
    if ($conn && $state_id > 0 && empty($state)) {
        $stmt = mysqli_prepare($conn, "SELECT name FROM states WHERE id=? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $state_id);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($row = mysqli_fetch_assoc($res)) $state = $row['name'];
            mysqli_stmt_close($stmt);
        }
    }
    if ($conn && $lga_id > 0 && empty($lga)) {
        $stmt = mysqli_prepare($conn, "SELECT name FROM lgas WHERE id=? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $lga_id);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($row = mysqli_fetch_assoc($res)) $lga = $row['name'];
            mysqli_stmt_close($stmt);
        }
    }
    if ($error !== '') {
        // validation already failed above
    } elseif ($conn) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $logo = handle_upload('company_logo', 'company_logo');
        $stmt = mysqli_prepare($conn, "INSERT INTO employers (company_name, contact_person, email, phone, password, state, lga, country_id, state_id, lga_id, company_type, company_logo, cac_number, company_website, plan) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        if ($stmt) {
            $plan = 'free';
            mysqli_stmt_bind_param($stmt, "ssssssssiiissss", $company, $contact, $email, $phone, $hash, $state, $lga, $country_id, $state_id, $lga_id, $company_type, $logo, $cac, $website, $plan);
            if (mysqli_stmt_execute($stmt)) {
                $eid = mysqli_insert_id($conn);
                $_SESSION['employer_id'] = $eid;
                $_SESSION['employer_name'] = $contact;
                $_SESSION['employer_company'] = $company;
                $_SESSION['employer_email'] = $email;
                $_SESSION['employer_plan'] = $plan;
                $_SESSION['employer_verified'] = 0;
                
                // Auto-verify email (verification disabled for now)
                @mysqli_query($conn, "UPDATE employers SET email_verified=1 WHERE id=" . (int)$eid);
                google_link_new_account($conn, 'employer', (int)$eid, $email);

                send_employer_register_email($email, $company);
                // In-app notification (admin) + audit
                send_notification($conn, 0, 'admin', 'new_employer', 'New Employer: ' . $company, $company . ' registered', 'admin/employers.php?view=' . (int)$eid);
                audit_log($conn, 'employer_registration', $company . ' registered');
                // STEP 4: Auto login + return to same driver they tried to unlock
                if ($next_id) {
                    $_SESSION['fb_event'] = 'CompleteRegistration';
                    header('Location: employer-unlock.php?driver_id='.$next_id);
                    exit;
                }
                if (!empty($_SESSION['unlock_intent_driver_id'])) {
                    $did = (int)$_SESSION['unlock_intent_driver_id'];
                    $_SESSION['fb_event'] = 'CompleteRegistration';
                    header('Location: employer-unlock.php?driver_id='.$did);
                    exit;
                }
                $success = true;
            } else {
                $error = 'Registration failed. Email may already be registered.';
            }
            mysqli_stmt_close($stmt);
        }
    } else {
        $error = 'Service temporarily unavailable. Please try again later.';
    }
}
?>

<section class="section">
  <div class="container">
    <?php if ($success): ?>
      <script>if (window.fbq) { fbq('track', 'CompleteRegistration'); }</script>
      <div class="form-wrap" style="max-width:520px">
        <div class="form-card text-center" style="padding:40px 28px">
          <div style="width:72px;height:72px;border-radius:50%;background:var(--success-light);color:var(--success);display:grid;place-items:center;margin:0 auto 18px;font-size:28px"><i class="fa-solid fa-check"></i></div>
          <h2 style="margin-bottom:10px">Welcome to SpringHire!</h2>
          <p style="color:var(--gray-600);margin-bottom:20px">Your employer account is ready. You have <strong>1 free contact unlock</strong> included.</p>
          <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
            <a href="employer-dashboard.php" class="btn btn-primary">Go to Dashboard</a>
            <a href="find-drivers.php" class="btn btn-dark">Browse Drivers</a>
          </div>
        </div>
      </div>
    <?php else: ?>
      <div class="form-wrap" style="max-width:560px">
        <div class="form-card" style="padding:28px" data-aos="fade-up">
          <div style="text-align:center;margin-bottom:20px">
            <span class="kicker"><i class="fa-solid fa-building"></i> Free Registration</span>
            <h2 style="margin:10px 0 6px">Register Your Company</h2>
            <p style="font-size:13px;color:var(--gray-600)">Browse drivers, save favorites, compare, and unlock contacts.</p>
          </div>

          <?php if ($error): ?><div class="alert alert-error"><?php echo sanitize($error); ?></div><?php endif; ?>

          <?php if ($google_signup): ?>
            <div class="alert alert-info" style="font-size:13px">
              <i class="fa-brands fa-google"></i> Signed in with Google as <strong><?php echo sanitize($google_signup['email']); ?></strong>.
              Add your company details below to finish. Next time you can log in with Google.
            </div>
          <?php else: ?>
            <?php echo google_button('employer', 'Sign up with Google', $next_driver_id); ?>
            <?php echo google_divider(); ?>
          <?php endif; ?>

          <form method="POST" enctype="multipart/form-data">
            <div class="form-group">
              <label>Company Name *</label>
              <input type="text" name="company_name" class="input" required placeholder="e.g. Your Company Ltd">
            </div>
            <div class="form-group">
              <label>Contact Person *</label>
              <input type="text" name="contact_person" class="input" required placeholder="Full name" value="<?php echo sanitize($_POST['contact_person'] ?? ($google_signup['name'] ?? '')); ?>">
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
              <div class="form-group">
                <label>Email *</label>
                <input type="email" name="email" class="input" required value="<?php echo sanitize($_POST['email'] ?? ($google_signup['email'] ?? '')); ?>">
              </div>
              <div class="form-group">
                <label>Phone *</label>
                <input type="tel" name="phone" class="input" required>
              </div>
            </div>
            <div class="form-group">
              <label>Password * (min 6)</label>
              <input type="password" name="password" class="input" required minlength="6">
            </div>
            <details style="margin:6px 0 16px">
              <summary style="cursor:pointer;font-weight:600;color:#1d4ed8;padding:6px 0">+ Add company details (optional)</summary>
              <div style="padding-top:12px">
            <div data-location-group="employer">
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                <div class="form-group">
                  <label>Country</label>
                  <select name="country_id" data-location="country" class="input">
                    <option value="Nigeria" selected>Nigeria</option>
                  </select>
                  <input type="hidden" name="state" data-location-text="state" value="">
                  <input type="hidden" name="lga" data-location-text="lga" value="">
                </div>
                <div class="form-group">
                  <label>State</label>
                  <select name="state_id" data-location="state" data-placeholder="State" data-selected="" class="input">
                    <option value="">Select State</option>
                  </select>
                </div>
                <div class="form-group">
                  <label>LGA</label>
                  <select name="lga_id" data-location="lga" data-placeholder="LGA" data-selected="" class="input">
                    <option value="">Select LGA</option>
                  </select>
                </div>
              </div>
            </div>
            <div class="form-group">
              <label>Company Type</label>
              <select name="company_type" class="input">
                <option value="">Select</option>
                <?php foreach (COMPANY_TYPES as $ct): ?><option value="<?php echo sanitize($ct); ?>"><?php echo sanitize($ct); ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label>Company Logo (optional)</label>
              <input type="file" name="company_logo" class="input" accept="image/*">
            </div>
            <div class="form-group">
              <label>CAC Number (optional)</label>
              <input type="text" name="cac_number" class="input" placeholder="RC-1234567">
            </div>
            <div class="form-group">
              <label>Company Website (optional)</label>
              <input type="url" name="company_website" class="input" placeholder="https://">
            </div>
              </div>
            </details>
            <?php if ($next_driver_id): ?>
              <input type="hidden" name="next_driver_id" value="<?php echo $next_driver_id; ?>">
              <div class="alert alert-info" style="font-size:12px">After registration you'll be returned to driver #<?php echo $next_driver_id; ?> to unlock contact.</div>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary btn-block btn-lg">Create Free Account</button>
          </form>

          <div style="margin-top:16px;text-align:center;font-size:13px;color:var(--gray-500)">
            Already registered? <a href="login.php" style="color:var(--primary);font-weight:600">Login</a>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
