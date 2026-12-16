<?php
$page_title = 'Driver Forgot Password';
require_once 'includes/header.php';

$sent = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_forgot'])) {
    $email = trim($_POST['email'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (!$conn) {
        $error = 'Database not connected. Please contact support.';
    } else {
        $token = driver_create_reset_token($conn, $email);
        if ($token) {
            $safe = mysqli_real_escape_string($conn, $email);
            $r = @mysqli_fetch_assoc(mysqli_query($conn, "SELECT full_name FROM drivers WHERE email='$safe' LIMIT 1"));
            send_driver_reset_email($email, $r['full_name'] ?? 'Driver', $token);
        }
        // Always show the same message (no email enumeration)
        $sent = true;
    }
}
?>
<section class="section" style="padding-top:40px">
  <div class="container">
    <div class="form-wrap" style="max-width:440px;margin:0 auto">
      <div class="form-card" style="padding:32px" data-aos="fade-up">
        <div style="text-align:center;margin-bottom:24px">
          <div style="width:56px;height:56px;border-radius:14px;background:#FEF3C7;color:#92400E;display:grid;place-items:center;margin:0 auto 14px;font-size:24px"><i class="fa-solid fa-key"></i></div>
          <h2 style="margin:0 0 6px">Forgot Password</h2>
          <p style="color:var(--gray-500);font-size:13px;margin:0">Enter your driver account email and we'll send a reset link.</p>
        </div>

        <?php if ($sent): ?>
          <div class="alert alert-success" style="font-size:13px">
            <i class="fa-solid fa-check"></i> If that email is registered, a password reset link has been sent. The link works for 1 hour.
          </div>
          <?php require_once __DIR__ . '/includes/check-email-notice.php'; echo sh_check_email_notice('Reset your SpringHire password'); ?>
          <div style="text-align:center;margin-top:18px;font-size:13px;color:var(--gray-500)">
            <a href="driver-login.php" style="color:var(--primary);font-weight:600">← Back to Login</a>
          </div>
        <?php else: ?>
          <?php if ($error): ?>
            <div class="alert alert-danger" style="font-size:13px;margin-bottom:14px"><?php echo sanitize($error); ?></div>
          <?php endif; ?>
          <form method="POST">
            <div class="form-group">
              <label>Email Address</label>
              <input type="email" name="email" class="input" required placeholder="you@example.com">
            </div>
            <button type="submit" name="do_forgot" class="btn btn-primary btn-block"><i class="fa-solid fa-paper-plane"></i> Send Reset Link</button>
          </form>
          <div style="text-align:center;margin-top:18px;font-size:13px;color:var(--gray-500)">
            Remembered your password? <a href="driver-login.php" style="color:var(--primary);font-weight:600">Back to Login</a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php require_once 'includes/footer.php'; ?>
