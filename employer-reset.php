<?php
$page_title = 'Reset Password';
require_once 'includes/header.php';

$token = $_GET['token'] ?? $_POST['token'] ?? '';
$msg = '';
$error = '';
$valid = false;

if ($token && $conn) {
    $stmt = mysqli_prepare($conn, "SELECT id FROM employers WHERE reset_token=? AND reset_expires > NOW() LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "s", $token);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res && mysqli_num_rows($res) > 0) $valid = true;
        else $error = 'Invalid or expired token.';
        mysqli_stmt_close($stmt);
    }
} elseif ($token) {
    $error = 'Service temporarily unavailable. Please try again later.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_password'])) {
    $np = $_POST['new_password'] ?? '';
    $cp = $_POST['confirm_password'] ?? '';
    if (strlen($np) < 6) { $error = 'Min 6 characters.'; $valid = true; }
    elseif ($np !== $cp) { $error = 'Passwords do not match.'; $valid = true; }
    else {
        if ($conn) {
            $hash = password_hash($np, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, "UPDATE employers SET password=?, reset_token=NULL, reset_expires=NULL WHERE reset_token=?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "ss", $hash, $token);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        }
        $msg = 'Password updated. You can now login.';
        $valid = false;
    }
}
?>
<section class="section">
  <div class="container">
    <div class="form-wrap" style="max-width:420px">
      <div class="form-card" style="padding:28px">
        <h2>Reset Password</h2>
        <?php if ($msg): ?><div class="alert alert-success"><?php echo sanitize($msg); ?></div><a href="login.php" class="btn btn-primary btn-block">Login</a><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?php echo sanitize($error); ?></div><?php endif; ?>
        <?php if ($valid): ?>
        <form method="POST">
          <input type="hidden" name="token" value="<?php echo sanitize($token); ?>">
          <div class="form-group"><label>New Password</label><input type="password" name="new_password" class="input" required minlength="6"></div>
          <div class="form-group"><label>Confirm</label><input type="password" name="confirm_password" class="input" required></div>
          <button type="submit" class="btn btn-primary btn-block">Update Password</button>
        </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php require_once 'includes/footer.php'; ?>
