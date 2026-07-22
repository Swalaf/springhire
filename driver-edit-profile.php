<?php
$page_title = 'Edit Profile';
require_once 'includes/header.php';

if (!driver_logged_in()) {
    header('Location: driver-login.php');
    exit;
}

$did = (int)$_SESSION['driver_id'];
$driver = null;
$success = false;
$error_msg = '';
$active_tab = $_GET['tab'] ?? 'personal';

if ($conn) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM drivers WHERE id=? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $did);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) $driver = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
    }
}
if (!$driver) {
    echo '<section class="section"><div class="container"><div class="alert alert-danger">Driver record not found.</div></div></section>';
    require_once 'includes/footer.php';
    exit;
}

// Personal info + preferences + address
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_personal'])) {
    $active_tab = 'personal';
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $whatsapp = trim($_POST['whatsapp'] ?? $phone);
    $gender = $_POST['gender'] ?? $driver['gender'];
    $driver_type = $_POST['driver_type'] ?? $driver['driver_type'];
    $years_experience = (int)($_POST['years_experience'] ?? 0);
    $salary_expectation = (float)($_POST['salary_expectation'] ?? 0);
    $employment_preference = $_POST['employment_preference'] ?? $driver['employment_preference'];
    $available_immediately = isset($_POST['available_immediately']) ? 1 : 0;
    $willing_to_relocate = isset($_POST['willing_to_relocate']) ? 1 : 0;
    $can_ride_manual = isset($_POST['can_ride_manual']) ? 1 : 0;
    $can_ride_automatic = isset($_POST['can_ride_automatic']) ? 1 : 0;
    $license_class = trim($_POST['license_class'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $state = trim($_POST['state'] ?? $driver['state']);
    $lga = trim($_POST['lga'] ?? $driver['lga']);
    $emergency_contact = trim($_POST['emergency_contact'] ?? '');

    if (empty($full_name) || empty($email) || empty($phone)) {
        $error_msg = 'Full name, email and phone are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_msg = 'Please provide a valid email address.';
    } elseif ($conn) {
        $sql = "UPDATE drivers SET
            full_name='" . mysqli_real_escape_string($conn, $full_name) . "',
            email='" . mysqli_real_escape_string($conn, $email) . "',
            phone='" . mysqli_real_escape_string($conn, $phone) . "',
            whatsapp='" . mysqli_real_escape_string($conn, $whatsapp) . "',
            gender='" . mysqli_real_escape_string($conn, $gender) . "',
            driver_type='" . mysqli_real_escape_string($conn, $driver_type) . "',
            years_experience=" . (int)$years_experience . ",
            salary_expectation=" . (float)$salary_expectation . ",
            employment_preference='" . mysqli_real_escape_string($conn, $employment_preference) . "',
            available_immediately=" . (int)$available_immediately . ",
            willing_to_relocate=" . (int)$willing_to_relocate . ",
            can_ride_manual=" . (int)$can_ride_manual . ",
            can_ride_automatic=" . (int)$can_ride_automatic . ",
            license_class='" . mysqli_real_escape_string($conn, $license_class) . "',
            address='" . mysqli_real_escape_string($conn, $address) . "',
            state='" . mysqli_real_escape_string($conn, $state) . "',
            lga='" . mysqli_real_escape_string($conn, $lga) . "',
            emergency_contact='" . mysqli_real_escape_string($conn, $emergency_contact) . "'
            WHERE id=" . (int)$did;
        if (@mysqli_query($conn, $sql)) {
            $success = true;
            $res = @mysqli_query($conn, "SELECT * FROM drivers WHERE id=$did LIMIT 1");
            if ($res) $driver = mysqli_fetch_assoc($res);
            $_SESSION['driver_name'] = $full_name;
            $_SESSION['driver_email'] = $email;
            $_SESSION['driver_phone'] = $phone;
            audit_log($conn, 'profile_update', 'Personal info updated');
        } else {
            $error_msg = 'Could not save: ' . mysqli_error($conn);
        }
    } else {
        $error_msg = 'Service temporarily unavailable. Please try again later.';
    }
    if ($conn) update_profile_completion($conn, $did);
}

// Photo upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_photo'])) {
    $active_tab = 'photo';
    $photo = handle_upload('passport_photo', 'passport');
    if ($photo && $conn) {
        @mysqli_query($conn, "UPDATE drivers SET passport_photo='" . mysqli_real_escape_string($conn, $photo) . "' WHERE id=$did");
        $success = true;
        $driver = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM drivers WHERE id=$did LIMIT 1"));
        audit_log($conn, 'profile_update', 'Photo updated');
    } elseif (!$photo) {
        $error_msg = 'Please select a valid image (JPG, PNG, WEBP) under 5MB.';
    }
    update_profile_completion($conn, $did);
}

