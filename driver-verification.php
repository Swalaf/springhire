<?php
$page_title = 'Driver Verification';
require_once 'includes/header.php';

if (!driver_logged_in()) {
    header('Location: driver-login.php');
    exit;
}

$did = (int)$_SESSION['driver_id'];
$driver = null;
$success = false;
$error_msg = '';
$doc_updated = '';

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

$doc_fields = [
    'passport_photo' => ['label' => 'Driver License / Passport Photo', 'folder' => 'passport', 'accept' => 'image/*'],
    'drivers_licence' => ['label' => 'Driver License', 'folder' => 'licence', 'accept' => 'image/*,application/pdf'],
    'passport' => ['label' => 'Passport / ID Card', 'folder' => 'passport', 'accept' => 'image/*,application/pdf'],
    'utility_bill' => ['label' => 'Utility Bill', 'folder' => 'utility', 'accept' => 'image/*,application/pdf'],
    'selfie' => ['label' => 'Selfie Holding License', 'folder' => 'selfie', 'accept' => 'image/*'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // NIN text update
    if (isset($_POST['save_nin'])) {
        $nin = trim($_POST['nin'] ?? '');
        if ($conn) {
            @mysqli_query($conn, "UPDATE drivers SET nin='" . mysqli_real_escape_string($conn, $nin) . "' WHERE id=$did");
            $driver['nin'] = $nin;
            $success = true;
            $doc_updated = 'NIN';
        }
    }
    // Document uploads
    if (isset($_POST['upload_doc'])) {
        $field = $_POST['doc_field'] ?? '';
        if (isset($doc_fields[$field])) {
            $info = $doc_fields[$field];
            $file = handle_upload($field . '_file', $info['folder']);
            if ($file && $conn) {
                $col = $field === 'passport' ? 'passport_photo' : $field;
                // We map "passport" uploads to passport_photo column; license has its own column
                $col_to_set = ($field === 'passport') ? 'passport_photo' : $field;
                $safe = mysqli_real_escape_string($conn, $file);
                @mysqli_query($conn, "UPDATE drivers SET $col_to_set='$safe' WHERE id=$did");
                $driver[$col_to_set] = $file;
                $success = true;
                $doc_updated = $info['label'];
            } else {
                $error_msg = 'Please upload a valid ' . $info['label'] . ' (JPG, PNG, WEBP, PDF) under 5MB.';
            }
        } else {
            $error_msg = 'Unknown document field.';
        }
    }
    update_profile_completion($conn, $did);
}
?>
<section class="section" style="padding-top:32px">
  <div class="container">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px">
      <div>
        <h1 style="font-size:26px;margin:0">Driver Verification</h1>
        <p style="color:var(--gray-500);font-size:13px;margin:4px 0 0">Upload your identity and address documents to appear in employer search.</p>
      </div>
      <a href="driver-dashboard.php" class="btn btn-white btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
    </div>

    <?php if ($success): ?>
      <div class="alert alert-success" style="margin-bottom:16px"><i class="fa-solid fa-check"></i> <?php echo sanitize($doc_updated); ?> updated successfully.</div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
      <div class="alert alert-danger" style="margin-bottom:16px"><?php echo sanitize($error_msg); ?></div>
    <?php endif; ?>

    <div class="form-card" style="padding:24px;margin-bottom:18px">
      <h3 style="margin:0 0 14px"><i class="fa-solid fa-id-card"></i> Documents</h3>
      <p style="font-size:13px;color:var(--gray-500);margin:0 0 16px">Upload clear, original photos. JPG, PNG, WEBP or PDF. Max 5MB each. You can replace any document at any time.</p>

      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px">
        <?php foreach ($doc_fields as $field => $info):
            $col = ($field === 'passport') ? 'passport_photo' : $field;
            $val = $driver[$col] ?? '';
            $has = !empty($val);
        ?>
        <div style="border:1px solid var(--gray-100);border-radius:14px;padding:16px;background:var(--gray-50)">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
            <div style="font-weight:700;font-size:14px"><?php echo sanitize($info['label']); ?></div>
            <span class="badge <?php echo $has?'badge-low':'badge-medium'; ?>" style="font-size:10px"><?php echo $has?'Uploaded':'Pending'; ?></span>
          </div>
          <?php if ($has): ?>
            <div style="font-size:12px;color:var(--gray-500);margin-bottom:10px;word-break:break-all">Current: <?php echo sanitize($val); ?></div>
            <?php if (preg_match('/\.(jpg|jpeg|png|webp)$/i', $val)): ?>
              <img src="uploads/<?php echo sanitize($val); ?>" alt="" style="width:100%;max-height:160px;object-fit:cover;border-radius:8px;margin-bottom:10px;border:1px solid var(--gray-100)">
            <?php endif; ?>
          <?php else: ?>
            <div style="font-size:12px;color:var(--gray-500);margin-bottom:10px">No file uploaded yet.</div>
          <?php endif; ?>
          <form method="POST" enctype="multipart/form-data" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
            <input type="hidden" name="doc_field" value="<?php echo sanitize($field); ?>">
            <input type="file" name="<?php echo sanitize($field); ?>_file" accept="<?php echo sanitize($info['accept']); ?>" required style="font-size:12px;flex:1;min-width:140px">
            <button type="submit" name="upload_doc" class="btn btn-dark btn-sm"><i class="fa-solid fa-upload"></i> <?php echo $has?'Replace':'Upload'; ?></button>
          </form>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="form-card" style="padding:24px">
      <h3 style="margin:0 0 14px"><i class="fa-solid fa-id-badge"></i> National Identification Number (NIN)</h3>
      <p style="font-size:13px;color:var(--gray-500);margin:0 0 14px">Your NIN is hidden from public profiles and employers — only SpringHire admin can view it for verification.</p>
      <form method="POST" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
        <div class="form-group" style="flex:1;min-width:240px;margin:0">
          <label>NIN (11 digits)</label>
          <input type="text" name="nin" class="input" pattern="[0-9]{11,15}" value="<?php echo sanitize($driver['nin'] ?? ''); ?>" placeholder="e.g. 12345678901">
        </div>
        <button type="submit" name="save_nin" class="btn btn-primary"><i class="fa-solid fa-save"></i> Save NIN</button>
      </form>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
