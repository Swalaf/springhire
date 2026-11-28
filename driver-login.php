<?php
if (session_status() === PHP_SESSION_NONE) session_start();

$page_title = 'Driver Login';

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/google-auth.php';

$error = '';
$success_msg = '';
if (!empty($_SESSION['google_error'])) { $error = $_SESSION['google_error']; unset($_SESSION['google_error']); }

// Remember me cookie auto-login
if (!driver_logged_in() && !empty($_COOKIE['driver_remember']) && $conn) {
    $tok = mysqli_real_escape_string($conn, $_COOKIE['driver_remember']);
    $res = @mysqli_query($conn, "SELECT * FROM drivers WHERE remember_token='$tok' AND status != 'suspended' LIMIT 1");
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $_SESSION['driver_id'] = $row['id'];
        $_SESSION['driver_name'] = $row['full_name'];
        $_SESSION['driver_email'] = $row['email'];
        $_SESSION['driver_phone'] = $row['phone'];
        header('Location: driver-dashboard.php');
        exit;
    }
}

// Driver Login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_login'])) {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = !empty($_POST['remember']);

    if ($conn) {
        $stmt = mysqli_prepare($conn, "SELECT * FROM drivers WHERE email=? AND status != 'suspended' LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $email);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($row = mysqli_fetch_assoc($res)) {
                if (password_verify($password, $row['password'])) {
                    $_SESSION['driver_id'] = $row['id'];
                    $_SESSION['driver_name'] = $row['full_name'];
                    $_SESSION['driver_email'] = $row['email'];
                    $_SESSION['driver_phone'] = $row['phone'];

                    if ($remember && $conn) {
                        $token = generate_token();
                        @mysqli_query($conn, "UPDATE drivers SET remember_token='" . mysqli_real_escape_string($conn, $token) . "' WHERE id=" . (int)$row['id']);
                        setcookie('driver_remember', $token, time() + 60 * 60 * 24 * 30, '/', '', isset($_SERVER['HTTPS']), true);
                    }

                    // Audit: driver login
                    audit_log($conn, 'driver_login', $row['email']);
                    header('Location: driver-dashboard.php');
                    exit;
                } else {
                    $error = 'Invalid email or password.';
                }
            } else {
                $error = 'Invalid email or password.';
            }
            mysqli_stmt_close($stmt);
        }
    } else {
        $error = 'Database not connected. Please contact support.';
    }
}

require_once 'includes/header.php';
?>

<section class="section" style="padding-top:40px">
  <div class="container">
    <div class="form-wrap" style="max-width:420px;margin:0 auto">
      <div class="form-card" style="padding:32px" data-aos="fade-up">
        <div style="text-align:center;margin-bottom:24px">
          <div style="width:56px;height:56px;border-radius:14px;background:var(--primary-soft);color:var(--primary);display:grid;place-items:center;margin:0 auto 14px;font-size:24px"><i class="fa-solid fa-id-card"></i></div>
          <h2 style="margin:0 0 6px">Driver Login</h2>
          <p style="color:var(--gray-500);font-size:13px;margin:0">Access your dashboard to track employer activity</p>
        </div>

        <?php if ($error): ?>
          <div class="alert alert-danger" style="margin-bottom:16px;font-size:13px"><?php echo sanitize($error); ?></div>
        <?php endif; ?>

        <?php echo google_button('driver'); ?>
        <?php echo google_divider(); ?>

        <form method="POST" action="">
          <div class="form-group">
            <label>Email Address</label>
            <input type="email" name="email" class="input" required placeholder="you@example.com">
          </div>
          <div class="form-group">
            <label>Password</label>
            <input type="password" name="password" class="input" required placeholder="Enter your password">
          </div>
          <div class="form-group" style="display:flex;align-items:center;gap:8px">
            <input type="checkbox" name="remember" id="remember" style="width:auto">
            <label for="remember" style="margin:0;font-weight:400;font-size:13px">Remember me for 30 days</label>
          </div>
          <button type="submit" name="do_login" class="btn btn-primary btn-block"><i class="fa-solid fa-right-to-bracket"></i> Login</button>
        </form>

        <div style="text-align:center;margin-top:18px;font-size:13px;color:var(--gray-500)">
          <p style="margin:0 0 8px"><a href="driver-forgot.php" style="color:var(--gray-500);font-weight:500">Forgot your password?</a></p>
          <p style="margin:0">Don't have an account? <a href="register.php" style="color:var(--primary);font-weight:600">Register as Driver</a></p>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
