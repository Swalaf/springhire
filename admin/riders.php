<?php
session_start();
if (!isset($_SESSION['admin_logged'])) {
    header('Location: login.php');
    exit;
}
require_once '../includes/config.php';
require_once '../includes/functions.php';

$message = '';

// Actions
if ($conn) {
    if (isset($_GET['approve'])) {
        $id = (int)$_GET['approve'];
        mysqli_query($conn, "UPDATE riders SET status='approved' WHERE id=$id");
        $message = "Rider #$id approved.";
    }
    if (isset($_GET['reject'])) {
        $id = (int)$_GET['reject'];
        mysqli_query($conn, "UPDATE riders SET status='rejected' WHERE id=$id");
        $message = "Rider #$id rejected.";
    }
    if (isset($_GET['delete'])) {
        $id = (int)$_GET['delete'];
        // optionally delete files
        $res = mysqli_query($conn, "SELECT passport_photo, drivers_licence, utility_bill, selfie FROM riders WHERE id=$id");
        if ($res && $row = mysqli_fetch_assoc($res)) {
            foreach($row as $file){
                if($file){
                    $path = __DIR__ . '/../uploads/' . $file;
                    if(file_exists($path)) @unlink($path);
                }
            }
        }
        mysqli_query($conn, "DELETE FROM riders WHERE id=$id");
        $message = "Rider #$id deleted.";
    }
}

// Filters
$filter = $_GET['filter'] ?? 'all';
$search = trim($_GET['search'] ?? '');
$order = $_GET['order'] ?? 'newest';

$where = "1=1";
if ($filter === 'pending') $where .= " AND status='pending'";
if ($filter === 'approved') $where .= " AND status='approved'";
if ($filter === 'rejected') $where .= " AND status='rejected'";
if ($filter === 'low') $where .= " AND risk_level='LOW'";
if ($filter === 'high') $where .= " AND risk_level='HIGH'";

if ($search !== '') {
    $safe = mysqli_real_escape_string($conn, $search);
    $where .= " AND (full_name LIKE '%$safe%' OR phone LIKE '%$safe%' OR email LIKE '%$safe%' OR lga LIKE '%$safe%')";
}

$order_sql = "created_at DESC";
if ($order === 'highest') $order_sql = "overall_score DESC";
if ($order === 'lowest') $order_sql = "overall_score ASC";

$riders = [];
if ($conn) {
    $sql = "SELECT * FROM riders WHERE $where ORDER BY $order_sql LIMIT 100";
    $res = mysqli_query($conn, $sql);
    if ($res) while($r=mysqli_fetch_assoc($res)) $riders[]=$r;
}

