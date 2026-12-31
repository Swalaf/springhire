<?php
$page_title = 'Alerts';
require_once 'includes/header.php';
require_once __DIR__ . '/includes/dash-nav.php';

if (driver_logged_in()) {
    $role = 'driver'; $uid = (int)$_SESSION['driver_id'];
    $name = $_SESSION['driver_name'] ?? 'Driver'; $sub = 'Driver';
    $photo = '';
    if ($conn) { $r = @mysqli_query($conn, "SELECT passport_photo FROM drivers WHERE id=$uid"); if ($r && ($x = mysqli_fetch_assoc($r))) $photo = (string)$x['passport_photo']; }
} elseif (employer_logged_in()) {
    $role = 'employer'; $uid = (int)$_SESSION['employer_id'];
    $name = $_SESSION['employer_company'] ?: ($_SESSION['employer_name'] ?? 'Employer'); $sub = 'Employer';
    $photo = '';
} else {
    header('Location: login.php');
    exit;
}

$items = get_notifications($conn, $uid, $role, 50);
$was_unread = array_map(fn($n) => (int)$n['id'], array_filter($items, fn($n) => empty($n['is_read'])));
mark_notifications_read($conn, $uid, $role);

$icons = ['profile_approved' => 'fa-circle-check', 'new_driver' => 'fa-user-plus', 'unlock' => 'fa-unlock', 'contact_unlocked' => 'fa-unlock',
          'job_application' => 'fa-briefcase', 'new_job' => 'fa-briefcase', 'payment' => 'fa-credit-card', 'saved' => 'fa-bookmark'];

dash_open($role, 'alerts', $name, $photo, $sub);
?>
<div class="dcard">
  <div class="dcard-head"><h2><i class="fa-solid fa-bell" style="color:var(--primary)"></i> Alerts</h2></div>
  <?php if (!$items): ?>
    <div class="dempty"><i class="fa-regular fa-bell"></i>No alerts yet. We'll let you know when <?php echo $role === 'driver' ? 'employers view or contact you, or new jobs match you' : 'drivers apply to your jobs or new drivers match your needs'; ?>.</div>
  <?php else: ?>
    <div class="dlist">
      <?php foreach ($items as $n): $ic = $icons[$n['type']] ?? 'fa-bell'; ?>
        <a class="dlist-item<?php echo in_array((int)$n['id'], $was_unread, true) ? ' unread' : ''; ?>" href="<?php echo sanitize($n['link'] ?: '#'); ?>">
          <div class="dash-avatar" style="width:36px;height:36px;border-radius:10px"><i class="fa-solid <?php echo $ic; ?>"></i></div>
          <div class="t"><b><?php echo sanitize($n['title']); ?></b><small><?php echo sanitize($n['body']); ?></small></div>
          <small style="color:var(--gray-400);white-space:nowrap"><?php echo sanitize(date('j M', strtotime($n['created_at']))); ?></small>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php dash_close(); require_once 'includes/footer.php'; ?>
