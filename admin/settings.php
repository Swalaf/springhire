<?php
session_start();
if (!isset($_SESSION['admin_logged'])) { header('Location: login.php'); exit; }
require_once '../includes/config.php';
require_once '../includes/functions.php';

$message = '';
$settings = get_all_settings($conn);

$pay_err = ''; $pay_note = '';
$pay_err = ''; $pay_note = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $fields = [
        'company_name','support_email','support_phone',
        'launch_offer_price','monthly_subscription_price',
        'primary_color','secondary_color',
        'smtp_host','smtp_port','smtp_user','smtp_pass',
        'facebook_url','twitter_url','instagram_url','linkedin_url',
        'maintenance_mode',
    ];
    foreach ($fields as $f) {
        if (isset($_POST[$f])) {
            set_setting($conn, $f, (string)$_POST[$f]);
        }
    }
    $pay_err = ''; $pay_note = '';
    $np = trim((string)($_POST['paystack_public_key'] ?? ''));
    $ns = trim((string)($_POST['paystack_secret_key'] ?? ''));
    if (!empty($_POST['paystack_clear'])) {
        set_setting($conn, 'paystack_public_key', '');
        set_setting($conn, 'paystack_secret_key', '');
        $pay_note = 'Admin-saved Paystack keys removed. The site now uses the keys in the config file.';
    } else {
        if ($np !== '') {
            if (preg_match('/^pk_(test|live)_[A-Za-z0-9]+$/', $np)) set_setting($conn, 'paystack_public_key', $np);
            else $pay_err = 'Public key must start with pk_test_ or pk_live_.';
        }
        if ($ns !== '') {
            if (preg_match('/^sk_(test|live)_[A-Za-z0-9]+$/', $ns)) set_setting($conn, 'paystack_secret_key', $ns);
            else $pay_err .= ($pay_err ? ' ' : '') . 'Secret key must start with sk_test_ or sk_live_.';
        }
    }
    $cur = strtoupper(trim((string)($_POST['paystack_currency'] ?? '')));
    if (in_array($cur, ['NGN','GHS','ZAR','KES','USD'], true)) set_setting($conn, 'paystack_currency', $cur);
    $pk_mode = paystack_key_mode(paystack_public_key()); $sk_mode = paystack_key_mode(paystack_secret_key());
    if ($pk_mode && $sk_mode && $pk_mode !== $sk_mode) $pay_err .= ($pay_err ? ' ' : '') . 'Warning: your public key is ' . strtoupper($pk_mode) . ' but your secret key is ' . strtoupper($sk_mode) . '. They must be the same mode.';
    if (!empty($_POST['paystack_test'])) {
        list($t_ok, $t_msg) = paystack_test_connection();
        if ($t_ok) $pay_note = trim($pay_note . ' ' . $t_msg); else $pay_err .= ($pay_err ? ' ' : '') . $t_msg;
    }
    $message = 'Settings saved successfully.';
    $settings = get_all_settings($conn);
    audit_log($conn, 'settings_update', 'Admin updated system settings');
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Settings - SpringHire Admin</title>
<link rel="icon" type="image/svg+xml" href="/images/favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="/images/favicon-32.png">
<link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
<meta name="theme-color" content="#0F3BFF">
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
      <a href="traffic.php"><i class="fa-solid fa-chart-line"></i> Traffic</a>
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
<h3 style="font-size:15px;margin:0 0 14px"><i class="fa-solid fa-credit-card"></i> Paystack Payments</h3>
<?php
$ps_pk = paystack_public_key(); $ps_sk = paystack_secret_key();
$ps_db_pk = trim((string)get_setting($conn, 'paystack_public_key', '')); $ps_db_sk = trim((string)get_setting($conn, 'paystack_secret_key', ''));
$ps_mode = paystack_key_mode($ps_sk) ?: paystack_key_mode($ps_pk);
$ps_src = ($ps_db_sk !== '' || $ps_db_pk !== '') ? 'Admin settings (this page)' : 'Config file (includes/config.php)';
$ps_mask = function ($k) { return $k === '' ? 'not set' : substr($k, 0, 8) . '••••••••' . substr($k, -4); };
$ps_cur = paystack_currency();
$ps_base = rtrim(defined('BASE_URL') ? BASE_URL : ('https://' . $_SERVER['HTTP_HOST']), '/');
?>
<?php if ($pay_err): ?><div class="alert alert-danger" style="margin-bottom:14px"><i class="fa-solid fa-triangle-exclamation"></i> <?php echo htmlspecialchars($pay_err); ?></div><?php endif; ?>
<?php if ($pay_note): ?><div class="alert alert-success" style="margin-bottom:14px"><i class="fa-solid fa-check"></i> <?php echo htmlspecialchars($pay_note); ?></div><?php endif; ?>
<div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:14px;font-size:13px">
  <span style="padding:4px 10px;border-radius:999px;font-weight:700;color:#fff;background:<?php echo $ps_mode === 'live' ? '#16a34a' : ($ps_mode === 'test' ? '#f59e0b' : '#6b7280'); ?>"><?php echo $ps_mode ? strtoupper($ps_mode) . ' MODE' : 'NOT CONFIGURED'; ?></span>
  <span style="color:var(--gray-500)">Keys in use come from: <strong><?php echo htmlspecialchars($ps_src); ?></strong></span>
  <span style="color:var(--gray-500)">Gateway: <strong><?php echo ($ps_pk !== '' && $ps_sk !== '') ? 'enabled' : 'disabled (keys missing)'; ?></strong></span>
