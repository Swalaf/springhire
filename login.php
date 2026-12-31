<?php
$page_title = 'Employer Login';
require_once 'includes/header.php';
require_once __DIR__ . '/includes/google-auth.php';

$tab = $_GET['tab'] ?? 'login';
$error = '';
$success_msg = '';
if (!empty($_SESSION['google_error'])) { $error = sanitize($_SESSION['google_error']); unset($_SESSION['google_error']); }

// Unlock intent preservation
$next_driver_id = (int)($_GET['next'] ?? $_POST['next_driver_id'] ?? $_SESSION['unlock_intent_driver_id'] ?? 0);
if ($next_driver_id) $_SESSION['unlock_intent_driver_id'] = $next_driver_id;

// Remember me cookie auto-login
if (!employer_logged_in() && !empty($_COOKIE['employer_remember']) && $conn) {
    $tok = mysqli_real_escape_string($conn, $_COOKIE['employer_remember']);
    $res = @mysqli_query($conn, "SELECT * FROM employers WHERE remember_token='$tok' AND status='active' LIMIT 1");
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $_SESSION['employer_id'] = $row['id'];
        $_SESSION['employer_name'] = $row['contact_person'];
        $_SESSION['employer_company'] = $row['company_name'];
        $_SESSION['employer_email'] = $row['email'];
        $_SESSION['employer_plan'] = $row['plan'] ?? 'free';
        $_SESSION['employer_verified'] = (int)($row['verified_employer'] ?? 0);
        // Return to same driver they tried to unlock
        if (!empty($_SESSION['unlock_intent_driver_id'])) {
            $did = (int)$_SESSION['unlock_intent_driver_id'];
            header('Location: employer-unlock.php?driver_id='.$did);
            exit;
        }
        header('Location: employer-dashboard.php');
        exit;
    }
}

// Email verification disabled for now

// Employer Login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_login'])) {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = !empty($_POST['remember']);
    $next_id = (int)($_POST['next_driver_id'] ?? 0);

    if ($conn) {
        $stmt = mysqli_prepare($conn, "SELECT * FROM employers WHERE email=? AND status='active' LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $email);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($row = mysqli_fetch_assoc($res)) {
                if (password_verify($password, $row['password'])) {
                    $_SESSION['employer_id'] = $row['id'];
                    $_SESSION['employer_name'] = $row['contact_person'];
                    $_SESSION['employer_company'] = $row['company_name'];
                    $_SESSION['employer_email'] = $row['email'];
                    $_SESSION['employer_plan'] = $row['plan'] ?? 'free';
                    $_SESSION['employer_verified'] = (int)($row['verified_employer'] ?? 0);
                    if ($remember) {
                        $tok = bin2hex(random_bytes(20));
                        @mysqli_query($conn, "UPDATE employers SET remember_token='$tok' WHERE id=".$row['id']);
                        setcookie('employer_remember', $tok, time()+60*60*24*30, '/');
                    }
                    if ($next_id) {
                        header('Location: employer-unlock.php?driver_id='.$next_id);
                        exit;
                    }
                    if (!empty($_SESSION['unlock_intent_driver_id'])) {
                        $did = (int)$_SESSION['unlock_intent_driver_id'];
                        header('Location: employer-unlock.php?driver_id='.$did);
                        exit;
                    }
                    // Audit: employer login
                    audit_log($conn, 'employer_login', $row['email']);
                    header('Location: employer-dashboard.php');
                    exit;
                }
            }
            mysqli_stmt_close($stmt);
        }
        if (empty($error)) $error = 'Invalid email or password.';
    } else {
        $error = 'Service temporarily unavailable. Please try again later.';
    }
    $tab = 'login';
}

// Employer Register (kept for backwards compat — main form is now employer-register.php)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_register'])) {
    $company = trim($_POST['company_name'] ?? '');
    $contact = trim($_POST['contact_person'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $state = $_POST['state'] ?? '';
    $lga = trim($_POST['lga'] ?? '');
    $company_type = $_POST['company_type'] ?? '';

    if (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
        $tab = 'register';
    } elseif ($conn) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($conn, "INSERT INTO employers (company_name, contact_person, email, phone, password, state, lga, company_type, plan) VALUES (?,?,?,?,?,?,?,?,?)");
        if ($stmt) {
            $plan = 'free';
            mysqli_stmt_bind_param($stmt, "sssssssss", $company, $contact, $email, $phone, $hash, $state, $lga, $company_type, $plan);
            if (mysqli_stmt_execute($stmt)) {
                $eid = mysqli_insert_id($conn);
                $_SESSION['employer_id'] = $eid;
                $_SESSION['employer_name'] = $contact;
                $_SESSION['employer_company'] = $company;
                $_SESSION['employer_email'] = $email;
                $_SESSION['employer_plan'] = 'free';
                $_SESSION['employer_verified'] = 0;
                send_employer_register_email($email, $company);
                header('Location: employer-dashboard.php');
                exit;
            } else {
                $error = 'Registration failed. Email may already be registered.';
            }
            mysqli_stmt_close($stmt);
        }
        $tab = 'register';
    } else {
        $error = 'Service temporarily unavailable. Please try again later.';
        $tab = 'register';
    }
}