// Single view
$view_rider = null;
if (isset($_GET['view']) && $conn) {
    $id = (int)$_GET['view'];
    $res = mysqli_query($conn, "SELECT * FROM riders WHERE id=$id LIMIT 1");
    if ($res) $view_rider = mysqli_fetch_assoc($res);
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Riders - Admin - Spring Dispatch Verify</title>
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
      <div><div style="font-weight:800">Spring Dispatch</div><div style="font-size:11px;letter-spacing:.12em;color:var(--accent);font-weight:800">VERIFY ADMIN</div></div>
    </div>
    <nav class="admin-nav">
      <a href="dashboard.php"><i class="fa-solid fa-gauge"></i> Dashboard</a>
      <a href="riders.php" class="active"><i class="fa-solid fa-motorcycle"></i> Rider Applications</a>
      <a href="requests.php"><i class="fa-solid fa-building"></i> Employer Requests</a>
      <a href="revenue.php"><i class="fa-solid fa-chart-line"></i> Revenue</a>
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

    <?php if($view_rider): // Detailed view ?>
    <div class="admin-top">
      <div>
        <a href="riders.php" style="font-size:12px;color:var(--gray-500)"><i class="fa-solid fa-arrow-left"></i> Back to riders</a>
        <h2 style="font-size:22px;font-weight:800;margin-top:4px"><?php echo sanitize($view_rider['full_name']); ?> — Profile</h2>
        <p style="font-size:12px;color:var(--gray-500)">ID #<?php echo $view_rider['id']; ?> • Applied <?php echo $view_rider['created_at']; ?></p>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a href="riders.php?approve=<?php echo $view_rider['id']; ?>&view=<?php echo $view_rider['id']; ?>" class="btn btn-dark btn-sm"><i class="fa-solid fa-check"></i> Approve</a>
        <a href="riders.php?reject=<?php echo $view_rider['id']; ?>&view=<?php echo $view_rider['id']; ?>" class="btn btn-white btn-sm"><i class="fa-solid fa-xmark"></i> Reject</a>
        <a href="riders.php?delete=<?php echo $view_rider['id']; ?>" onclick="return confirm('Delete this rider?')" class="btn btn-sm" style="background:#FEE2E2;color:#991B1B;border:1px solid #FECACA"><i class="fa-solid fa-trash"></i> Delete</a>
      </div>
    </div>

    <?php if($message): ?><div class="alert alert-success"><?php echo sanitize($message); ?></div><?php endif; ?>

    <div style="display:grid;grid-template-columns:1fr 380px;gap:16px">
      <div>
        <div class="form-card" style="padding:22px;margin-bottom:16px">
          <h3 style="font-size:15px;margin-bottom:12px">Personal & Contact</h3>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;font-size:13px">
            <div><span style="color:var(--gray-500);font-size:11px;text-transform:uppercase;font-weight:700">Full Name</span><div style="font-weight:600"><?php echo sanitize($view_rider['full_name']); ?></div></div>
            <div><span style="color:var(--gray-500);font-size:11px;text-transform:uppercase;font-weight:700">Phone</span><div><?php echo sanitize($view_rider['phone']); ?> | WA: <?php echo sanitize($view_rider['whatsapp']); ?></div></div>
            <div><span style="color:var(--gray-500);font-size:11px;text-transform:uppercase;font-weight:700">Email</span><div><?php echo sanitize($view_rider['email']); ?></div></div>
            <div><span style="color:var(--gray-500);font-size:11px;text-transform:uppercase;font-weight:700">DOB</span><div><?php echo sanitize($view_rider['dob']); ?></div></div>
            <div><span style="color:var(--gray-500);font-size:11px;text-transform:uppercase;font-weight:700">Address</span><div><?php echo sanitize($view_rider['home_address']); ?></div></div>
            <div><span style="color:var(--gray-500);font-size:11px;text-transform:uppercase;font-weight:700">LGA / State</span><div><?php echo sanitize($view_rider['lga']); ?>, <?php echo sanitize($view_rider['state']); ?></div></div>
            <div><span style="color:var(--gray-500);font-size:11px;text-transform:uppercase;font-weight:700">Emergency</span><div><?php echo sanitize($view_rider['emergency_contact']); ?></div></div>
            <div><span style="color:var(--gray-500);font-size:11px;text-transform:uppercase;font-weight:700">Status</span><div><span class="badge <?php echo $view_rider['status']=='approved'?'badge-low':($view_rider['status']=='pending'?'badge-medium':'badge-high'); ?>" style="text-transform:uppercase"><?php echo $view_rider['status']; ?></span></div></div>
          </div>
        </div>

        <div class="form-card" style="padding:22px;margin-bottom:16px">
          <h3 style="font-size:15px;margin-bottom:12px">ID & Experience</h3>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;font-size:13px">
            <div><span style="color:var(--gray-500);font-size:11px;font-weight:700;text-transform:uppercase">NIN</span><div><?php echo sanitize($view_rider['nin']); ?></div></div>
            <div><span style="color:var(--gray-500);font-size:11px;font-weight:700;text-transform:uppercase">Licence No</span><div><?php echo sanitize($view_rider['drivers_licence_number']); ?></div></div>
            <div><span style="color:var(--gray-500);font-size:11px;font-weight:700;text-transform:uppercase">Years Exp / Score</span><div><?php echo (int)$view_rider['years_experience']; ?> yrs — Exp Score <?php echo (int)$view_rider['experience_score']; ?></div></div>
            <div><span style="color:var(--gray-500);font-size:11px;font-weight:700;text-transform:uppercase">Previous Employer</span><div><?php echo sanitize($view_rider['previous_employer_name']); ?> — <?php echo sanitize($view_rider['previous_job_role']); ?></div></div>
            <div><span style="color:var(--gray-500);font-size:11px;font-weight:700;text-transform:uppercase">Expected</span><div>Salary ₦<?php echo number_format($view_rider['expected_salary'] ?? 0); ?> | Remittance ₦<?php echo number_format($view_rider['expected_weekly_remittance'] ?? 0); ?></div></div>
            <div><span style="color:var(--gray-500);font-size:11px;font-weight:700;text-transform:uppercase">Skills</span><div style="font-size:12px">
              <?php echo $view_rider['can_ride_manual'] ? '✅ Manual ' : '❌ Manual '; ?>
              <?php echo $view_rider['can_ride_automatic'] ? '✅ Auto ' : '❌ Auto '; ?>
              <?php echo $view_rider['knows_lagos_routes'] ? '✅ Routes ' : '❌ Routes '; ?>
              <?php echo $view_rider['own_android_phone'] ? '✅ Android' : '❌ Android'; ?>
            </div></div>
            <div><span style="color:var(--gray-500);font-size:11px;font-weight:700;text-transform:uppercase">Available</span><div><?php echo $view_rider['available_immediately'] ? 'Yes, immediately' : 'Notice required'; ?></div></div>
          </div>
        </div>

        <div class="form-card" style="padding:22px">
          <h3 style="font-size:15px;margin-bottom:12px">Uploaded Documents</h3>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
            <?php
            $docs = [
              'passport_photo'=>'Passport Photo',
              'drivers_licence'=>'Driver Licence',
              'utility_bill'=>'Utility Bill',
              'selfie'=>'Selfie with Licence'
            ];
            foreach($docs as $key=>$label):
              $file = $view_rider[$key] ?? '';
              $path = $file ? '../uploads/'.$file : '';
              $exists = $file && file_exists(__DIR__.'/../uploads/'.$file);
            ?>
            <div style="border:1px solid var(--gray-100);border-radius:12px;padding:12px">
              <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-500);margin-bottom:6px"><?php echo $label; ?></div>
              <?php if($exists): 
                $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                if(in_array($ext, ['jpg','jpeg','png','webp'])):
              ?>
                <img src="<?php echo '../uploads/'.sanitize($file); ?>" style="width:100%;height:140px;object-fit:cover;border-radius:8px;border:1px solid var(--gray-100)" />
                <div style="margin-top:8px"><a href="<?php echo '../uploads/'.sanitize($file); ?>" target="_blank" class="btn btn-white btn-sm" style="padding:6px 10px;font-size:11px">View Full</a></div>
              <?php else: ?>
                <div style="font-size:12px;color:var(--gray-600)">PDF uploaded</div>
                <a href="<?php echo '../uploads/'.sanitize($file); ?>" target="_blank" class="btn btn-white btn-sm" style="margin-top:8px;padding:6px 10px;font-size:11px">Open PDF</a>
              <?php endif; else: ?>
                <div style="font-size:12px;color:var(--gray-400);padding:20px;text-align:center">No file</div>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <div>
        <div class="form-card" style="padding:20px">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
            <div><div style="font-size:11px;font-weight:700;letter-spacing:.08em;color:var(--gray-500);text-transform:uppercase">SpringScore™</div><div style="font-size:22px;font-weight:800"><?php echo sanitize($view_rider['full_name']); ?></div></div>
            <div class="score-ring" style="--pct:<?php echo (int)$view_rider['overall_score']; ?>%"><span><?php echo (int)$view_rider['overall_score']; ?></span></div>
          </div>

          <div style="display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap">
            <?php echo get_risk_badge($view_rider['risk_level']); ?>
            <?php echo get_recommendation_badge($view_rider['recommendation']); ?>
          </div>

          <?php
          $traits = [
            'Integrity' => $view_rider['integrity_score'],
            'Reliability' => $view_rider['reliability_score'],
            'Professionalism' => $view_rider['professionalism_score'],
            'Customer Care' => $view_rider['customer_care_score'],
            'Financial Resp.' => $view_rider['financial_score'],
            'Discipline' => $view_rider['discipline_score'],
            'Experience' => $view_rider['experience_score'],
          ];
          foreach($traits as $name=>$score):
            $color = get_score_color($score);
          ?>
          <div style="margin-bottom:10px">
            <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:4px"><span style="font-weight:600"><?php echo $name; ?></span><span style="font-weight:700;color:<?php echo $color; ?>"><?php echo (int)$score; ?>%</span></div>
            <div class="score-mini"><div class="score-mini-fill" style="width:<?php echo (int)$score; ?>%;background:<?php echo $color; ?>"></div></div>
          </div>
          <?php endforeach; ?>

          <div style="margin-top:16px;padding:12px;background:var(--gray-50);border:1px solid var(--gray-100);border-radius:12px">
            <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-500);margin-bottom:6px">Recommendation Logic</div>
            <div style="font-size:12px;color:var(--gray-700);line-height:1.5">
              <?php
              $overall = (int)$view_rider['overall_score'];
              if($overall >=85) echo "Highly Recommended — excellent integrity & financial scores. Safe to hire, low risk.";
              elseif($overall >=65) echo "Recommended — solid scores. Conduct brief interview to confirm routes & availability.";
              elseif($overall >=45) echo "Needs Interview — mixed scores. Verify documents thoroughly and probation recommended.";
              else echo "Not Recommended — low integrity/financial scores. High risk. Require supervisor reference or reject.";
              ?>
            </div>
          </div>

          <div style="margin-top:14px;padding:12px;background:var(--primary-light);border:1px solid #C7D2FE;border-radius:12px">
            <div style="font-size:11px;font-weight:700;color:var(--primary);text-transform:uppercase;margin-bottom:4px">Raw Answers (Hidden from rider)</div>
            <pre style="font-size:11px;white-space:pre-wrap;word-break:break-word;color:var(--gray-700)"><?php echo sanitize($view_rider['assessment_answers'] ?? 'No answers'); ?></pre>
          </div>
        </div>
      </div>
    </div>

    <?php else: // List view ?>
    <div class="admin-top">
      <div>
        <h2 style="font-size:22px;font-weight:800">Rider Applications</h2>
        <p style="font-size:12px;color:var(--gray-500)">Review, approve, reject, delete. SpringScore™ visible only here.</p>
      </div>
    </div>

    <?php if($message): ?><div class="alert alert-success"><?php echo sanitize($message); ?></div><?php endif; ?>

    <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px;background:white;padding:12px;border:1px solid var(--gray-100);border-radius:12px">
      <input type="text" name="search" value="<?php echo sanitize($search); ?>" placeholder="Search name, phone, LGA" class="input" style="max-width:220px;padding:8px 12px">
      <select name="filter" class="input" style="max-width:160px;padding:8px 12px">
        <option value="all" <?php echo $filter=='all'?'selected':''; ?>>All Status</option>
        <option value="pending" <?php echo $filter=='pending'?'selected':''; ?>>Pending</option>
        <option value="approved" <?php echo $filter=='approved'?'selected':''; ?>>Approved</option>
        <option value="rejected" <?php echo $filter=='rejected'?'selected':''; ?>>Rejected</option>
        <option value="low" <?php echo $filter=='low'?'selected':''; ?>>Low Risk Only</option>
        <option value="high" <?php echo $filter=='high'?'selected':''; ?>>High Risk Only</option>
      </select>
      <select name="order" class="input" style="max-width:160px;padding:8px 12px">
        <option value="newest" <?php echo $order=='newest'?'selected':''; ?>>Newest First</option>
        <option value="highest" <?php echo $order=='highest'?'selected':''; ?>>Highest Score</option>
        <option value="lowest" <?php echo $order=='lowest'?'selected':''; ?>>Lowest Score</option>
      </select>
      <button type="submit" class="btn btn-dark btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
      <a href="riders.php" class="btn btn-white btn-sm">Reset</a>
      <div style="margin-left:auto;font-size:12px;color:var(--gray-500);display:flex;align-items:center"><?php echo count($riders); ?> riders found</div>
    </form>

    <div class="table-wrap">
      <table>
        <thead><tr><th>Rider</th><th>Contact</th><th>Exp</th><th>SpringScore™</th><th>Risk / Rec</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
          <?php if(!$conn): ?><tr><td colspan="7" style="padding:22px;text-align:center;color:var(--gray-500)">DB not connected. Import database.sql to see sample riders.</td></tr>
          <?php elseif(empty($riders)): ?><tr><td colspan="7" style="padding:22px;text-align:center;color:var(--gray-500)">No riders match filter</td></tr>
          <?php else: foreach($riders as $r): ?>
          <tr>
            <td>
              <div style="font-weight:700"><?php echo sanitize($r['full_name']); ?></div>
              <div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($r['lga']); ?> • <?php echo substr($r['created_at'],0,10); ?></div>
            </td>
            <td><div style="font-size:12px"><?php echo sanitize($r['phone']); ?></div><div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($r['email']); ?></div></td>
            <td><div style="font-size:12px;font-weight:600"><?php echo (int)$r['years_experience']; ?> yrs</div><div style="font-size:11px;color:var(--gray-500)"><?php echo (int)$r['experience_score']; ?> exp</div></td>
            <td>
              <div style="display:flex;align-items:center;gap:8px">
                <div style="font-weight:800;color:<?php echo get_score_color($r['overall_score']); ?>"><?php echo (int)$r['overall_score']; ?></div>
                <div class="score-mini" style="width:60px"><div class="score-mini-fill" style="width:<?php echo (int)$r['overall_score']; ?>%;background:<?php echo get_score_color($r['overall_score']); ?>"></div></div>
              </div>
              <div style="font-size:11px;color:var(--gray-500)"><?php echo $r['integrity_score']; ?>|<?php echo $r['reliability_score']; ?>|<?php echo $r['financial_score']; ?></div>
            </td>
            <td><div style="display:flex;flex-direction:column;gap:4px"><?php echo get_risk_badge($r['risk_level']); ?><span style="font-size:11px;font-weight:600"><?php echo sanitize($r['recommendation']); ?></span></div></td>
            <td><span class="badge <?php echo $r['status']=='approved'?'badge-low':($r['status']=='pending'?'badge-medium':'badge-high'); ?>" style="text-transform:uppercase;font-size:10px"><?php echo $r['status']; ?></span></td>
            <td>
              <div style="display:flex;gap:6px;flex-wrap:wrap">
                <a href="riders.php?view=<?php echo $r['id']; ?>" class="btn btn-white btn-sm" style="padding:6px 8px;font-size:11px"><i class="fa-solid fa-eye"></i></a>
                <?php if($r['status']!=='approved'): ?><a href="riders.php?approve=<?php echo $r['id']; ?>&filter=<?php echo $filter; ?>&order=<?php echo $order; ?>" class="btn btn-dark btn-sm" style="padding:6px 8px;font-size:11px"><i class="fa-solid fa-check"></i></a><?php endif; ?>
                <?php if($r['status']!=='rejected'): ?><a href="riders.php?reject=<?php echo $r['id']; ?>&filter=<?php echo $filter; ?>&order=<?php echo $order; ?>" class="btn btn-white btn-sm" style="padding:6px 8px;font-size:11px"><i class="fa-solid fa-xmark"></i></a><?php endif; ?>
                <a href="riders.php?delete=<?php echo $r['id']; ?>" onclick="return confirm('Delete?')" class="btn btn-sm" style="padding:6px 8px;font-size:11px;background:#FEE2E2;color:#991B1B;border:1px solid #FECACA"><i class="fa-solid fa-trash"></i></a>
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
<div class="admin-sidebar-overlay" id="adminSidebarOverlay"></div>
<script>
document.getElementById('adminMobileToggle').addEventListener('click', function() {
    document.getElementById('adminSidebar').classList.toggle('open');
    document.getElementById('adminSidebarOverlay').classList.toggle('active');
});
document.getElementById('adminSidebarOverlay').addEventListener('click', function() {
    document.getElementById('adminSidebar').classList.remove('open');
    document.getElementById('adminSidebarOverlay').classList.remove('active');
});
</script>
</body>
</html>
