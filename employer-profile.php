<?php
$page_title = 'Company Profile';
require_once 'includes/header.php';

if (!employer_logged_in()) {
    header('Location: login.php');
    exit;
}

$eid = (int)$_SESSION['employer_id'];
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn) {
    $company_name = trim($_POST['company_name'] ?? '');
    $contact_person = trim($_POST['contact_person'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $state = $_POST['state'] ?? '';
    $lga = trim($_POST['lga'] ?? '');
    $country_id = (int)($_POST['country_id'] ?? 0);
    $state_id = (int)($_POST['state_id'] ?? 0);
    $lga_id = (int)($_POST['lga_id'] ?? 0);
    $company_type = $_POST['company_type'] ?? '';
    $cac = trim($_POST['cac_number'] ?? '');
    $website = trim($_POST['company_website'] ?? '');
    $desc = trim($_POST['company_description'] ?? '');
    
    $logo = null;
    if (!empty($_FILES['company_logo']['name'])) {
        $logo = handle_upload('company_logo', 'company_logo');
    }
    
    $company_address = trim($_POST['company_address'] ?? '');
    $sql = "UPDATE employers SET company_name=?, contact_person=?, phone=?, state=?, lga=?, country_id=?, state_id=?, lga_id=?, company_type=?, cac_number=?, company_website=?, company_address=?, company_description=?";
    $params = [$company_name, $contact_person, $phone, $state, $lga, $country_id, $state_id, $lga_id, $company_type, $cac, $website, $company_address, $desc];
    $types = 'ssssssiiisssss';
    
    if ($logo) {
        $sql .= ", company_logo=?";
        $params[] = $logo;
        $types .= 's';
    }
    $sql .= " WHERE id=?";
    $params[] = $eid;
    $types .= 'i';
    
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        if (mysqli_stmt_execute($stmt)) {
            $success = 'Profile updated successfully.';
            $_SESSION['employer_company'] = $company_name;
            $_SESSION['employer_name'] = $contact_person;
            audit_log($conn, 'profile_update', 'Company profile updated');
        } else {
            $error = 'Failed to update profile.';
        }
        mysqli_stmt_close($stmt);
    }
}

$employer = null;
if ($conn) {
    $res = @mysqli_query($conn, "SELECT * FROM employers WHERE id=$eid LIMIT 1");
    if ($res) $employer = mysqli_fetch_assoc($res);
}

$completion = employer_profile_completion($employer ?? []);
?>

<section class="section" style="padding-top:32px">
  <div class="container">
    <div style="max-width:640px;margin:0 auto">
      <a href="employer-dashboard.php" style="font-size:13px;color:var(--gray-500);display:inline-flex;align-items:center;gap:6px;margin-bottom:16px"><i class="fa-solid fa-arrow-left"></i> Back to dashboard</a>
      
      <div class="form-card" style="padding:28px">
        <h2>Company Profile</h2>
        <p style="font-size:13px;color:var(--gray-600);margin-bottom:20px">Profile completion: <?php echo $completion; ?>% <?php if (!empty($employer['verified_employer'])): ?><span class="badge badge-low"><i class="fa-solid fa-badge-check"></i> Verified Employer</span><?php endif; ?></p>
        
        <?php if ($error): ?><div class="alert alert-error"><?php echo sanitize($error); ?></div><?php endif; ?>
        <?php if ($success): ?><div class="alert alert-success"><?php echo sanitize($success); ?></div><?php endif; ?>
        
        <form method="POST" enctype="multipart/form-data">
          <div class="form-group">
            <label>Company Logo</label>
            <?php if (!empty($employer['company_logo']) && file_exists(__DIR__.'/uploads/'.$employer['company_logo'])): ?>
              <div style="margin-bottom:10px"><img src="uploads/<?php echo sanitize($employer['company_logo']); ?>" style="width:80px;height:80px;object-fit:cover;border-radius:12px;border:1px solid var(--gray-100)"></div>
            <?php endif; ?>
            <input type="file" name="company_logo" class="input" accept="image/*">
          </div>
          <div class="form-group">
            <label>Company Name *</label>
            <input type="text" name="company_name" class="input" required value="<?php echo sanitize($employer['company_name'] ?? ''); ?>">
          </div>
          <div class="form-group">
            <label>Contact Person *</label>
            <input type="text" name="contact_person" class="input" required value="<?php echo sanitize($employer['contact_person'] ?? ''); ?>">
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
            <div class="form-group">
              <label>Phone *</label>
              <input type="tel" name="phone" class="input" required value="<?php echo sanitize($employer['phone'] ?? ''); ?>">
            </div>
            <div class="form-group">
              <label>Company Type</label>
              <select name="company_type" class="input">
                <option value="">Select</option>
                <?php foreach (COMPANY_TYPES as $ct): ?>
                <option value="<?php echo sanitize($ct); ?>" <?php echo ($employer['company_type'] ?? '')===$ct?'selected':''; ?>><?php echo sanitize($ct); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div data-location-group="employer">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
              <div class="form-group">
                <label>Country</label>
                <select name="country_id" data-location="country" class="input">
                  <option value="Nigeria" selected>Nigeria</option>
                </select>
                <input type="hidden" name="state" data-location-text="state" value="<?php echo sanitize($employer['state'] ?? ''); ?>">
                <input type="hidden" name="lga" data-location-text="lga" value="<?php echo sanitize($employer['lga'] ?? ''); ?>">
              </div>
              <div class="form-group">
                <label>State</label>
                <select name="state_id" data-location="state" data-placeholder="State" data-selected="<?php echo (int)($employer['state_id'] ?? 0); ?>" class="input">
                  <option value="">Select State</option>
                </select>
              </div>
              <div class="form-group">
                <label>LGA</label>
                <select name="lga_id" data-location="lga" data-placeholder="LGA" data-selected="<?php echo (int)($employer['lga_id'] ?? 0); ?>" class="input">
                  <option value="">Select LGA</option>
                </select>
              </div>
            </div>
          </div>
          <div class="form-group">
            <label>CAC Number</label>
            <input type="text" name="cac_number" class="input" value="<?php echo sanitize($employer['cac_number'] ?? ''); ?>" placeholder="RC-1234567">
          </div>
          <div class="form-group">
            <label>Company Website</label>
            <input type="url" name="company_website" class="input" value="<?php echo sanitize($employer['company_website'] ?? ''); ?>" placeholder="https://">
          </div>
          <div class="form-group">
            <label>Company Address</label>
            <input type="text" name="company_address" class="input" value="<?php echo sanitize($employer['company_address'] ?? ''); ?>" placeholder="Full address">
          </div>
          <div class="form-group">
            <label>Company Description</label>
            <textarea name="company_description" class="input" rows="4" placeholder="Tell drivers about your company..."><?php echo sanitize($employer['company_description'] ?? ''); ?></textarea>
          </div>
          <button type="submit" class="btn btn-primary btn-block btn-lg">Save Profile</button>
        </form>
      </div>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
