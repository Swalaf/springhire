<?php
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';

$message = '';
if ($conn) {
    if (isset($_GET['read'])) {
        $id = (int)$_GET['read'];
        mysqli_query($conn, "UPDATE contact_messages SET status='read' WHERE id=$id");
        $message = "Marked as read.";
    }
    if (isset($_GET['delete'])) {
        $id = (int)$_GET['delete'];
        mysqli_query($conn, "DELETE FROM contact_messages WHERE id=$id");
        $message = "Deleted.";
    }
}

$msgs = [];
if ($conn) {
    $res = @mysqli_query($conn, "SELECT * FROM contact_messages ORDER BY created_at DESC LIMIT 100");
    if ($res) while ($r = mysqli_fetch_assoc($res)) $msgs[] = $r;
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Messages - SpringHire Admin</title>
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
      <a href="reviews.php"><i class="fa-solid fa-star"></i> Reviews</a>
      <a href="unlocks.php"><i class="fa-solid fa-lock-open"></i> Unlocks</a>
      <a href="jobs.php"><i class="fa-solid fa-briefcase"></i> Jobs</a>
      <a href="messages.php" class="active"><i class="fa-solid fa-envelope"></i> Messages</a>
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
      <div><h2 style="font-size:22px;font-weight:800">Contact Messages</h2></div>
    </div>
    <?php if ($message): ?><div class="alert alert-success"><?php echo sanitize($message); ?></div><?php endif; ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Date</th><th>From</th><th>Subject</th><th>Message</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
          <?php if (!$conn): ?><tr><td colspan="6" style="padding:20px;text-align:center;color:var(--gray-500)">DB not connected</td></tr>
          <?php elseif (empty($msgs)): ?><tr><td colspan="6" style="padding:20px;text-align:center;color:var(--gray-500)">No messages</td></tr>
          <?php else: foreach ($msgs as $m): ?>
          <tr>
            <td style="font-size:11px"><?php echo substr($m['created_at'],0,16); ?></td>
            <td>
              <div style="font-weight:600;font-size:13px"><?php echo sanitize($m['name']); ?></div>
              <div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($m['email']); ?> <?php echo sanitize($m['phone']); ?></div>
            </td>
            <td style="font-size:13px;font-weight:600"><?php echo sanitize($m['subject']); ?></td>
            <td style="font-size:12px;max-width:240px"><?php echo sanitize(mb_substr($m['message'],0,100)); ?></td>
            <td><span class="badge <?php echo $m['status']=='new'?'badge-soft':'badge-low'; ?>" style="text-transform:uppercase;font-size:10px"><?php echo $m['status']; ?></span></td>
            <td>
              <?php if ($m['status']==='new'): ?><a href="messages.php?read=<?php echo $m['id']; ?>" class="btn btn-dark btn-sm" style="padding:5px 8px;font-size:11px">Mark Read</a><?php endif; ?>
              <a href="mailto:<?php echo sanitize($m['email']); ?>" class="btn btn-white btn-sm" style="padding:5px 8px;font-size:11px"><i class="fa-solid fa-reply"></i></a>
              <a href="messages.php?delete=<?php echo $m['id']; ?>" onclick="return confirm('Delete?')" class="btn btn-sm" style="padding:5px 8px;font-size:11px;background:#FEE2E2;color:#991B1B;border:1px solid #FECACA"><i class="fa-solid fa-trash"></i></a>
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
