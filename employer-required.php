<?php
$page_title = 'Unlock Contact — Login Required';
require_once 'includes/header.php';

// Keep intent driver id
$driver_id = (int)($_GET['driver_id'] ?? $_GET['id'] ?? $_POST['driver_id'] ?? 0);
if ($driver_id) {
    $_SESSION['unlock_intent_driver_id'] = $driver_id;
}

// If already logged in, go straight to unlock pricing for that driver
if (employer_logged_in() && $driver_id) {
    header('Location: employer-unlock.php?driver_id='.$driver_id);
    exit;
}
if (employer_logged_in()) {
    header('Location: employer-dashboard.php');
    exit;
}

$driver = null;
if ($conn && $driver_id > 0) {
    $stmt = mysqli_prepare($conn, "SELECT id, full_name, driver_type, state, lga, overall_score FROM drivers WHERE id=? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $driver_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) $driver = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
    }
}
?>

<section class="section">
  <div class="container">
    <div style="max-width:520px;margin:0 auto">
      <div class="form-card" style="padding:28px;text-align:center" data-aos="fade-up">
        <div style="width:72px;height:72px;border-radius:50%;background:var(--primary-light);color:var(--primary);display:grid;place-items:center;margin:0 auto 16px;font-size:28px"><i class="fa-solid fa-lock"></i></div>
        <h2 style="margin-bottom:8px">Need to Contact This Driver?</h2>
        <?php if ($driver): ?>
          <p style="font-size:14px;color:var(--gray-600);margin-bottom:6px">You tried to unlock <strong><?php echo sanitize(get_first_name($driver['full_name'])); ?></strong> — <?php echo sanitize($driver['driver_type']); ?> in <?php echo sanitize($driver['lga']); ?>, <?php echo sanitize($driver['state']); ?></p>
        <?php else: ?>
          <p style="font-size:14px;color:var(--gray-600);margin-bottom:6px">Create your FREE Employer Account to unlock verified driver contacts.</p>
        <?php endif; ?>

        <div style="background:var(--gray-50);border:1px solid var(--gray-100);border-radius:14px;padding:18px;text-align:left;margin:18px 0 20px">
          <div style="font-size:12px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--gray-500);margin-bottom:10px">Free account benefits</div>
          <ul style="list-style:none;display:grid;gap:8px;font-size:14px;color:var(--gray-700)">
            <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Save Drivers</li>
            <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Compare Drivers</li>
            <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Unlock Driver Contacts</li>
            <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Track Hiring History</li>
            <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Employer Dashboard</li>
            <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Hire Verified Drivers Across Nigeria</li>
          </ul>
        </div>

        <div style="display:grid;gap:10px">
          <a href="employer-register.php<?php echo $driver_id ? '?next='.$driver_id : ''; ?>" class="btn btn-primary btn-lg btn-block">Register FREE</a>
          <a href="login.php<?php echo $driver_id ? '?next='.$driver_id : ''; ?>" class="btn btn-white btn-block">Already have an account? Login</a>
        </div>

        <div style="margin-top:14px"><a href="find-drivers.php" style="font-size:13px;color:var(--gray-500)">Browse drivers without account →</a></div>
      </div>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
