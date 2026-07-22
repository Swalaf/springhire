<?php
$page_title = 'Driver Subscription';
require_once 'includes/header.php';

if (!driver_logged_in()) {
    header('Location: driver-login.php');
    exit;
}

$did = (int)$_SESSION['driver_id'];
$driver = null;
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

$sub = driver_subscription_info($driver);
$is_plus = $sub['verified_plus'];
$expiry = $sub['expiry_date'];
$status = $sub['status'];
$days_left = 0;
if ($is_plus && $expiry) {
    $days_left = max(0, (int)floor((strtotime($expiry) - time()) / 86400));
}
?>
<section class="section" style="padding-top:32px">
  <div class="container">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px">
      <div>
        <h1 style="font-size:26px;margin:0">Driver Subscription</h1>
        <p style="color:var(--gray-500);font-size:13px;margin:4px 0 0">Manage your SpringHire plan and Verified+ status.</p>
      </div>
      <a href="driver-dashboard.php" class="btn btn-white btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to Dashboard</a>
    </div>

    <!-- Current Plan -->
    <div class="form-card" style="padding:24px;margin-bottom:18px">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:14px">
        <div>
          <span class="kicker"><i class="fa-solid fa-badge-check"></i> Current Plan</span>
          <h2 style="margin:6px 0 4px"><?php echo $is_plus ? 'Verified+' : 'FREE'; ?></h2>
          <div style="font-size:13px;color:var(--gray-600)">
            <?php if ($is_plus): ?>
              Status: <strong style="color:var(--<?php echo $status==='ACTIVE'?'success':'danger'; ?>)"><?php echo sanitize($status); ?></strong>
              <?php if ($expiry): ?>
                • Expires <strong><?php echo sanitize(substr($expiry, 0, 10)); ?></strong> (<?php echo (int)$days_left; ?> day<?php echo $days_left===1?'':'s'; ?> left)
              <?php endif; ?>
            <?php else: ?>
              You are on the free plan. Upgrade to Verified+ for higher ranking and a verified badge.
            <?php endif; ?>
          </div>
        </div>
        <div>
          <?php if (!$is_plus): ?>
            <a href="payment.php?type=verified_plus&driver_id=<?php echo (int)$did; ?>" class="btn btn-primary btn-lg"><i class="fa-solid fa-arrow-up"></i> Upgrade to Verified+</a>
          <?php elseif ($status !== 'ACTIVE'): ?>
            <a href="payment.php?type=verified_plus&driver_id=<?php echo (int)$did; ?>" class="btn btn-primary btn-lg"><i class="fa-solid fa-rotate"></i> Renew Verified+</a>
          <?php else: ?>
            <a href="payment.php?type=verified_plus&driver_id=<?php echo (int)$did; ?>" class="btn btn-dark"><i class="fa-solid fa-rotate"></i> Renew / Extend</a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Plan comparison -->
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:18px" class="plan-grid">
      <div class="form-card" style="padding:24px">
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px">
          <div style="width:40px;height:40px;border-radius:10px;background:var(--gray-100);color:var(--gray-600);display:grid;place-items:center"><i class="fa-solid fa-user"></i></div>
          <div>
            <h3 style="margin:0">FREE</h3>
            <div style="font-size:12px;color:var(--gray-500)">Current default</div>
          </div>
        </div>
        <div style="font-size:30px;font-weight:800;margin:14px 0">₦0</div>
        <ul style="list-style:none;display:grid;gap:8px;font-size:13px;color:var(--gray-700);padding:0;margin:0">
          <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Driver profile in marketplace</li>
          <li><i class="fa-solid fa-check" style="color:var(--success)"></i> SpringTrust™ score</li>
          <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Basic search ranking</li>
          <li><i class="fa-solid fa-xmark" style="color:var(--gray-400)"></i> No verified badge</li>
          <li><i class="fa-solid fa-xmark" style="color:var(--gray-400)"></i> Standard placement</li>
        </ul>
        <?php if (!$is_plus): ?>
          <div style="margin-top:14px;text-align:center;color:var(--primary);font-weight:700;font-size:13px"><i class="fa-solid fa-circle-check"></i> Your Current Plan</div>
        <?php endif; ?>
      </div>

      <div class="form-card" style="padding:24px;border:2px solid var(--primary);position:relative;background:linear-gradient(180deg, var(--primary-soft) 0%, white 60%)">
        <div style="position:absolute;top:-12px;right:18px;background:var(--primary);color:white;padding:4px 12px;border-radius:999px;font-size:11px;font-weight:700">RECOMMENDED</div>
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px">
          <div style="width:40px;height:40px;border-radius:10px;background:var(--primary);color:white;display:grid;place-items:center"><i class="fa-solid fa-badge-check"></i></div>
          <div>
            <h3 style="margin:0">Verified+</h3>
            <div style="font-size:12px;color:var(--gray-500)">One-time • Launch price</div>
          </div>
        </div>
        <div style="font-size:30px;font-weight:800;margin:14px 0">₦<?php echo number_format(VERIFIED_PLUS_PRICE); ?> <span style="font-size:14px;color:var(--gray-400);text-decoration:line-through;font-weight:500">₦<?php echo number_format(VERIFIED_PLUS_NORMAL); ?></span></div>
        <ul style="list-style:none;display:grid;gap:8px;font-size:13px;color:var(--gray-700);padding:0;margin:0">
          <li><i class="fa-solid fa-check" style="color:var(--success)"></i> <strong>Verified+ badge</strong> on profile</li>
          <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Higher search ranking</li>
          <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Featured profile placement</li>
          <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Priority visibility</li>
          <li><i class="fa-solid fa-check" style="color:var(--success)"></i> Professional verification certificate</li>
        </ul>
        <div style="margin-top:16px">
          <a href="payment.php?type=verified_plus&driver_id=<?php echo (int)$did; ?>" class="btn btn-primary btn-block btn-lg">
            <i class="fa-solid fa-<?php echo $is_plus?'rotate':'arrow-up'; ?>"></i> <?php echo $is_plus?'Renew / Extend Verified+':'Upgrade to Verified+'; ?>
          </a>
        </div>
        <?php if (is_dev_payment_mode()): ?>
          <div style="margin-top:8px;font-size:11px;color:var(--gray-500);text-align:center"><i class="fa-solid fa-flask"></i> Development Mode — Local payment simulation only</div>
        <?php endif; ?>
      </div>
    </div>

    <div class="form-card" style="padding:18px;margin-top:18px">
      <h3 style="margin:0 0 10px;font-size:15px"><i class="fa-solid fa-clock-rotate-left"></i> Recent Activity</h3>
      <?php
        $recent = driver_payment_history($conn, $did, 5);
      ?>
      <?php if (empty($recent)): ?>
        <p style="color:var(--gray-500);font-size:13px;margin:0">No payments yet. Your plan changes and Verified+ purchases will appear here.</p>
      <?php else: ?>
        <div style="display:grid;gap:8px">
          <?php foreach ($recent as $r): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:10px;border:1px solid var(--gray-100);border-radius:10px;flex-wrap:wrap;gap:8px">
              <div>
                <div style="font-weight:600;font-size:13px"><?php echo sanitize($r['plan'] ?? 'Verified+'); ?></div>
                <div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize(substr($r['created_at'], 0, 10)); ?> • Ref: <?php echo sanitize($r['payment_ref']); ?></div>
              </div>
              <div style="display:flex;align-items:center;gap:8px">
                <span class="badge <?php echo $r['payment_status']==='paid'||$r['payment_status']==='unlocked'?'badge-low':'badge-medium'; ?>" style="font-size:10px"><?php echo sanitize($r['payment_status']); ?></span>
                <span style="font-weight:700;font-size:13px">₦<?php echo number_format((float)$r['amount']); ?></span>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <div style="text-align:right;margin-top:8px"><a href="driver-payments.php" class="small">View full payment history →</a></div>
      <?php endif; ?>
    </div>
  </div>
</section>

<style>
.plan-grid { display:grid; grid-template-columns:1fr 1fr; gap:18px; }
@media (max-width: 768px) { .plan-grid { grid-template-columns:1fr !important; } }
</style>

<?php require_once 'includes/footer.php'; ?>
