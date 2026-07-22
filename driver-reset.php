<?php
$page_title = 'Reset Driver Password';
require_once 'includes/header.php';

$token = $_GET['token'] ?? $_POST['token'] ?? '';
$error = '';
$success = false;
$valid_token = false;
$reset_driver = null;

if (empty($token)) {
    $error = 'Invalid or missing reset token.';
} elseif (!$conn) {
    $error = 'Database not connected. Please contact support.';
} else {
    $reset_driver = driver_verify_reset_token($conn, $token);
    if (!$reset_driver) {
        $error = 'This reset link is invalid or has expired. Please request a new one.';
    } else {
        $valid_token = true;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid_token && isset($_POST['do_reset'])) {
    $new = $_POST['password'] ?? '';
    $confirm = $_POST['confirm'] ?? '';
    if (strlen($new) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($new !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $safe = mysqli_real_escape_string($conn, $hash);
        @mysqli_query($conn, "UPDATE drivers SET password='$safe' WHERE id=" . (int)$reset_driver['id']);
        driver_clear_reset_token($conn, $reset_driver['id']);
        $success = true;
    }
}
?>
<section class="section" style="padding-top:40px">
  <div class="container">
    <div class="form-wrap" style="max-width:440px;margin:0 auto">
      <div class="form-card" style="padding:32px" data-aos="fade-up">
        <div style="text-align:center;margin-bottom:24px">
          <div style="width:56px;height:56px;border-radius:14px;background:var(--primary-soft);color:var(--primary);display:grid;place-items:center;margin:0 auto 14px;font-size:24px"><i class="fa-solid fa-shield-halved"></i></div>
          <h2 style="margin:0 0 6px">Set New Password</h2>
          <?php if ($valid_token): ?>
            <p style="color:var(--gray-500);font-size:13px;margin:0">Hello <?php echo sanitize(get_first_name($reset_driver['full_name'])); ?>, enter a new password for your account.</p>
          <?php endif; ?>
        </div>

        <?php if ($success): ?>
          <div class="alert alert-success" style="font-size:13px"><i class="fa-solid fa-check"></i> Your password has been reset. You can now log in with your new password.</div>
          <div style="text-align:center;margin-top:14px">
            <a href="driver-login.php" class="btn btn-primary btn-block"><i class="fa-solid fa-right-to-bracket"></i> Go to Login</a>
          </div>
        <?php elseif (!$valid_token): ?>
          <div class="alert alert-danger" style="font-size:13px"><?php echo sanitize($error); ?></div>
          <div style="text-align:center;margin-top:14px">
            <a href="driver-forgot.php" class="btn btn-dark btn-block"><i class="fa-solid fa-arrow-left"></i> Request a New Link</a>
          </div>
        <?php else: ?>
          <?php if ($error): ?>
            <div class="alert alert-danger" style="font-size:13px;margin-bottom:14px"><?php echo sanitize($error); ?></div>
          <?php endif; ?>
          <form method="POST">
            <input type="hidden" name="token" value="<?php echo sanitize($token); ?>">
            <div class="form-group">
              <label>New Password *</label>
              <input type="password" name="password" class="input" required minlength="6" placeholder="At least 6 characters">
            </div>
            <div class="form-group">
              <label>Confirm Password *</label>
              <input type="password" name="confirm" class="input" required minlength="6" placeholder="Repeat the new password">
            </div>
            <button type="submit" name="do_reset" class="btn btn-primary btn-block"><i class="fa-solid fa-key"></i> Reset Password</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php require_once 'includes/footer.php'; ?>