if (isset($_GET['logout'])) {
    unset($_SESSION['employer_id'], $_SESSION['employer_name'], $_SESSION['employer_company'], $_SESSION['employer_email'], $_SESSION['employer_plan'], $_SESSION['employer_verified']);
    header('Location: login.php');
    exit;
}

$logged_in = !empty($_SESSION['employer_id']);
?>

<section class="section">
  <div class="container">
    <div class="form-wrap" style="max-width:480px">
      <?php if ($logged_in): ?>
        <div class="form-card text-center" style="padding:40px 28px">
          <div style="width:56px;height:56px;border-radius:50%;background:var(--primary-light);color:var(--primary);display:grid;place-items:center;margin:0 auto 14px;font-size:22px"><i class="fa-solid fa-user"></i></div>
          <h2 style="margin-bottom:6px">Welcome, <?php echo sanitize($_SESSION['employer_name'] ?? ''); ?></h2>
          <p style="color:var(--gray-600);font-size:14px;margin-bottom:20px"><?php echo sanitize($_SESSION['employer_company'] ?? ''); ?> • <?php echo sanitize($_SESSION['employer_plan'] ?? 'free'); ?></p>
          <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
            <a href="employer-dashboard.php" class="btn btn-primary">Dashboard</a>
            <a href="find-drivers.php" class="btn btn-dark">Find Drivers</a>
            <a href="employer-logout.php" class="btn btn-white">Logout</a>
          </div>
        </div>
      <?php else: ?>
        <div class="form-card" style="padding:28px" data-aos="fade-up">
          <div style="text-align:center;margin-bottom:20px">
            <h2 style="margin-bottom:6px">Employer Login</h2>
            <p style="font-size:13px;color:var(--gray-600)">Login to access dashboard, saved drivers and unlocks</p>
          </div>

          <div style="display:flex;gap:0;margin-bottom:20px;border:1px solid var(--gray-200);border-radius:10px;overflow:hidden">
            <a href="login.php?tab=login" class="btn <?php echo $tab==='login'?'btn-dark':'btn-white'; ?>" style="flex:1;border-radius:0;border:0">Login</a>
            <a href="employer-register.php" class="btn btn-white" style="flex:1;border-radius:0;border:0">Register Free</a>
          </div>

          <?php if ($error): ?><div class="alert alert-error"><?php echo $error; ?></div><?php endif; ?>
          <?php if ($success_msg): ?><div class="alert alert-success"><?php echo sanitize($success_msg); ?></div><?php endif; ?>
          <?php if (!$conn): ?><div class="alert alert-error" style="font-size:12px"><i class="fa-solid fa-circle-exclamation"></i> Database not connected. Check includes/config.php credentials.</div><?php endif; ?>

          <?php echo google_button('employer', 'Continue with Google', $next_driver_id); ?>
          <?php echo google_divider(); ?>

          <form method="POST">
            <div class="form-group">
              <label>Email *</label>
              <input type="email" name="email" class="input" required placeholder="you@company.ng">
            </div>
            <div class="form-group">
              <label>Password *</label>
              <input type="password" name="password" class="input" required>
            </div>
            <?php if ($next_driver_id): ?>
              <input type="hidden" name="next_driver_id" value="<?php echo $next_driver_id; ?>">
              <div class="alert alert-info" style="font-size:12px">After login you'll be returned to driver #<?php echo $next_driver_id; ?> to unlock contact.</div>
            <?php endif; ?>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
              <label class="check-group" style="font-size:13px"><input type="checkbox" name="remember" value="1"> Remember me</label>
              <a href="employer-forgot.php" style="font-size:12px;color:var(--primary)">Forgot password?</a>
            </div>
            <button type="submit" name="do_login" class="btn btn-primary btn-block btn-lg"><i class="fa-solid fa-right-to-bracket"></i> Login</button>
          </form>

          <div style="margin-top:16px;text-align:center;font-size:13px;color:var(--gray-500)">
            New employer? <a href="employer-register.php" style="color:var(--primary);font-weight:600">Register Free — 1 unlock included</a><br>
            <span style="font-size:12px">Driver? <a href="register.php" style="color:var(--primary)">Register as driver</a></span>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
