<?php
$page_title = 'Forgot Password';
require_once 'includes/header.php';

$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    if ($conn) {
        $stmt = mysqli_prepare($conn, "SELECT id FROM employers WHERE email=? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $email);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($row = mysqli_fetch_assoc($res)) {
                $token = bin2hex(random_bytes(16));
                $exp = date('Y-m-d H:i:s', strtotime('+1 hour'));
                $stmt2 = mysqli_prepare($conn, "UPDATE employers SET reset_token=?, reset_expires=? WHERE id=?");
                if ($stmt2) {
                    mysqli_stmt_bind_param($stmt2, "ssi", $token, $exp, $row['id']);
                    mysqli_stmt_execute($stmt2);
                    mysqli_stmt_close($stmt2);
                }
                $link = BASE_URL . "/employer-reset.php?token=" . urlencode($token);
                send_email($email, 'Password Reset — SpringHire', email_template('Password reset', '<p>Click to reset: <a href="'.$link.'">'.$link.'</a> (valid 1 hour). If you did not request, ignore.</p>'));
                $msg = 'If that email exists, a reset link has been sent.';
            } else {
                $msg = 'If that email exists, a reset link has been sent.';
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
    <div class="form-wrap" style="max-width:420px">
      <div class="form-card" style="padding:28px">
        <h2 style="margin-bottom:10px">Forgot Password</h2>
        <p style="font-size:13px;color:var(--gray-600);margin-bottom:16px">Enter your employer email to receive a reset link.</p>
        <?php if ($msg): ?><div class="alert alert-success"><?php echo sanitize($msg); ?> The link works for 1 hour.</div>
          <?php require_once __DIR__ . '/includes/check-email-notice.php'; echo sh_check_email_notice('Password Reset — SpringHire'); ?>
        <?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?php echo sanitize($error); ?></div><?php endif; ?>
        <form method="POST">
          <div class="form-group">
            <label>Email *</label>
            <input type="email" name="email" class="input" required>
          </div>
          <button type="submit" class="btn btn-primary btn-block">Send Reset Link</button>
        </form>
        <div style="margin-top:14px;text-align:center"><a href="login.php" style="font-size:13px;color:var(--gray-500)">Back to login</a></div>
      </div>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
