<?php
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';

$message = '';
if ($conn) {
    if (isset($_GET['approve'])) {
        $id = (int)$_GET['approve'];
        mysqli_query($conn, "UPDATE reviews SET status='approved' WHERE id=$id");
        // Recalc driver avg rating
        $r = mysqli_fetch_assoc(mysqli_query($conn, "SELECT driver_id, employer_name FROM reviews WHERE id=$id"));
        if ($r) {
            $did = (int)$r['driver_id'];
            $avg = mysqli_fetch_assoc(mysqli_query($conn, "SELECT AVG((professionalism+communication+attendance+vehicle_care+reliability)/5) as a, COUNT(*) as c FROM reviews WHERE driver_id=$did AND status='approved'"));
            if ($avg) {
                $a = round($avg['a'], 2);
                $c = (int)$avg['c'];
                mysqli_query($conn, "UPDATE drivers SET avg_rating=$a, review_count=$c WHERE id=$did");
            }
            // Notify driver
            $d_res = mysqli_query($conn, "SELECT email, full_name FROM drivers WHERE id=$did LIMIT 1");
            if ($d_res && $d = mysqli_fetch_assoc($d_res) && !empty($d['email'])) {
                $rating = round($avg['a'], 1);
                send_driver_review_notification($d['email'], $d['full_name'] ?? 'Driver', $r['employer_name'] ?? 'Employer', 'Employer', $rating);
            }
        }
        $message = "Review approved.";
    }
    if (isset($_GET['reject'])) {
        $id = (int)$_GET['reject'];
        mysqli_query($conn, "UPDATE reviews SET status='rejected' WHERE id=$id");
        $message = "Review rejected.";
    }
    if (isset($_GET['delete'])) {
        $id = (int)$_GET['delete'];
        mysqli_query($conn, "DELETE FROM reviews WHERE id=$id");
        $message = "Review deleted.";
    }
}

$reviews = [];
if ($conn) {
    $res = @mysqli_query($conn, "SELECT r.*, d.full_name FROM reviews r LEFT JOIN drivers d ON d.id=r.driver_id ORDER BY r.created_at DESC LIMIT 100");
    if ($res) while ($r = mysqli_fetch_assoc($res)) $reviews[] = $r;
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reviews - SpringHire Admin</title>
<link rel="icon" type="image/svg+xml" href="/images/favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="/images/favicon-32.png">
<link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
<meta name="theme-color" content="#0F3BFF">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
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
      <a href="drivers.php"><i class="fa-solid fa-id-card"></i> Drivers</a>
      <a href="employers.php"><i class="fa-solid fa-building"></i> Employers</a>
      <a href="revenue.php"><i class="fa-solid fa-chart-line"></i> Revenue</a>
      <a href="incidents.php"><i class="fa-solid fa-triangle-exclamation"></i> Incidents</a>
      <a href="reviews.php" class="active"><i class="fa-solid fa-star"></i> Reviews</a>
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
    <div class="admin-top">
      <div><h2 style="font-size:22px;font-weight:800">Employer Reviews</h2><p style="font-size:12px;color:var(--gray-500)">Approve reviews to update driver ratings</p></div>
    </div>
    <?php if ($message): ?><div class="alert alert-success"><?php echo sanitize($message); ?></div><?php endif; ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Driver</th><th>Employer</th><th>Scores</th><th>Comment</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
          <?php if (!$conn): ?><tr><td colspan="6" style="padding:20px;text-align:center;color:var(--gray-500)">DB not connected</td></tr>
          <?php elseif (empty($reviews)): ?><tr><td colspan="6" style="padding:20px;text-align:center;color:var(--gray-500)">No reviews yet</td></tr>
          <?php else: foreach ($reviews as $r): ?>
          <tr>
            <td style="font-weight:600;font-size:13px"><?php echo sanitize($r['full_name'] ?? '—'); ?></td>
            <td style="font-size:12px"><?php echo sanitize($r['employer_name']); ?></td>
            <td style="font-size:11px">P<?php echo $r['professionalism']; ?> C<?php echo $r['communication']; ?> A<?php echo $r['attendance']; ?> V<?php echo $r['vehicle_care']; ?> R<?php echo $r['reliability']; ?><?php if($r['would_hire_again']): ?> ✓<?php endif; ?></td>
            <td style="font-size:12px;max-width:200px"><?php echo sanitize(mb_substr($r['comment'] ?? '', 0, 80)); ?></td>
            <td><span class="badge <?php echo $r['status']=='approved'?'badge-low':($r['status']=='pending'?'badge-medium':'badge-high'); ?>" style="text-transform:uppercase;font-size:10px"><?php echo $r['status']; ?></span></td>
            <td>
              <?php if ($r['status']!=='approved'): ?><a href="reviews.php?approve=<?php echo $r['id']; ?>" class="btn btn-dark btn-sm" style="padding:5px 8px;font-size:11px">Approve</a><?php endif; ?>
              <?php if ($r['status']!=='rejected'): ?><a href="reviews.php?reject=<?php echo $r['id']; ?>" class="btn btn-white btn-sm" style="padding:5px 8px;font-size:11px">Reject</a><?php endif; ?>
              <a href="reviews.php?delete=<?php echo $r['id']; ?>" onclick="return confirm('Delete?')" class="btn btn-sm" style="padding:5px 8px;font-size:11px;background:#FEE2E2;color:#991B1B;border:1px solid #FECACA"><i class="fa-solid fa-trash"></i></a>
            </td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body>
</html>
