<?php
$page_title = 'Compare Drivers';
require_once 'includes/header.php';

if (!employer_logged_in()) {
    echo '<section class="section"><div class="container" style="max-width:560px"><div class="form-card text-center" style="padding:40px 28px"><h2>Login required</h2><p style="color:var(--gray-600);margin:12px 0 20px">Please login as employer to compare saved drivers.</p><a href="login.php" class="btn btn-primary">Employer Login</a></div></div></section>';
    require_once 'includes/footer.php';
    exit;
}

$eid = (int)$_SESSION['employer_id'];
$drivers = [];

if ($conn) {
    $stmt = mysqli_prepare($conn, "SELECT d.* FROM saved_drivers sd JOIN drivers d ON d.id=sd.driver_id WHERE sd.employer_id=? ORDER BY sd.created_at DESC LIMIT 10");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $eid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $drivers[] = $r;
        mysqli_stmt_close($stmt);
    }
}

// No database connection — keep marketplace empty (production requires DB)

if (isset($_GET['remove'])) {
    $rid = (int)$_GET['remove'];
    if ($conn) @mysqli_query($conn, "DELETE FROM saved_drivers WHERE employer_id=$eid AND driver_id=$rid");
    header('Location: compare.php');
    exit;
}
?>

<section class="section" style="padding-top:32px">
  <div class="container">
    <a href="find-drivers.php" class="small" style="color:var(--gray-500)"><i class="fa-solid fa-arrow-left"></i> Back to search</a>
    <div class="section-head" style="margin:18px 0 24px">
      <h2>Compare Saved Drivers</h2>
      <p>Trust score, experience, salary, rating, availability side-by-side. Remove saved drivers from here.</p>
    </div>

    <?php if (empty($drivers)): ?>
      <div class="form-card text-center" style="padding:40px">
        <h3>No saved drivers</h3>
        <p style="color:var(--gray-500);font-size:14px;margin:10px 0 18px">Save drivers from marketplace to compare them here.</p>
        <a href="find-drivers.php" class="btn btn-dark">Browse Drivers</a>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Field</th>
              <?php foreach ($drivers as $d): ?>
              <th>
                <div style="font-weight:700"><?php echo sanitize(get_first_name($d['full_name'])); ?></div>
                <div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($d['driver_type']); ?></div>
              </th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <tr><td><span class="label-sm">Trust Score</span></td><?php foreach ($drivers as $d): ?><td><span style="font-weight:800;color:<?php echo get_score_color($d['overall_score']); ?>"><?php echo (int)$d['overall_score']; ?></span></td><?php endforeach; ?></tr>
            <tr><td><span class="label-sm">Experience</span></td><?php foreach ($drivers as $d): ?><td><?php echo (int)$d['years_experience']; ?> yrs</td><?php endforeach; ?></tr>
            <tr><td><span class="label-sm">State</span></td><?php foreach ($drivers as $d): ?><td><?php echo sanitize($d['state']); ?></td><?php endforeach; ?></tr>
            <tr><td><span class="label-sm">LGA</span></td><?php foreach ($drivers as $d): ?><td><?php echo sanitize($d['lga']); ?></td><?php endforeach; ?></tr>
            <tr><td><span class="label-sm">Employment</span></td><?php foreach ($drivers as $d): ?><td><?php echo sanitize($d['employment_preference']); ?></td><?php endforeach; ?></tr>
            <tr><td><span class="label-sm">Salary</span></td><?php foreach ($drivers as $d): ?><td><?php echo format_naira($d['salary_expectation']); ?></td><?php endforeach; ?></tr>
            <tr><td><span class="label-sm">Rating</span></td><?php foreach ($drivers as $d): ?><td><?php echo star_rating($d['avg_rating'] ?? 0); ?> (<?php echo (int)($d['review_count'] ?? 0); ?>)</td><?php endforeach; ?></tr>
            <tr><td><span class="label-sm">Availability</span></td><?php foreach ($drivers as $d): ?><td><?php echo !empty($d['available_immediately']) ? '<span class="badge badge-low">Available</span>' : '<span class="badge badge-medium">Notice</span>'; ?></td><?php endforeach; ?></tr>
            <tr><td><span class="label-sm">Actions</span></td>
              <?php foreach ($drivers as $d): ?>
              <td>
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                  <a href="driver-profile.php?id=<?php echo (int)$d['id']; ?>" class="btn btn-white btn-sm" style="padding:5px 8px;font-size:11px">View</a>
                  <a href="compare.php?remove=<?php echo (int)$d['id']; ?>" class="btn btn-sm" style="padding:5px 8px;font-size:11px;background:#FEE2E2;color:#991B1B;border:1px solid #FECACA">Remove</a>
                </div>
              </td>
              <?php endforeach; ?>
            </tr>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
