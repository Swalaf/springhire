<?php
session_start();
if (!isset($_SESSION['admin_logged'])) {
    header('Location: login.php');
    exit;
}
require_once '../includes/config.php';
require_once '../includes/functions.php';

$message = '';

if ($conn) {
    if (isset($_GET['approve'])) {
        $id = (int)$_GET['approve'];
        $ob = @mysqli_fetch_assoc(@mysqli_query($conn, "SELECT onboarding_step FROM drivers WHERE id=$id"));
    }
    if (isset($_GET['approve']) && (int)($ob['onboarding_step'] ?? 0) > 0) {
        $message = "Driver #$id has not finished signing up yet (stopped at step " . (int)$ob['onboarding_step'] . " of 4), so they cannot be approved.";
    } elseif (isset($_GET['approve'])) {
        $id = (int)$_GET['approve'];
        $stmt = mysqli_prepare($conn, "UPDATE drivers SET status='approved' WHERE id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        update_profile_completion($conn, $id);
        audit_log($conn, 'driver_approval', "Driver #$id approved");
        send_notification($conn, $id, 'driver', 'profile_approved', 'Your profile is approved!', 'You are now visible to employers. Complete your profile to 80%+ for best results.', 'driver-dashboard.php');
        $message = "Driver #$id approved.";
    }
    if (isset($_GET['reject'])) {
        $id = (int)$_GET['reject'];
        $stmt = mysqli_prepare($conn, "UPDATE drivers SET status='rejected' WHERE id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        audit_log($conn, 'driver_rejection', "Driver #$id rejected");
        $message = "Driver #$id rejected.";
    }
    if (isset($_GET['suspend'])) {
        $id = (int)$_GET['suspend'];
        $stmt = mysqli_prepare($conn, "UPDATE drivers SET status='suspended', incident_status='Suspended' WHERE id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        audit_log($conn, 'driver_suspension', "Driver #$id suspended");
        $message = "Driver #$id suspended.";
    }
    if (isset($_GET['feature'])) {
        $id = (int)$_GET['feature'];
        $exp = trim($_GET['expires'] ?? '');
        $stmt = mysqli_prepare($conn, "SELECT featured FROM drivers WHERE id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $cur = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($stmt);
        }
        if ($cur && (int)$cur['featured'] === 1) {
            $stmt = mysqli_prepare($conn, "UPDATE drivers SET featured=0, featured_expires=NULL WHERE id=?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "i", $id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            $message = "Featured disabled for #$id.";
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE drivers SET featured=1, featured_expires=? WHERE id=?");
            if ($stmt) {
                $exp_val = $exp !== '' ? $exp : null;
                mysqli_stmt_bind_param($stmt, "si", $exp_val, $id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            $message = "Featured enabled for #$id" . ($exp ? " until $exp" : "") . ".";
        }
    }
    if (isset($_POST['set_featured'])) {
        $id = (int)$_POST['driver_id'];
        $enable = isset($_POST['featured']) ? 1 : 0;
        $exp = trim($_POST['featured_expires'] ?? '');
        if ($enable) {
            $stmt = mysqli_prepare($conn, "UPDATE drivers SET featured=1, featured_expires=? WHERE id=?");
            if ($stmt) {
                $exp_val = $exp !== '' ? $exp : null;
                mysqli_stmt_bind_param($stmt, "si", $exp_val, $id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            $message = "Featured+ set for #$id.";
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE drivers SET featured=0, featured_expires=NULL WHERE id=?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "i", $id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            $message = "Featured+ disabled for #$id.";
        }
        header("Location: drivers.php?view=$id");
        exit;
    }
    if (isset($_GET['verified_plus'])) {
        $id = (int)$_GET['verified_plus'];
        $stmt = mysqli_prepare($conn, "UPDATE drivers SET verified_plus = IF(verified_plus=1,0,1) WHERE id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        $message = "Verified+ toggled for #$id.";
    }
    if (isset($_GET['incident']) && isset($_GET['id'])) {
        $id = (int)$_GET['id'];
        $inc = $_GET['incident'];
        $allowed = ['No Incident','Pending Review','Verified Incident','Suspended'];
        if (in_array($inc, $allowed)) {
            $stmt = mysqli_prepare($conn, "UPDATE drivers SET incident_status=? WHERE id=?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "si", $inc, $id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            if ($inc === 'Suspended') {
                $stmt = mysqli_prepare($conn, "UPDATE drivers SET status='suspended' WHERE id=?");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "i", $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
            }
            $message = "Incident status updated for #$id.";
        }
    }
    // Edit driver
    if (isset($_POST['edit_driver'])) {
        $id = (int)$_POST['driver_id'];
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $driver_type = trim($_POST['driver_type'] ?? '');
        $state = trim($_POST['state'] ?? '');
        $lga = trim($_POST['lga'] ?? '');
        $years = (int)($_POST['years_experience'] ?? 0);
        $salary = (float)($_POST['salary_expectation'] ?? 0);
        $emp = trim($_POST['employment_preference'] ?? 'Either');
        $license = trim($_POST['license_class'] ?? '');
        $nin = trim($_POST['nin'] ?? '');
        $emergency = trim($_POST['emergency_contact'] ?? '');
        $status = $_POST['status'] ?? 'pending';
        $stmt = mysqli_prepare($conn, "UPDATE drivers SET full_name=?, email=?, phone=?, driver_type=?, state=?, lga=?, years_experience=?, salary_expectation=?, employment_preference=?, license_class=?, nin=?, emergency_contact=?, status=? WHERE id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ssssssidsssssi", $full_name, $email, $phone, $driver_type, $state, $lga, $years, $salary, $emp, $license, $nin, $emergency, $status, $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            update_profile_completion($conn, $id);
            $message = "Driver #$id updated.";
            header("Location: drivers.php?view=$id");
            exit;
        }
    }
    if (isset($_GET['delete'])) {
        $id = (int)$_GET['delete'];
        $stmt = mysqli_prepare($conn, "SELECT passport_photo, drivers_licence, utility_bill, selfie FROM drivers WHERE id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($res && $row = mysqli_fetch_assoc($res)) {
                foreach ($row as $file) {
                    if ($file) {
                        $path = __DIR__ . '/../uploads/' . $file;
                        if (file_exists($path)) @unlink($path);
                    }
                }
            }
            mysqli_stmt_close($stmt);
        }
        $stmt = mysqli_prepare($conn, "DELETE FROM drivers WHERE id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        audit_log($conn, 'driver_deletion', "Driver #$id deleted");
        $message = "Driver #$id deleted.";
    }
}

$filter = $_GET['filter'] ?? 'all';
$search = trim($_GET['search'] ?? '');
$order = $_GET['order'] ?? 'newest';
$f_type = trim($_GET['driver_type'] ?? '');
$f_state = trim($_GET['state'] ?? '');
$f_score = (int)($_GET['score_min'] ?? 0);
$f_exp = (int)($_GET['exp_min'] ?? 0);
$f_vplus = isset($_GET['verified_plus_only']) ? 1 : 0;

$where = "1=1";
if ($filter === 'pending') $where .= " AND status='pending'";
if ($filter === 'approved') $where .= " AND status='approved'";
if ($filter === 'rejected') $where .= " AND status='rejected'";
if ($filter === 'suspended') $where .= " AND status='suspended'";
if ($filter === 'low') $where .= " AND risk_level='LOW'";
if ($filter === 'high') $where .= " AND risk_level='HIGH'";
if ($filter === 'featured') $where .= " AND featured=1";
if ($filter === 'incomplete') $where .= " AND (profile_completion < 80 OR profile_completion IS NULL)";

$params = [];
$types = '';
if ($f_type !== '' && $conn) { $where .= " AND driver_type=?"; $params[] = $f_type; $types .= 's'; }
if ($f_state !== '' && $conn) { $where .= " AND state=?"; $params[] = $f_state; $types .= 's'; }
if ($f_score > 0) { $where .= " AND overall_score >= ?"; $params[] = $f_score; $types .= 'i'; }
if ($f_exp > 0) { $where .= " AND years_experience >= ?"; $params[] = $f_exp; $types .= 'i'; }
if ($f_vplus) { $where .= " AND verified_plus=1"; }

$order_sql = "created_at DESC";
if ($order === 'highest') $order_sql = "overall_score DESC";
if ($order === 'lowest') $order_sql = "overall_score ASC";
if ($order === 'experience') $order_sql = "years_experience DESC";

$drivers = [];
if ($conn) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM drivers WHERE $where ORDER BY $order_sql LIMIT 100");
    if ($stmt) {
        if (!empty($params)) {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) $drivers[] = $r;
        mysqli_stmt_close($stmt);
    }
}

$view = null;
$edit_mode = isset($_GET['edit']);
if (isset($_GET['view']) && $conn) {
    $id = (int)$_GET['view'];
    $stmt = mysqli_prepare($conn, "SELECT * FROM drivers WHERE id=? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) $view = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
    }
    if ($view) update_profile_completion($conn, $id);
    // refresh after completion update
    if ($view) {
        $stmt = mysqli_prepare($conn, "SELECT * FROM drivers WHERE id=? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            if ($res) $view = mysqli_fetch_assoc($res);
            mysqli_stmt_close($stmt);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Drivers - SpringHire Admin</title>
<link rel="icon" type="image/svg+xml" href="/images/favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="/images/favicon-32.png">
<link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
<meta name="theme-color" content="#0F3BFF">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="admin-shell">
  <div class="admin-mobile-header">
    <div class="brand"><i class="fa-solid fa-bolt"></i> SpringHire Admin</div>
    <button class="admin-mobile-toggle" id="adminMobileToggle" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
  </div>
  <aside class="admin-sidebar" id="adminSidebar">
    <div class="admin-brand">
      <div class="logo-mark" style="background:var(--primary)"><i class="fa-solid fa-bolt"></i></div>
      <div><div style="font-weight:800">SpringHire</div><div style="font-size:11px;letter-spacing:.12em;color:var(--accent);font-weight:800">ADMIN</div></div>
    </div>
    <nav class="admin-nav">
      <a href="dashboard.php"><i class="fa-solid fa-gauge"></i> Dashboard</a>
      <a href="drivers.php" class="active"><i class="fa-solid fa-id-card"></i> Drivers</a>
      <a href="employers.php"><i class="fa-solid fa-building"></i> Employers</a>
      <a href="revenue.php"><i class="fa-solid fa-chart-line"></i> Revenue</a>
      <a href="incidents.php"><i class="fa-solid fa-triangle-exclamation"></i> Incidents</a>
      <a href="reviews.php"><i class="fa-solid fa-star"></i> Reviews</a>
      <a href="unlocks.php"><i class="fa-solid fa-lock-open"></i> Unlocks</a>
      <a href="jobs.php"><i class="fa-solid fa-briefcase"></i> Jobs</a>
      <a href="messages.php"><i class="fa-solid fa-envelope"></i> Messages</a>
      <a href="traffic.php"><i class="fa-solid fa-chart-line"></i> Traffic</a>
        <a href="audit-log.php"><i class="fa-solid fa-clipboard-list"></i> Audit Log</a>
      <a href="system-health.php"><i class="fa-solid fa-heart-pulse"></i> System Health</a>
      <a href="settings.php"><i class="fa-solid fa-sliders"></i> Settings</a>
      <a href="backup.php"><i class="fa-solid fa-database"></i> Backup</a>
      <a href="view-website.php"><i class="fa-solid fa-eye"></i> View Website As</a>
      <a href="../index.php" target="_blank"><i class="fa-solid fa-globe"></i> View Website</a>
      <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </nav>
  </aside>
  <main class="admin-main">
    <?php if ($view): ?>
    <div class="admin-top">
      <div>
        <a href="drivers.php" style="font-size:12px;color:var(--gray-500)"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <h2 style="font-size:22px;font-weight:800;margin-top:4px"><?php echo sanitize($view['full_name']); ?></h2>
        <p style="font-size:12px;color:var(--gray-500)">#<?php echo $view['id']; ?> • <?php echo sanitize($view['driver_type']); ?> • <?php echo sanitize($view['lga']); ?>, <?php echo sanitize($view['state']); ?></p>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap">
        <a href="drivers.php?approve=<?php echo $view['id']; ?>&view=<?php echo $view['id']; ?>" class="btn btn-dark btn-sm"><i class="fa-solid fa-check"></i> Approve</a>
        <a href="drivers.php?reject=<?php echo $view['id']; ?>&view=<?php echo $view['id']; ?>" class="btn btn-white btn-sm">Reject</a>
        <form method="POST" action="impersonate.php" style="display:inline">
          <input type="hidden" name="user_type" value="driver">
          <input type="hidden" name="user_id" value="<?php echo (int)$view['id']; ?>">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrf_token()); ?>">
          <button type="submit" class="btn btn-sm" style="background:#0F3BFF;color:white;border:1px solid #0F3BFF"><i class="fa-solid fa-user-secret"></i> Login As Driver</button>
        </form>
        <a href="drivers.php?suspend=<?php echo $view['id']; ?>&view=<?php echo $view['id']; ?>" class="btn btn-sm" style="background:#FEF3C7;color:#92400E;border:1px solid #FDE68A">Suspend</a>
        <a href="drivers.php?view=<?php echo $view['id']; ?>&edit=1" class="btn btn-white btn-sm"><i class="fa-solid fa-pen"></i> Edit</a>
        <a href="drivers.php?verified_plus=<?php echo $view['id']; ?>&view=<?php echo $view['id']; ?>" class="btn btn-white btn-sm"><?php echo $view['verified_plus']?'Remove V+':'Verified+'; ?></a>
        <a href="drivers.php?delete=<?php echo $view['id']; ?>" onclick="return confirm('Delete?')" class="btn btn-sm" style="background:#FEE2E2;color:#991B1B;border:1px solid #FECACA"><i class="fa-solid fa-trash"></i></a>
      </div>
    </div>
    <?php if ($message): ?><div class="alert alert-success"><?php echo sanitize($message); ?></div><?php endif; ?>

    <?php
      $pct = profile_completion($view);
      $missing = profile_missing_fields($view);
    ?>
    <div class="form-card" style="padding:14px 18px;margin-bottom:14px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
      <div>
        <div class="label-sm">Profile Completion</div>
        <div style="display:flex;align-items:center;gap:10px;margin-top:4px">
          <div class="score-mini" style="width:140px"><div class="score-mini-fill" style="width:<?php echo $pct; ?>%;background:<?php echo $pct>=80?'var(--success)':'var(--warning)'; ?>"></div></div>
          <strong style="color:<?php echo $pct>=80?'var(--success)':'var(--warning)'; ?>"><?php echo $pct; ?>%</strong>
          <?php if ($pct < 80): ?><span class="badge badge-medium">Hidden from marketplace (&lt;80%)</span><?php else: ?><span class="badge badge-low">Marketplace eligible</span><?php endif; ?>
        </div>
        <?php if (!empty($missing)): ?>
        <div style="font-size:12px;color:var(--gray-600);margin-top:8px"><strong>Missing:</strong> <?php echo sanitize(implode(', ', $missing)); ?></div>
        <?php endif; ?>
      </div>
      <form method="POST" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap">
        <input type="hidden" name="driver_id" value="<?php echo (int)$view['id']; ?>">
        <div class="form-group" style="margin:0">
          <label class="check-group"><input type="checkbox" name="featured" value="1" <?php echo !empty($view['featured'])?'checked':''; ?>> Featured+</label>
        </div>
        <div class="form-group" style="margin:0">
          <label style="font-size:11px">Expiry Date</label>
          <input type="date" name="featured_expires" class="input" style="padding:8px;width:150px" value="<?php echo sanitize($view['featured_expires'] ?? ''); ?>">
        </div>
        <button type="submit" name="set_featured" class="btn btn-dark btn-sm">Save Featured</button>
      </form>
    </div>

    <?php if ($edit_mode): ?>
    <div class="form-card" style="padding:20px;margin-bottom:14px">
      <h3 style="font-size:14px;margin-bottom:12px">Edit Driver</h3>
      <form method="POST">
        <input type="hidden" name="driver_id" value="<?php echo (int)$view['id']; ?>">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
          <div class="form-group"><label>Full Name</label><input type="text" name="full_name" class="input" value="<?php echo sanitize($view['full_name']); ?>" required></div>
          <div class="form-group"><label>Email</label><input type="email" name="email" class="input" value="<?php echo sanitize($view['email']); ?>" required></div>
          <div class="form-group"><label>Phone</label><input type="text" name="phone" class="input" value="<?php echo sanitize($view['phone']); ?>" required></div>
          <div class="form-group"><label>Driver Type</label>
            <select name="driver_type" class="input"><?php foreach (DRIVER_TYPES as $t): ?><option value="<?php echo sanitize($t); ?>" <?php echo $view['driver_type']===$t?'selected':''; ?>><?php echo sanitize($t); ?></option><?php endforeach; ?></select>
          </div>
          <div class="form-group"><label>State</label><input type="text" name="state" class="input" value="<?php echo sanitize($view['state']); ?>"></div>
          <div class="form-group"><label>LGA</label><input type="text" name="lga" class="input" value="<?php echo sanitize($view['lga']); ?>"></div>
          <div class="form-group"><label>Years Experience</label><input type="number" name="years_experience" class="input" value="<?php echo (int)$view['years_experience']; ?>"></div>
          <div class="form-group"><label>Salary Expectation</label><input type="number" name="salary_expectation" class="input" value="<?php echo (float)$view['salary_expectation']; ?>"></div>
          <div class="form-group"><label>Employment Preference</label>
            <select name="employment_preference" class="input">
              <?php foreach (['Salary','Remittance','Either'] as $e): ?><option <?php echo $view['employment_preference']===$e?'selected':''; ?>><?php echo $e; ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label>License Class</label><input type="text" name="license_class" class="input" value="<?php echo sanitize($view['license_class']); ?>"></div>
          <div class="form-group"><label>NIN</label><input type="text" name="nin" class="input" value="<?php echo sanitize($view['nin']); ?>"></div>
          <div class="form-group"><label>Emergency Contact</label><input type="text" name="emergency_contact" class="input" value="<?php echo sanitize($view['emergency_contact']); ?>"></div>
          <div class="form-group"><label>Status</label>
            <select name="status" class="input">
              <?php foreach (['pending','approved','rejected','suspended'] as $s): ?><option value="<?php echo $s; ?>" <?php echo $view['status']===$s?'selected':''; ?>><?php echo $s; ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div style="margin-top:12px;display:flex;gap:8px">
          <button type="submit" name="edit_driver" class="btn btn-primary btn-sm">Save Changes</button>
          <a href="drivers.php?view=<?php echo $view['id']; ?>" class="btn btn-white btn-sm">Cancel</a>
        </div>
      </form>
    </div>
    <?php endif; ?>

    <div style="display:grid;grid-template-columns:1fr 360px;gap:16px">
      <div>
        <div class="form-card" style="padding:20px;margin-bottom:14px">
          <h3 style="font-size:14px;margin-bottom:12px">Contact & Identity</h3>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;font-size:13px">
            <div><span class="label-sm">Phone</span><?php echo sanitize($view['phone']); ?></div>
            <div><span class="label-sm">Email</span><?php echo sanitize($view['email']); ?></div>
            <div><span class="label-sm">NIN</span><?php echo sanitize($view['nin']); ?></div>
            <div><span class="label-sm">Emergency</span><?php echo sanitize($view['emergency_contact']); ?></div>
            <div><span class="label-sm">DOB / Gender</span><?php echo sanitize($view['dob']); ?> / <?php echo sanitize($view['gender']); ?></div>
            <div><span class="label-sm">License Class</span><?php echo sanitize($view['license_class']); ?></div>
            <div><span class="label-sm">Salary / Pref</span><?php echo format_naira($view['salary_expectation']); ?> / <?php echo sanitize($view['employment_preference']); ?></div>
            <div><span class="label-sm">Experience</span><?php echo (int)$view['years_experience']; ?> yrs</div>
            <div><span class="label-sm">Preferred Work</span><?php echo sanitize($view['preferred_work_lga']); ?>, <?php echo sanitize($view['preferred_work_state']); ?></div>
            <div><span class="label-sm">Relocate</span><?php echo $view['willing_to_relocate']?'Yes':'No'; ?></div>
          </div>
        </div>
        <div class="form-card" style="padding:20px;margin-bottom:14px">
          <h3 style="font-size:14px;margin-bottom:12px">Documents</h3>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
            <?php
            $docs = ['passport_photo'=>'Passport','drivers_licence'=>'Licence','utility_bill'=>'Utility Bill','selfie'=>'Selfie'];
            foreach ($docs as $key=>$label):
              $file = $view[$key] ?? '';
              $exists = $file && file_exists(__DIR__.'/../uploads/'.$file);
            ?>
            <div style="border:1px solid var(--gray-100);border-radius:10px;padding:10px">
              <div class="label-sm"><?php echo $label; ?></div>
              <?php if ($exists):
                $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg','jpeg','png','webp'])): ?>
                <img src="../uploads/<?php echo sanitize($file); ?>" style="width:100%;height:120px;object-fit:cover;border-radius:8px;margin-top:6px">
                <?php else: ?>
                <a href="../uploads/<?php echo sanitize($file); ?>" target="_blank" class="btn btn-white btn-sm" style="margin-top:6px">Open PDF</a>
                <?php endif; else: ?>
                <div style="font-size:12px;color:var(--gray-400);padding:16px;text-align:center">No file</div>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="form-card" style="padding:20px">
          <h3 style="font-size:14px;margin-bottom:10px">Verified Incident Register</h3>
          <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">
            <?php foreach (['No Incident','Pending Review','Verified Incident','Suspended'] as $inc): ?>
            <a href="drivers.php?id=<?php echo $view['id']; ?>&incident=<?php echo urlencode($inc); ?>&view=<?php echo $view['id']; ?>"
               class="btn btn-sm <?php echo ($view['incident_status']??'')===$inc?'btn-dark':'btn-white'; ?>" style="font-size:11px"><?php echo $inc; ?></a>
            <?php endforeach; ?>
          </div>
          <div style="font-size:12px;color:var(--gray-600)">Current: <strong><?php echo sanitize($view['incident_status'] ?? 'No Incident'); ?></strong> — Admin only. Never automatic.</div>
        </div>
      </div>
      <div>
        <div class="form-card" style="padding:18px">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
            <div>
              <div class="label-sm">SpringTrust™</div>
              <div style="font-size:18px;font-weight:800"><?php echo (int)$view['overall_score']; ?>/100</div>
            </div>
            <div class="score-ring" style="--pct:<?php echo (int)$view['overall_score']; ?>%"><span><?php echo (int)$view['overall_score']; ?></span></div>
          </div>
          <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px">
            <?php echo get_risk_badge($view['risk_level']); ?>
            <?php echo get_recommendation_badge($view['recommendation']); ?>
            <span class="badge <?php echo $view['status']=='approved'?'badge-low':($view['status']=='pending'?'badge-medium':'badge-high'); ?>" style="text-transform:uppercase"><?php echo $view['status']; ?></span>
          </div>
          <?php
          $traits = ['Integrity'=>$view['integrity_score'],'Reliability'=>$view['reliability_score'],'Professionalism'=>$view['professionalism_score'],'Customer Care'=>$view['customer_care_score'],'Financial'=>$view['financial_score'],'Responsibility'=>$view['responsibility_score'],'Experience'=>$view['experience_score']];
          foreach ($traits as $n=>$s): $c=get_score_color($s); ?>
          <div style="margin-bottom:8px">
            <div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:2px"><span style="font-weight:600"><?php echo $n; ?></span><span style="color:<?php echo $c; ?>;font-weight:700"><?php echo (int)$s; ?>%</span></div>
            <div class="score-mini"><div class="score-mini-fill" style="width:<?php echo (int)$s; ?>%;background:<?php echo $c; ?>"></div></div>
          </div>
          <?php endforeach; ?>
          <div style="margin-top:12px;padding:10px;background:var(--gray-50);border-radius:10px;font-size:11px">
            <strong>Raw answers:</strong>
            <pre style="white-space:pre-wrap;word-break:break-word;margin-top:4px"><?php echo sanitize($view['assessment_answers'] ?? '—'); ?></pre>
          </div>
        </div>
      </div>
    </div>

    <?php else: ?>
    <div class="admin-top">
      <div>
        <h2 style="font-size:22px;font-weight:800">Drivers</h2>
        <p style="font-size:12px;color:var(--gray-500)">Approve, reject, suspend, feature, manage incidents</p>
      </div>
    </div>
    <?php if ($message): ?><div class="alert alert-success"><?php echo sanitize($message); ?></div><?php endif; ?>

    <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;background:white;padding:12px;border:1px solid var(--gray-100);border-radius:12px">
      <input type="text" name="search" value="<?php echo sanitize($search); ?>" placeholder="Search name, phone, state..." class="input" style="max-width:180px;padding:8px 12px">
      <select name="filter" class="input" style="max-width:130px;padding:8px 12px">
        <option value="all">All Status</option>
        <option value="pending" <?php echo $filter=='pending'?'selected':''; ?>>Pending</option>
        <option value="approved" <?php echo $filter=='approved'?'selected':''; ?>>Approved</option>
        <option value="rejected" <?php echo $filter=='rejected'?'selected':''; ?>>Rejected</option>
        <option value="suspended" <?php echo $filter=='suspended'?'selected':''; ?>>Suspended</option>
        <option value="featured" <?php echo $filter=='featured'?'selected':''; ?>>Featured</option>
        <option value="incomplete" <?php echo $filter=='incomplete'?'selected':''; ?>>Incomplete &lt;80%</option>
      </select>
      <select name="driver_type" class="input" style="max-width:140px;padding:8px 12px">
        <option value="">All Types</option>
        <?php foreach (DRIVER_TYPES as $t): ?><option value="<?php echo sanitize($t); ?>" <?php echo $f_type===$t?'selected':''; ?>><?php echo sanitize($t); ?></option><?php endforeach; ?>
      </select>
      <select name="state" class="input" style="max-width:120px;padding:8px 12px">
        <option value="">All States</option>
        <?php foreach (NIGERIA_STATES as $s): ?><option value="<?php echo $s; ?>" <?php echo $f_state===$s?'selected':''; ?>><?php echo $s; ?></option><?php endforeach; ?>
      </select>
      <select name="score_min" class="input" style="max-width:100px;padding:8px 12px">
        <option value="0">Any Score</option>
        <option value="50" <?php echo $f_score==50?'selected':''; ?>>50+</option>
        <option value="65" <?php echo $f_score==65?'selected':''; ?>>65+</option>
        <option value="80" <?php echo $f_score==80?'selected':''; ?>>80+</option>
      </select>
      <select name="exp_min" class="input" style="max-width:100px;padding:8px 12px">
        <option value="0">Any Exp</option>
        <?php for($i=1;$i<=7;$i++): ?><option value="<?php echo $i; ?>" <?php echo $f_exp==$i?'selected':''; ?>><?php echo $i; ?>+ yrs</option><?php endfor; ?>
      </select>
      <label class="check-group" style="font-size:12px"><input type="checkbox" name="verified_plus_only" value="1" <?php echo $f_vplus?'checked':''; ?>> Verified+</label>
      <select name="order" class="input" style="max-width:130px;padding:8px 12px">
        <option value="newest">Newest</option>
        <option value="highest" <?php echo $order=='highest'?'selected':''; ?>>Highest Score</option>
        <option value="lowest" <?php echo $order=='lowest'?'selected':''; ?>>Lowest Score</option>
        <option value="experience" <?php echo $order=='experience'?'selected':''; ?>>Most Exp</option>
      </select>
      <button type="submit" class="btn btn-dark btn-sm">Filter</button>
      <a href="drivers.php" class="btn btn-white btn-sm">Reset</a>
      <span style="margin-left:auto;font-size:12px;color:var(--gray-500);align-self:center"><?php echo count($drivers); ?> found</span>
    </form>

    <div class="table-wrap">
      <table>
        <thead><tr><th>Driver</th><th>Type</th><th>Location</th><th>Score</th><th>Risk</th><th>Status</th><th>Incident</th><th>Actions</th></tr></thead>
        <tbody>
          <?php if (!$conn): ?>
          <tr><td colspan="8" style="padding:20px;text-align:center;color:var(--gray-500)">DB not connected. Import database.sql.</td></tr>
          <?php elseif (empty($drivers)): ?>
          <tr><td colspan="8" style="padding:20px;text-align:center;color:var(--gray-500)">No drivers match</td></tr>
          <?php else: foreach ($drivers as $d): ?>
          <tr>
            <td>
              <div style="font-weight:700"><?php echo sanitize($d['full_name']); ?>
                <?php if ($d['verified_plus']): ?> <span class="badge badge-soft" style="font-size:9px">V+</span><?php endif; ?>
                <?php if ($d['featured']): ?> <i class="fa-solid fa-star" style="color:var(--accent);font-size:10px"></i><?php endif; ?>
              </div>
              <div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($d['phone']); ?></div>
            </td>
            <td style="font-size:12px"><?php echo sanitize($d['driver_type']); ?></td>
            <td style="font-size:12px"><?php echo sanitize($d['lga']); ?>, <?php echo sanitize($d['state']); ?></td>
            <td><span style="font-weight:800;color:<?php echo get_score_color($d['overall_score']); ?>"><?php echo (int)$d['overall_score']; ?></span></td>
            <td><?php echo get_risk_badge($d['risk_level']); ?></td>
            <td><span class="badge <?php echo $d['status']=='approved'?'badge-low':($d['status']=='pending'?'badge-medium':'badge-high'); ?>" style="text-transform:uppercase;font-size:10px"><?php echo $d['status']; ?></span><?php if ((int)($d['onboarding_step'] ?? 0) > 0): ?><br><span class="badge badge-medium" style="font-size:9px;margin-top:3px">Signing up · step <?php echo (int)$d['onboarding_step']; ?>/4</span><?php endif; ?></td>
            <td style="font-size:11px"><?php echo sanitize($d['incident_status'] ?? 'No Incident'); ?></td>
            <td>
              <div style="display:flex;gap:4px;flex-wrap:wrap">
                <a href="drivers.php?view=<?php echo $d['id']; ?>" class="btn btn-white btn-sm" style="padding:5px 7px;font-size:11px"><i class="fa-solid fa-eye"></i></a>
                <?php if ($d['status']!=='approved'): ?><a href="drivers.php?approve=<?php echo $d['id']; ?>&filter=<?php echo $filter; ?>" class="btn btn-dark btn-sm" style="padding:5px 7px;font-size:11px"><i class="fa-solid fa-check"></i></a><?php endif; ?>
                <a href="drivers.php?delete=<?php echo $d['id']; ?>" onclick="return confirm('Delete?')" class="btn btn-sm" style="padding:5px 7px;font-size:11px;background:#FEE2E2;color:#991B1B;border:1px solid #FECACA"><i class="fa-solid fa-trash"></i></a>
              </div>
            </td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </main>
</div>
</body>
</html>
