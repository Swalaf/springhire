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
    if (isset($_GET['delete'])) {
        $id = (int)$_GET['delete'];
        mysqli_query($conn, "DELETE FROM employer_requests WHERE id=$id");
        $message = "Request #$id deleted.";
    }
    if (isset($_GET['contacted'])) {
        $id = (int)$_GET['contacted'];
        mysqli_query($conn, "UPDATE employer_requests SET status='contacted' WHERE id=$id");
        $message = "Request #$id marked as contacted.";
    }
    if (isset($_GET['close'])) {
        $id = (int)$_GET['close'];
        mysqli_query($conn, "UPDATE employer_requests SET status='closed' WHERE id=$id");
        $message = "Request #$id closed.";
    }
}

$filter = $_GET['filter'] ?? 'all';
$where = "1=1";
if ($filter === 'new') $where .= " AND status='new'";
if ($filter === 'contacted') $where .= " AND status='contacted'";
if ($filter === 'closed') $where .= " AND status='closed'";

$requests = [];
if ($conn) {
    $res = mysqli_query($conn, "SELECT * FROM employer_requests WHERE $where ORDER BY created_at DESC LIMIT 100");
    if ($res) while($r=mysqli_fetch_assoc($res)) $requests[]=$r;
}

$view_req = null;
if (isset($_GET['view']) && $conn) {
    $id = (int)$_GET['view'];
    $res = mysqli_query($conn, "SELECT * FROM employer_requests WHERE id=$id LIMIT 1");
    if ($res) $view_req = mysqli_fetch_assoc($res);
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Employer Requests - Admin</title>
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
      <a href="riders.php"><i class="fa-solid fa-motorcycle"></i> Rider Applications</a>
      <a href="requests.php" class="active"><i class="fa-solid fa-building"></i> Employer Requests</a>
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
    <?php if($view_req): ?>
    <div class="admin-top">
      <div>
        <a href="requests.php" style="font-size:12px;color:var(--gray-500)"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <h2 style="font-size:22px;font-weight:800;margin-top:4px"><?php echo sanitize($view_req['company_name']); ?></h2>
        <p style="font-size:12px;color:var(--gray-500)">#<?php echo $view_req['id']; ?> • <?php echo $view_req['created_at']; ?> • <?php echo sanitize($view_req['status']); ?></p>
      </div>
      <div style="display:flex;gap:8px">
        <a href="requests.php?contacted=<?php echo $view_req['id']; ?>&view=<?php echo $view_req['id']; ?>" class="btn btn-dark btn-sm"><i class="fa-solid fa-phone"></i> Mark Contacted</a>
        <a href="requests.php?close=<?php echo $view_req['id']; ?>&view=<?php echo $view_req['id']; ?>" class="btn btn-white btn-sm">Close</a>
        <a href="requests.php?delete=<?php echo $view_req['id']; ?>" onclick="return confirm('Delete?')" class="btn btn-sm" style="background:#FEE2E2;color:#991B1B;border:1px solid #FECACA"><i class="fa-solid fa-trash"></i></a>
      </div>
    </div>
    <?php if($message): ?><div class="alert alert-success"><?php echo sanitize($message); ?></div><?php endif; ?>
    <div class="form-card" style="padding:22px">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;font-size:13px">
        <div><span style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-500)">Company</span><div style="font-weight:700"><?php echo sanitize($view_req['company_name']); ?></div></div>
        <div><span style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-500)">Contact Person</span><div><?php echo sanitize($view_req['contact_person']); ?></div></div>
        <div><span style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-500)">Phone</span><div><?php echo sanitize($view_req['phone']); ?> • <a href="tel:<?php echo sanitize($view_req['phone']); ?>" style="color:var(--primary);font-weight:600">Call</a> • <a href="https://wa.me/<?php echo preg_replace('/[^0-9]/','',$view_req['phone']); ?>" target="_blank" style="color:var(--success);font-weight:600">WhatsApp</a></div></div>
        <div><span style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-500)">Email</span><div><?php echo sanitize($view_req['email']); ?> • <a href="mailto:<?php echo sanitize($view_req['email']); ?>" style="color:var(--primary)">Email</a></div></div>
        <div><span style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-500)">Location</span><div><?php echo sanitize($view_req['location']); ?></div></div>
        <div><span style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-500)">Need</span><div><?php echo (int)$view_req['number_of_riders']; ?> riders — <?php echo sanitize($view_req['employment_type']); ?></div></div>
        <div><span style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-500)">Salary Range</span><div><?php echo sanitize($view_req['salary_range']); ?></div></div>
        <div><span style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-500)">Remittance Model</span><div><?php echo sanitize($view_req['remittance_model']); ?></div></div>
        <div style="grid-column:1 / -1"><span style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--gray-500)">Job Description</span><div style="margin-top:6px;padding:12px;background:var(--gray-50);border:1px solid var(--gray-100);border-radius:10px;white-space:pre-wrap;line-height:1.6"><?php echo sanitize($view_req['job_description']); ?></div></div>
      </div>
      <div style="margin-top:18px;padding:12px;background:var(--primary-soft);border:1px solid #C7D2FE;border-radius:12px">
        <div style="font-size:12px;font-weight:700;color:var(--primary);margin-bottom:4px"><i class="fa-solid fa-lightbulb"></i> Next Step</div>
        <div style="font-size:12px;color:var(--gray-700)">Filter riders by LOW risk + location <?php echo sanitize($view_req['location']); ?>, copy profiles and send to employer via WhatsApp. Track status as contacted → closed.</div>
        <div style="margin-top:10px"><a href="riders.php?filter=low" class="btn btn-primary btn-sm">View Low Risk Riders</a></div>
      </div>
    </div>

    <?php else: ?>
    <div class="admin-top">
      <div><h2 style="font-size:22px;font-weight:800">Employer Requests</h2><p style="font-size:12px;color:var(--gray-500)">Companies looking to hire verified riders</p></div>
      <div style="display:flex;gap:8px">
        <a href="requests.php?filter=new" class="btn <?php echo $filter=='new'?'btn-dark':'btn-white'; ?> btn-sm">New</a>
        <a href="requests.php?filter=contacted" class="btn <?php echo $filter=='contacted'?'btn-dark':'btn-white'; ?> btn-sm">Contacted</a>
        <a href="requests.php?filter=all" class="btn <?php echo $filter=='all'?'btn-dark':'btn-white'; ?> btn-sm">All (<?php echo count($requests); ?>)</a>
      </div>
    </div>
    <?php if($message): ?><div class="alert alert-success"><?php echo sanitize($message); ?></div><?php endif; ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Company</th><th>Contact</th><th>Need</th><th>Location</th><th>Status</th><th>Date</th><th>Actions</th></tr></thead>
        <tbody>
          <?php if(!$conn): ?><tr><td colspan="7" style="text-align:center;padding:20px;color:var(--gray-500)">DB not connected — import database.sql to see requests</td></tr>
          <?php elseif(empty($requests)): ?><tr><td colspan="7" style="text-align:center;padding:20px;color:var(--gray-500)">No requests found</td></tr>
          <?php else: foreach($requests as $req): ?>
          <tr>
            <td><div style="font-weight:700"><?php echo sanitize($req['company_name']); ?></div><div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($req['salary_range']); ?></div></td>
            <td><div style="font-size:12px;font-weight:600"><?php echo sanitize($req['contact_person']); ?></div><div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($req['phone']); ?></div></td>
            <td><div style="font-size:12px;font-weight:700"><?php echo (int)$req['number_of_riders']; ?> riders</div><div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($req['employment_type']); ?></div></td>
            <td style="font-size:12px"><?php echo sanitize($req['location']); ?></td>
            <td><span class="badge <?php echo $req['status']=='new'?'badge-soft':($req['status']=='contacted'?'badge-low':'badge-medium'); ?>" style="text-transform:uppercase;font-size:10px"><?php echo $req['status']; ?></span></td>
            <td style="font-size:11px;color:var(--gray-500)"><?php echo substr($req['created_at'],0,16); ?></td>
            <td>
              <div style="display:flex;gap:6px">
                <a href="requests.php?view=<?php echo $req['id']; ?>" class="btn btn-white btn-sm" style="padding:6px 8px;font-size:11px"><i class="fa-solid fa-eye"></i></a>
                <a href="requests.php?contacted=<?php echo $req['id']; ?>" class="btn btn-dark btn-sm" style="padding:6px 8px;font-size:11px"><i class="fa-solid fa-phone"></i></a>
                <a href="requests.php?delete=<?php echo $req['id']; ?>" onclick="return confirm('Delete?')" class="btn btn-sm" style="padding:6px 8px;font-size:11px;background:#FEE2E2;color:#991B1B;border:1px solid #FECACA"><i class="fa-solid fa-trash"></i></a>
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
