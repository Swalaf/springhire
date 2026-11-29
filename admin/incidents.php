<?php
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';

$message = '';
// Note: SpringTrust is NOT reduced until status becomes Verified Incident (manual policy — no auto score change)

if ($conn) {
    if (isset($_POST['create_incident'])) {
        $driver_id = (int)$_POST['driver_id'];
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $status = $_POST['status'] ?? 'Pending Review';
        $allowed = ['No Incident','Pending Review','Verified Incident','Suspended'];
        if (!in_array($status, $allowed)) $status = 'Pending Review';
        $stmt = mysqli_prepare($conn, "INSERT INTO incidents (driver_id, title, description, status, reported_by) VALUES (?,?,?,?,'Admin')");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "isss", $driver_id, $title, $description, $status);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            // Sync driver incident_status
            $st = mysqli_real_escape_string($conn, $status);
            mysqli_query($conn, "UPDATE drivers SET incident_status='$st' WHERE id=$driver_id");
            if ($status === 'Suspended') mysqli_query($conn, "UPDATE drivers SET status='suspended' WHERE id=$driver_id");
            notify_admin('New Incident Submitted', '<p>Incident for driver #'.$driver_id.': '.sanitize($title).'</p><p>Status: '.sanitize($status).'</p>');
            $message = "Incident created.";
        }
    }
    if (isset($_POST['edit_incident'])) {
        $id = (int)$_POST['incident_id'];
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $status = $_POST['status'] ?? 'Pending Review';
        $notes = trim($_POST['admin_notes'] ?? '');
        $allowed = ['No Incident','Pending Review','Verified Incident','Suspended'];
        if (!in_array($status, $allowed)) $status = 'Pending Review';
        $stmt = mysqli_prepare($conn, "UPDATE incidents SET title=?, description=?, status=?, admin_notes=? WHERE id=?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ssssi", $title, $description, $status, $notes, $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT driver_id FROM incidents WHERE id=$id"));
            if ($row) {
                $did = (int)$row['driver_id'];
                $st = mysqli_real_escape_string($conn, $status);
                mysqli_query($conn, "UPDATE drivers SET incident_status='$st' WHERE id=$did");
                if ($status === 'Suspended') mysqli_query($conn, "UPDATE drivers SET status='suspended' WHERE id=$did");
            }
            $message = "Incident #$id updated.";
        }
    }
    if (isset($_GET['approve'])) {
        $id = (int)$_GET['approve'];
        mysqli_query($conn, "UPDATE incidents SET status='Verified Incident' WHERE id=$id");
        $row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT driver_id FROM incidents WHERE id=$id"));
        if ($row) {
            $did = (int)$row['driver_id'];
            mysqli_query($conn, "UPDATE drivers SET incident_status='Verified Incident' WHERE id=$did");
        }
        $message = "Incident #$id approved as Verified Incident. (SpringTrust not auto-reduced.)";
    }
    if (isset($_GET['delete'])) {
        $id = (int)$_GET['delete'];
        mysqli_query($conn, "DELETE FROM incidents WHERE id=$id");
        $message = "Incident deleted.";
    }
}

$filter = $_GET['filter'] ?? 'all';
$incidents = [];
if ($conn) {
    $where = "1=1";
    if ($filter !== 'all') $where .= " AND i.status='".mysqli_real_escape_string($conn, $filter)."'";
    $res = @mysqli_query($conn, "SELECT i.*, d.full_name, d.overall_score FROM incidents i LEFT JOIN drivers d ON d.id=i.driver_id WHERE $where ORDER BY i.created_at DESC LIMIT 100");
    if ($res) while ($r = mysqli_fetch_assoc($res)) $incidents[] = $r;
}

$drivers_list = [];
if ($conn) {
    $res = @mysqli_query($conn, "SELECT id, full_name FROM drivers ORDER BY full_name ASC LIMIT 200");
    if ($res) while ($r = mysqli_fetch_assoc($res)) $drivers_list[] = $r;
}

