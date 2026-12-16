<?php
session_start();
require_once '../includes/config.php';

if (isset($_SESSION['admin_logged'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $db_ok = false;

    if ($conn && $username !== '' && $password !== '') {
        $stmt = mysqli_prepare($conn, "SELECT id, username, password FROM admins WHERE username=? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $username);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($row = mysqli_fetch_assoc($res)) {
                if (password_verify($password, $row['password'])) {
                    $db_ok = true;
                }
            }
            mysqli_stmt_close($stmt);
        }
    }

    if ($db_ok) {
        session_regenerate_id(true);
        $_SESSION['admin_logged'] = true;
        $_SESSION['admin_username'] = $username;
        if (isset($conn) && $conn && function_exists('audit_log')) {
            audit_log($conn, 'admin_login', $username);
        }
        header('Location: dashboard.php');
        exit;
    } else {
        $error = 'Invalid username or password.';
        // Small delay to slow brute-force attempts
        usleep(300000);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Login - SpringHire</title>
<link rel="icon" type="image/svg+xml" href="/images/favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="/images/favicon-32.png">
<link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
<meta name="theme-color" content="#0F3BFF">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../css/style.css">
<style>
.login-wrap{min-height:100vh;display:grid;place-items:center;background:radial-gradient(800px 400px at 20% -10%, #E8ECFF 0%, transparent 60%), radial-gradient(600px 300px at 90% 10%, #FFF7CE 0%, transparent 60%), #F9FAFB;padding:20px}
.login-card{width:100%;max-width:420px;background:white;border:1px solid var(--gray-100);border-radius:20px;box-shadow:0 20px 50px rgba(15,26,46,.08);padding:32px}
</style>
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <div style="display:flex;align-items:center;gap:12px;margin-bottom:22px">
      <div class="logo-mark" style="width:44px;height:44px"><i class="fa-solid fa-bolt"></i></div>
      <div>
        <div style="font-weight:800;font-size:16px">SpringHire</div>
        <div style="font-size:12px;font-weight:800;letter-spacing:.12em;color:var(--primary)">ADMIN</div>
      </div>
    </div>
    <h2 style="font-size:22px;margin-bottom:6px">Admin Login</h2>
    <p style="font-size:13.5px;color:var(--gray-600);margin-bottom:18px">Sign in with your administrator credentials</p>
    <?php if ($error): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <form method="POST" autocomplete="off">
      <div class="form-group">
        <label>Username</label>
        <input type="text" name="username" class="input" required autocomplete="username" autofocus>
      </div>
      <div class="form-group">
        <label>Password</label>
        <input type="password" name="password" class="input" required autocomplete="current-password">
      </div>
      <button type="submit" class="btn btn-primary btn-block btn-lg"><i class="fa-solid fa-right-to-bracket"></i> Login</button>
    </form>
    <div style="margin-top:16px;text-align:center"><a href="../index.php" class="small" style="color:var(--gray-500)"><i class="fa-solid fa-arrow-left"></i> Back to website</a></div>
  </div>
</div>
</body>
</html>