// Change password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_password'])) {
    $active_tab = 'security';
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if (empty($new) || strlen($new) < 6) {
        $error_msg = 'New password must be at least 6 characters.';
    } elseif ($new !== $confirm) {
        $error_msg = 'New password and confirmation do not match.';
    } elseif ($conn) {
        $row = @mysqli_fetch_assoc(mysqli_query($conn, "SELECT password FROM drivers WHERE id=$did LIMIT 1"));
        if (!$row || !password_verify($current, $row['password'])) {
            $error_msg = 'Current password is incorrect.';
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            @mysqli_query($conn, "UPDATE drivers SET password='" . mysqli_real_escape_string($conn, $hash) . "' WHERE id=$did");
            $success = true;
        }
    }
}
?>
<section class="section" style="padding-top:32px">
  <div class="container">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px">
      <div>
        <h1 style="font-size:26px;margin:0">Edit Profile</h1>
        <p style="color:var(--gray-500);font-size:13px;margin:4px 0 0">Update your personal details, photo and security.</p>
      </div>
      <a href="driver-dashboard.php" class="btn btn-white btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
    </div>

    <?php if ($success): ?>
      <div class="alert alert-success" style="margin-bottom:16px"><i class="fa-solid fa-check"></i> Your changes have been saved.</div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
      <div class="alert alert-danger" style="margin-bottom:16px"><?php echo sanitize($error_msg); ?></div>
    <?php endif; ?>

    <div style="display:grid;grid-template-columns:200px 1fr;gap:20px" class="edit-grid">
      <!-- Tabs -->
      <aside>
        <div class="form-card" style="padding:12px">
          <a href="?tab=personal" class="edit-tab <?php echo $active_tab==='personal'?'active':''; ?>"><i class="fa-solid fa-user"></i> Personal & Job</a>
          <a href="?tab=address" class="edit-tab <?php echo $active_tab==='address'?'active':''; ?>"><i class="fa-solid fa-location-dot"></i> Address</a>
          <a href="?tab=vehicle" class="edit-tab <?php echo $active_tab==='vehicle'?'active':''; ?>"><i class="fa-solid fa-motorcycle"></i> Vehicle Experience</a>
          <a href="?tab=emergency" class="edit-tab <?php echo $active_tab==='emergency'?'active':''; ?>"><i class="fa-solid fa-phone-volume"></i> Emergency Contact</a>
          <a href="?tab=photo" class="edit-tab <?php echo $active_tab==='photo'?'active':''; ?>"><i class="fa-solid fa-image"></i> Profile Photo</a>
          <a href="?tab=security" class="edit-tab <?php echo $active_tab==='security'?'active':''; ?>"><i class="fa-solid fa-lock"></i> Password</a>
        </div>
      </aside>

      <main>
        <?php if ($active_tab === 'personal'): ?>
        <form method="POST" class="form-card" style="padding:24px">
          <h3 style="margin:0 0 14px">Personal & Job</h3>
          <div class="form-grid">
            <div class="form-group full">
              <label>Full Name *</label>
              <input type="text" name="full_name" class="input" required value="<?php echo sanitize($driver['full_name']); ?>">
            </div>
            <div class="form-group">
              <label>Email *</label>
              <input type="email" name="email" class="input" required value="<?php echo sanitize($driver['email']); ?>">
            </div>
            <div class="form-group">
              <label>Phone *</label>
              <input type="tel" name="phone" class="input" required value="<?php echo sanitize($driver['phone']); ?>">
            </div>
            <div class="form-group">
              <label>WhatsApp</label>
              <input type="tel" name="whatsapp" class="input" value="<?php echo sanitize($driver['whatsapp'] ?? $driver['phone']); ?>">
            </div>
            <div class="form-group">
              <label>Gender</label>
              <select name="gender" class="input">
                <?php foreach (['Male','Female','Other'] as $g): ?>
                  <option value="<?php echo $g; ?>" <?php echo ($driver['gender'] ?? '')===$g?'selected':''; ?>><?php echo $g; ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group full">
              <label>Driver Type</label>
              <select name="driver_type" class="input">
                <?php foreach (DRIVER_TYPES as $t): ?>
                  <option value="<?php echo sanitize($t); ?>" <?php echo ($driver['driver_type'] ?? '')===$t?'selected':''; ?>><?php echo sanitize($t); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label>Years of Experience *</label>
              <input type="number" name="years_experience" class="input" min="0" max="50" value="<?php echo (int)$driver['years_experience']; ?>">
            </div>
            <div class="form-group">
              <label>Expected Salary (₦/month)</label>
              <input type="number" name="salary_expectation" class="input" min="0" step="500" value="<?php echo (float)$driver['salary_expectation']; ?>">
            </div>
            <div class="form-group">
              <label>Employment Preference</label>
              <select name="employment_preference" class="input">
                <?php foreach (['Salary','Remittance','Either'] as $opt): ?>
                  <option value="<?php echo $opt; ?>" <?php echo ($driver['employment_preference'] ?? '')===$opt?'selected':''; ?>><?php echo $opt; ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label>Availability</label>
              <select name="available_immediately" class="input">
                <option value="1" <?php echo !empty($driver['available_immediately'])?'selected':''; ?>>Available Immediately</option>
                <option value="0" <?php echo empty($driver['available_immediately'])?'selected':''; ?>>Notice Required</option>
              </select>
            </div>
            <div class="form-group full" style="display:flex;gap:18px;align-items:center;flex-wrap:wrap">
              <label style="display:flex;gap:8px;align-items:center;font-weight:500;margin:0">
                <input type="checkbox" name="willing_to_relocate" value="1" <?php echo !empty($driver['willing_to_relocate'])?'checked':''; ?>>
                Willing to relocate
              </label>
            </div>
          </div>
          <div style="margin-top:18px;display:flex;justify-content:flex-end">
            <button type="submit" name="save_personal" class="btn btn-primary"><i class="fa-solid fa-check"></i> Save Changes</button>
          </div>
        </form>
        <?php elseif ($active_tab === 'address'): ?>
        <form method="POST" class="form-card" style="padding:24px">
          <h3 style="margin:0 0 14px">Address</h3>
          <div class="form-grid">
            <div class="form-group full">
              <label>Street Address</label>
              <input type="text" name="address" class="input" value="<?php echo sanitize($driver['address'] ?? ''); ?>" placeholder="e.g. 24 Allen Avenue">
            </div>
            <div class="form-group">
              <label>State</label>
              <select name="state" class="input">
                <?php foreach (NIGERIA_STATES as $st): ?>
                  <option value="<?php echo $st; ?>" <?php echo ($driver['state'] ?? '')===$st?'selected':''; ?>><?php echo $st; ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label>LGA</label>
              <input type="text" name="lga" class="input" value="<?php echo sanitize($driver['lga']); ?>" placeholder="e.g. Ikeja">
            </div>
          </div>
          <div style="margin-top:18px;display:flex;justify-content:flex-end">
            <button type="submit" name="save_personal" class="btn btn-primary"><i class="fa-solid fa-check"></i> Save Address</button>
          </div>
        </form>
        <?php elseif ($active_tab === 'vehicle'): ?>
        <form method="POST" class="form-card" style="padding:24px">
          <h3 style="margin:0 0 14px">Vehicle Experience</h3>
          <div class="form-grid">
            <div class="form-group">
              <label>License Class</label>
              <input type="text" name="license_class" class="input" value="<?php echo sanitize($driver['license_class']); ?>" placeholder="A, B, C, D, E">
            </div>
            <div class="form-group full" style="display:flex;gap:18px;align-items:center;flex-wrap:wrap">
              <label style="display:flex;gap:8px;align-items:center;font-weight:500;margin:0">
                <input type="checkbox" name="can_ride_manual" value="1" <?php echo !empty($driver['can_ride_manual'])?'checked':''; ?>>
                Can ride Manual
              </label>
              <label style="display:flex;gap:8px;align-items:center;font-weight:500;margin:0">
                <input type="checkbox" name="can_ride_automatic" value="1" <?php echo !empty($driver['can_ride_automatic'])?'checked':''; ?>>
                Can ride Automatic
              </label>
            </div>
          </div>
          <p style="font-size:12px;color:var(--gray-500);margin-top:10px">Upload license and other documents on the <a href="driver-verification.php">Verification</a> page.</p>
          <div style="margin-top:14px;display:flex;justify-content:flex-end">
            <button type="submit" name="save_personal" class="btn btn-primary"><i class="fa-solid fa-check"></i> Save Vehicle Info</button>
          </div>
        </form>
        <?php elseif ($active_tab === 'emergency'): ?>
        <form method="POST" class="form-card" style="padding:24px">
          <h3 style="margin:0 0 14px">Emergency Contact</h3>
          <div class="form-grid">
            <div class="form-group full">
              <label>Emergency Contact (Name & Phone) *</label>
              <input type="text" name="emergency_contact" class="input" required value="<?php echo sanitize($driver['emergency_contact']); ?>" placeholder="e.g. Brother - 08012345678">
              <span class="help-text">Hidden from public profile. Only used by SpringHire admin in emergencies.</span>
            </div>
          </div>
          <div style="margin-top:18px;display:flex;justify-content:flex-end">
            <button type="submit" name="save_personal" class="btn btn-primary"><i class="fa-solid fa-check"></i> Save</button>
          </div>
        </form>
        <?php elseif ($active_tab === 'photo'): ?>
        <form method="POST" enctype="multipart/form-data" class="form-card" style="padding:24px">
          <h3 style="margin:0 0 14px">Profile Photo</h3>
          <div style="display:flex;gap:20px;align-items:center;flex-wrap:wrap;margin-bottom:14px">
            <div class="driver-avatar driver-avatar-lg">
              <?php if (!empty($driver['passport_photo']) && file_exists(__DIR__.'/uploads/'.$driver['passport_photo'])): ?>
                <img src="uploads/<?php echo sanitize($driver['passport_photo']); ?>" alt="">
              <?php else: ?>
                <span><?php echo strtoupper(substr(get_first_name($driver['full_name']),0,1)); ?></span>
              <?php endif; ?>
            </div>
            <div>
              <div style="font-size:13px;color:var(--gray-600);margin-bottom:8px">JPG, PNG or WEBP. Max 5MB.</div>
              <input type="file" name="passport_photo" accept="image/*" required>
            </div>
          </div>
          <div style="display:flex;justify-content:flex-end">
            <button type="submit" name="save_photo" class="btn btn-primary"><i class="fa-solid fa-upload"></i> Upload Photo</button>
          </div>
        </form>
        <?php elseif ($active_tab === 'security'): ?>
        <form method="POST" class="form-card" style="padding:24px">
          <h3 style="margin:0 0 14px">Change Password</h3>
          <div class="form-grid">
            <div class="form-group full">
              <label>Current Password *</label>
              <input type="password" name="current_password" class="input" required>
            </div>
            <div class="form-group">
              <label>New Password *</label>
              <input type="password" name="new_password" class="input" required minlength="6">
            </div>
            <div class="form-group">
              <label>Confirm New Password *</label>
              <input type="password" name="confirm_password" class="input" required minlength="6">
            </div>
          </div>
          <div style="margin-top:18px;display:flex;justify-content:flex-end">
            <button type="submit" name="save_password" class="btn btn-primary"><i class="fa-solid fa-key"></i> Update Password</button>
          </div>
        </form>
        <?php endif; ?>
      </main>
    </div>
  </div>
</section>

<style>
.edit-grid { display:grid; grid-template-columns: 220px 1fr; gap:20px; }
@media (max-width: 768px) { .edit-grid { grid-template-columns: 1fr !important; } }
.edit-tab { display:flex; gap:10px; align-items:center; padding:10px 12px; border-radius:10px; font-size:13px; font-weight:500; color:var(--gray-700); text-decoration:none; margin-bottom:4px; }
.edit-tab:hover { background:var(--gray-50); color:var(--dark); }
.edit-tab.active { background:var(--primary-soft); color:var(--primary); font-weight:700; }
.edit-tab i { width:18px; }
</style>

<?php require_once 'includes/footer.php'; ?>