</div>
<?php if ($ps_mode === 'test'): ?><div class="alert" style="margin-bottom:14px;background:#fffbeb;border:1px solid #fcd34d;color:#92400e"><i class="fa-solid fa-flask"></i> Test mode: no real money is charged. Paste your live keys (pk_live_ / sk_live_) to accept real payments.</div><?php endif; ?>
<div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
<div class="form-group"><label>Public Key</label><input type="text" name="paystack_public_key" class="input" value="" placeholder="Leave blank to keep: <?php echo htmlspecialchars($ps_mask($ps_pk)); ?>" autocomplete="off"></div>
<div class="form-group"><label>Secret Key</label><input type="password" name="paystack_secret_key" class="input" value="" placeholder="Leave blank to keep: <?php echo htmlspecialchars($ps_mask($ps_sk)); ?>" autocomplete="new-password"></div>
<div class="form-group"><label>Currency</label><select name="paystack_currency" class="input"><?php foreach (['NGN' => 'NGN - Nigerian Naira', 'GHS' => 'GHS - Ghanaian Cedi', 'ZAR' => 'ZAR - South African Rand', 'KES' => 'KES - Kenyan Shilling', 'USD' => 'USD - US Dollar'] as $c => $lbl): ?><option value="<?php echo $c; ?>"<?php echo $ps_cur === $c ? ' selected' : ''; ?>><?php echo $lbl; ?></option><?php endforeach; ?></select></div>
<div class="form-group"><label>&nbsp;</label><label style="font-weight:400;font-size:13px;display:flex;gap:8px;align-items:center;margin-top:10px"><input type="checkbox" name="paystack_clear" value="1"> Remove admin-saved keys (use config file keys)</label></div>
</div>
<div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-top:6px">
<div class="form-group"><label>Callback URL (paste in Paystack &rarr; Settings &rarr; API Keys &amp; Webhooks)</label><div style="display:flex;gap:6px"><input type="text" id="ps_cb" class="input" readonly value="<?php echo htmlspecialchars($ps_base . '/paystack-callback.php'); ?>"><button type="button" class="btn btn-secondary" onclick="navigator.clipboard.writeText(document.getElementById('ps_cb').value);this.textContent='Copied'">Copy</button></div></div>
<div class="form-group"><label>Webhook URL</label><div style="display:flex;gap:6px"><input type="text" id="ps_wh" class="input" readonly value="<?php echo htmlspecialchars($ps_base . '/paystack-webhook.php'); ?>"><button type="button" class="btn btn-secondary" onclick="navigator.clipboard.writeText(document.getElementById('ps_wh').value);this.textContent='Copied'">Copy</button></div></div>
</div>
<div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:6px"><button type="submit" name="paystack_test" value="1" class="btn btn-secondary"><i class="fa-solid fa-plug"></i> Save &amp; test Paystack connection</button></div>
<p style="font-size:12px;color:var(--gray-500);margin:10px 0 0">Keys are saved when you press Save. Stored keys are never shown in full; leave a key field blank to keep the current one. Get your keys at dashboard.paystack.com &rarr; Settings &rarr; API Keys &amp; Webhooks.</p>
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