$edit = null;
if (isset($_GET['edit']) && $conn) {
    $id = (int)$_GET['edit'];
    $res = @mysqli_query($conn, "SELECT * FROM incidents WHERE id=$id LIMIT 1");
    if ($res) $edit = mysqli_fetch_assoc($res);
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Verified Incident Register - SpringHire Admin</title>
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
      <a href="incidents.php" class="active"><i class="fa-solid fa-triangle-exclamation"></i> Incidents</a>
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
    <div class="admin-top">
      <div>
        <h2 style="font-size:22px;font-weight:800">Verified Incident Register</h2>
        <p style="font-size:12px;color:var(--gray-500)">Admin only. Never automatic. SpringTrust not reduced until Verified Incident.</p>
      </div>
    </div>
    <?php if ($message): ?><div class="alert alert-success"><?php echo sanitize($message); ?></div><?php endif; ?>

    <div style="display:grid;grid-template-columns:1fr 1.2fr;gap:16px;margin-bottom:16px">
      <div class="form-card" style="padding:18px">
        <h3 style="font-size:14px;margin-bottom:12px"><?php echo $edit ? 'Edit Incident #'.$edit['id'] : 'Create Incident'; ?></h3>
        <form method="POST">
          <?php if ($edit): ?><input type="hidden" name="incident_id" value="<?php echo (int)$edit['id']; ?>"><?php endif; ?>
          <div class="form-group">
            <label>Driver *</label>
            <select name="driver_id" class="input" required <?php echo $edit?'disabled':''; ?>>
              <option value="">Select driver</option>
              <?php foreach ($drivers_list as $d): ?>
              <option value="<?php echo $d['id']; ?>" <?php echo ($edit && $edit['driver_id']==$d['id'])?'selected':''; ?>><?php echo sanitize($d['full_name']); ?> (#<?php echo $d['id']; ?>)</option>
              <?php endforeach; ?>
            </select>
            <?php if ($edit): ?><input type="hidden" name="driver_id" value="<?php echo (int)$edit['driver_id']; ?>"><?php endif; ?>
          </div>
          <div class="form-group">
            <label>Title *</label>
            <input type="text" name="title" class="input" required value="<?php echo sanitize($edit['title'] ?? ''); ?>">
          </div>
          <div class="form-group">
            <label>Description</label>
            <textarea name="description"><?php echo sanitize($edit['description'] ?? ''); ?></textarea>
          </div>
          <div class="form-group">
            <label>Status</label>
            <select name="status" class="input">
              <?php foreach (['No Incident','Pending Review','Verified Incident','Suspended'] as $s): ?>
              <option value="<?php echo $s; ?>" <?php echo ($edit['status'] ?? 'Pending Review')===$s?'selected':''; ?>><?php echo $s; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php if ($edit): ?>
          <div class="form-group">
            <label>Admin Notes</label>
            <textarea name="admin_notes"><?php echo sanitize($edit['admin_notes'] ?? ''); ?></textarea>
          </div>
          <button type="submit" name="edit_incident" class="btn btn-primary btn-sm">Update Incident</button>
          <a href="incidents.php" class="btn btn-white btn-sm">Cancel</a>
          <?php else: ?>
          <button type="submit" name="create_incident" class="btn btn-primary btn-sm">Create Incident</button>
          <?php endif; ?>
        </form>
      </div>
      <div>
        <div style="display:flex;gap:6px;margin-bottom:10px;flex-wrap:wrap">
          <a href="incidents.php?filter=all" class="btn btn-sm <?php echo $filter=='all'?'btn-dark':'btn-white'; ?>">All</a>
          <a href="incidents.php?filter=Pending Review" class="btn btn-sm <?php echo $filter=='Pending Review'?'btn-dark':'btn-white'; ?>">Pending Review</a>
          <a href="incidents.php?filter=Verified Incident" class="btn btn-sm <?php echo $filter=='Verified Incident'?'btn-dark':'btn-white'; ?>">Verified</a>
          <a href="incidents.php?filter=Suspended" class="btn btn-sm <?php echo $filter=='Suspended'?'btn-dark':'btn-white'; ?>">Suspended</a>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Driver</th><th>Title</th><th>Status</th><th>Date</th><th>Actions</th></tr></thead>
            <tbody>
              <?php if (!$conn): ?><tr><td colspan="5" style="padding:16px;text-align:center;color:var(--gray-500)">DB not connected</td></tr>
              <?php elseif (empty($incidents)): ?><tr><td colspan="5" style="padding:16px;text-align:center;color:var(--gray-500)">No incidents</td></tr>
              <?php else: foreach ($incidents as $i): ?>
              <tr>
                <td style="font-size:12px;font-weight:600"><?php echo sanitize($i['full_name'] ?? '—'); ?><div style="font-size:10px;color:var(--gray-500)">Score <?php echo (int)($i['overall_score']??0); ?></div></td>
                <td style="font-size:12px"><?php echo sanitize($i['title']); ?></td>
                <td><span class="badge <?php echo $i['status']=='Verified Incident'||$i['status']=='Suspended'?'badge-high':($i['status']=='Pending Review'?'badge-medium':'badge-low'); ?>" style="font-size:10px"><?php echo sanitize($i['status']); ?></span></td>
                <td style="font-size:11px"><?php echo substr($i['created_at'],0,10); ?></td>
                <td>
                  <a href="incidents.php?edit=<?php echo $i['id']; ?>" class="btn btn-white btn-sm" style="padding:4px 7px;font-size:11px"><i class="fa-solid fa-pen"></i></a>
                  <?php if ($i['status']!=='Verified Incident'): ?><a href="incidents.php?approve=<?php echo $i['id']; ?>" class="btn btn-dark btn-sm" style="padding:4px 7px;font-size:11px">Approve</a><?php endif; ?>
                  <a href="incidents.php?delete=<?php echo $i['id']; ?>" onclick="return confirm('Delete?')" class="btn btn-sm" style="padding:4px 7px;font-size:11px;background:#FEE2E2;color:#991B1B;border:1px solid #FECACA"><i class="fa-solid fa-trash"></i></a>
                </td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </main>
</div>
</body>
</html>
