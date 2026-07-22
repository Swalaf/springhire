<?php
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';

$message = '';
$settings = get_all_settings($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $fields = [
        'company_name','support_email','support_phone',
        'launch_offer_price','monthly_subscription_price',
        'primary_color','secondary_color',
        'paystack_public_key','paystack_secret_key',
        'smtp_host','smtp_port','smtp_user','smtp_pass',
        'facebook_url','twitter_url','instagram_url','linkedin_url',
        'maintenance_mode',
    ];
    foreach ($fields as $f) {
        if (isset($_POST[$f])) {
            set_setting($conn, $f, (string)$_POST[$f]);
        }
    }
    $message = 'Settings saved successfully.';
    $settings = get_all_settings($conn);
    audit_log($conn, 'settings_update', 'Admin updated system settings');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Settings - SpringHire Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../css/style.css">
<style>
.admin-shell{display:grid;grid-template-columns:240px 1fr;min-height:100vh}
.admin-sidebar{background:#0B1220;color:white;padding:18px 14px;display:flex;flex-direction:column;gap:6px}
.admin-sidebar .admin-brand{display:flex;align-items:center;gap:10px;padding:6px 8px 18px;border-bottom:1px solid rgba(255,255,255,.1);margin-bottom:14px}
.admin-sidebar .admin-nav a{color:#94A3B8;text-decoration:none;padding:10px 12px;border-radius:8px;display:flex;align-items:center;gap:10px;font-size:13.5px;font-weight:500}
.admin-sidebar .admin-nav a.active{background:rgba(15,59,255,.2);color:white}
.admin-sidebar .admin-nav a:hover{background:rgba(255,255,255,.05);color:white}
.admin-main{padding:24px 28px;background:#F8FAFC;overflow-x:auto}
.admin-top{display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;flex-wrap:wrap;gap:12px}
.admin-mobile-header{display:none;background:#0B1220;color:white;padding:14px 18px;justify-content:space-between;align-items:center}
.admin-mobile-toggle{background:none;border:1px solid rgba(255,255,255,.2);color:white;padding:6px 10px;border-radius:6px;cursor:pointer}
.admin-sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:998}
.admin-sidebar-overlay.active{display:block}
@media (max-width:768px){
  .admin-shell{grid-template-columns:1fr}
  .admin-mobile-header{display:flex}
  .admin-sidebar{position:fixed;left:-260px;top:0;bottom:0;width:240px;z-index:999;transition:left .3s}
  .admin-sidebar.open{left:0}
}
</style>
</head>
<body>
<?php echo impersonation_banner(); ?>
<?php echo view_as_banner(); ?>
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
      <a href="messages.php"><i class="fa-solid fa-envelope"></i> Messages</a>
      <a href="audit-log.php"><i class="fa-solid fa-clipboard-list"></i> Audit Log</a>
      <a href="system-health.php"><i class="fa-solid fa-heart-pulse"></i> System Health</a>
      <a href="settings.php" class="active"><i class="fa-solid fa-sliders"></i> Settings</a>
      <a href="backup.php"><i class="fa-solid fa-database"></i> Backup</a>
      <a href="../index.php" target="_blank"><i class="fa-solid fa-globe"></i> View Website</a>
      <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </nav>
  </aside>
  <main class="admin-main">
    <div class="admin-top">
      <div>
        <h2 style="font-size:24px;font-weight:800">System Settings</h2>
        <p style="font-size:13px;color:var(--gray-500)">Configure platform branding, pricing, payments & integrations</p>
      </div>
    </div>
    <?php if ($message): ?><div class="alert alert-success" style="margin-bottom:18px"><i class="fa-solid fa-check"></i> <?php echo htmlspecialchars($message); ?></div><?php endif; ?>

    <form method="POST">
      <?php echo csrf_field(); ?>
      <div class="form-card" style="padding:18px;margin-bottom:18px">
        <h3 style="font-size:15px;margin:0 0 14px"><i class="fa-solid fa-building"></i> Company</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
          <div class="form-group"><label>Company Name</label><input type="text" name="company_name" class="input" value="<?php echo htmlspecialchars($settings['company_name'] ?? SITE_NAME); ?>"></div>
          <div class="form-group"><label>Support Email</label><input type="email" name="support_email" class="input" value="<?php echo htmlspecialchars($settings['support_email'] ?? SUPPORT_EMAIL); ?>"></div>
          <div class="form-group"><label>Support Phone</label><input type="text" name="support_phone" class="input" value="<?php echo htmlspecialchars($settings['support_phone'] ?? ''); ?>"></div>
          <div class="form-group"><label>Maintenance Mode</label><select name="maintenance_mode" class="input"><option value="0" <?php echo ($settings['maintenance_mode'] ?? '0')==='0'?'selected':''; ?>>Off</option><option value="1" <?php echo ($settings['maintenance_mode'] ?? '0')==='1'?'selected':''; ?>>On</option></select></div>
        </div>
      </div>

      <div class="form-card" style="padding:18px;margin-bottom:18px">
        <h3 style="font-size:15px;margin:0 0 14px"><i class="fa-solid fa-palette"></i> Branding</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
          <div class="form-group"><label>Primary Color</label><input type="text" name="primary_color" class="input" value="<?php echo htmlspecialchars($settings['primary_color'] ?? '#0F3BFF'); ?>"></div>
          <div class="form-group"><label>Secondary Color</label><input type="text" name="secondary_color" class="input" value="<?php echo htmlspecialchars($settings['secondary_color'] ?? '#FFD41D'); ?>"></div>
        </div>
      </div>

      <div class="form-card" style="padding:18px;margin-bottom:18px">
        <h3 style="font-size:15px;margin:0 0 14px"><i class="fa-solid fa-tag"></i> Pricing</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
          <div class="form-group"><label>Launch Offer Price (₦)</label><input type="number" name="launch_offer_price" class="input" value="<?php echo htmlspecialchars($settings['launch_offer_price'] ?? UNLOCK_PRICE); ?>"></div>
          <div class="form-group"><label>Monthly Subscription Price (₦)</label><input type="number" name="monthly_subscription_price" class="input" value="<?php echo htmlspecialchars($settings['monthly_subscription_price'] ?? UNLIMITED_MONTHLY_PRICE); ?>"></div>
        </div>
      </div>

      <div class="form-card" style="padding:18px;margin-bottom:18px">
        <h3 style="font-size:15px;margin:0 0 14px"><i class="fa-solid fa-credit-card"></i> Paystack</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
          <div class="form-group"><label>Public Key</label><input type="text" name="paystack_public_key" class="input" value="<?php echo htmlspecialchars($settings['paystack_public_key'] ?? PAYSTACK_PUBLIC_KEY); ?>"></div>
          <div class="form-group"><label>Secret Key</label><input type="text" name="paystack_secret_key" class="input" value="<?php echo htmlspecialchars($settings['paystack_secret_key'] ?? PAYSTACK_SECRET_KEY); ?>"></div>
        </div>
      </div>

      <div class="form-card" style="padding:18px;margin-bottom:18px">
        <h3 style="font-size:15px;margin:0 0 14px"><i class="fa-solid fa-envelope"></i> SMTP (Optional)</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
          <div class="form-group"><label>SMTP Host</label><input type="text" name="smtp_host" class="input" value="<?php echo htmlspecialchars($settings['smtp_host'] ?? ''); ?>"></div>
          <div class="form-group"><label>SMTP Port</label><input type="number" name="smtp_port" class="input" value="<?php echo htmlspecialchars($settings['smtp_port'] ?? '587'); ?>"></div>
          <div class="form-group"><label>SMTP User</label><input type="text" name="smtp_user" class="input" value="<?php echo htmlspecialchars($settings['smtp_user'] ?? ''); ?>"></div>
          <div class="form-group"><label>SMTP Pass</label><input type="text" name="smtp_pass" class="input" value="<?php echo htmlspecialchars($settings['smtp_pass'] ?? ''); ?>"></div>
        </div>
      </div>

      <div class="form-card" style="padding:18px;margin-bottom:18px">
        <h3 style="font-size:15px;margin:0 0 14px"><i class="fa-solid fa-share-nodes"></i> Social Media</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
          <div class="form-group"><label>Facebook URL</label><input type="url" name="facebook_url" class="input" value="<?php echo htmlspecialchars($settings['facebook_url'] ?? ''); ?>"></div>
          <div class="form-group"><label>Twitter URL</label><input type="url" name="twitter_url" class="input" value="<?php echo htmlspecialchars($settings['twitter_url'] ?? ''); ?>"></div>
          <div class="form-group"><label>Instagram URL</label><input type="url" name="instagram_url" class="input" value="<?php echo htmlspecialchars($settings['instagram_url'] ?? ''); ?>"></div>
          <div class="form-group"><label>LinkedIn URL</label><input type="url" name="linkedin_url" class="input" value="<?php echo htmlspecialchars($settings['linkedin_url'] ?? ''); ?>"></div>
        </div>
      </div>

      <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Settings</button>
    </form>
  </main>
</div>
<div class="admin-sidebar-overlay" id="adminSidebarOverlay"></div>
<script>
document.getElementById('adminMobileToggle')?.addEventListener('click', function() {
    document.getElementById('adminSidebar').classList.toggle('open');
    document.getElementById('adminSidebarOverlay').classList.toggle('active');
});
document.getElementById('adminSidebarOverlay')?.addEventListener('click', function() {
    document.getElementById('adminSidebar').classList.remove('open');
    this.classList.remove('active');
});
</script>
</body>
</html>
