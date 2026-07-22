<?php
$page_title = 'Payment History';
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

$payments = driver_payment_history($conn, $did, 200);
$total_paid = 0;
$total_pending = 0;
$total_failed = 0;
$last_payment = null;
foreach ($payments as $p) {
    if (in_array($p['payment_status'], ['paid','unlocked'])) $total_paid += (float)$p['amount'];
    elseif ($p['payment_status'] === 'pending') $total_pending += (float)$p['amount'];
    elseif ($p['payment_status'] === 'failed' || $p['payment_status'] === 'cancelled') $total_failed += (float)$p['amount'];
    if (!$last_payment || strcmp($p['created_at'] ?? '', $last_payment) > 0) {
        $last_payment = $p['created_at'] ?? '';
    }
}
?>
<section class="section" style="padding-top:32px">
  <div class="container">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px">
      <div>
        <h1 style="font-size:26px;margin:0">Payment History</h1>
        <p style="color:var(--gray-500);font-size:13px;margin:4px 0 0">All your SpringHire transactions and subscriptions in one place.</p>
      </div>
      <a href="driver-subscription.php" class="btn btn-primary btn-sm"><i class="fa-solid fa-badge-check"></i> Manage Subscription</a>
    </div>

    <!-- Summary cards -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-bottom:20px">
      <div class="form-card" style="padding:18px;text-align:center">
        <div style="font-size:12px;color:var(--gray-500);font-weight:600;text-transform:uppercase">Total Paid</div>
        <div style="font-size:24px;font-weight:800;color:var(--success);margin-top:4px">₦<?php echo number_format($total_paid); ?></div>
      </div>
      <div class="form-card" style="padding:18px;text-align:center">
        <div style="font-size:12px;color:var(--gray-500);font-weight:600;text-transform:uppercase">Pending</div>
        <div style="font-size:24px;font-weight:800;color:var(--warning);margin-top:4px">₦<?php echo number_format($total_pending); ?></div>
      </div>
      <div class="form-card" style="padding:18px;text-align:center">
        <div style="font-size:12px;color:var(--gray-500);font-weight:600;text-transform:uppercase">Failed / Cancelled</div>
        <div style="font-size:24px;font-weight:800;color:var(--gray-500);margin-top:4px">₦<?php echo number_format($total_failed); ?></div>
      </div>
      <div class="form-card" style="padding:18px;text-align:center">
        <div style="font-size:12px;color:var(--gray-500);font-weight:600;text-transform:uppercase">Total Transactions</div>
        <div style="font-size:24px;font-weight:800;color:var(--primary);margin-top:4px"><?php echo count($payments); ?></div>
      </div>
    </div>

    <!-- Table -->
    <div class="form-card" style="padding:0;overflow:hidden">
      <div style="padding:18px;border-bottom:1px solid var(--gray-100);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
        <h3 style="margin:0;font-size:15px">Transactions</h3>
        <?php if (is_dev_payment_mode()): ?>
          <span class="badge" style="background:#FEF3C7;color:#92400E;border:1px solid #FDE68A"><i class="fa-solid fa-flask"></i> Local Payment Mode</span>
        <?php endif; ?>
      </div>
      <?php if (empty($payments)): ?>
        <div style="padding:40px 20px;text-align:center;color:var(--gray-500)">
          <div style="font-size:36px;margin-bottom:8px"><i class="fa-solid fa-receipt"></i></div>
          <div style="font-size:14px">No payments yet.</div>
          <div style="font-size:12px;margin-top:4px">Verified+ purchases and other transactions will appear here.</div>
        </div>
      <?php else: ?>
        <div style="overflow-x:auto">
          <table style="width:100%;border-collapse:collapse;font-size:13px">
            <thead>
              <tr style="background:var(--gray-50);text-align:left">
                <th style="padding:12px 16px;font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--gray-500)">Date</th>
                <th style="padding:12px 16px;font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--gray-500)">Plan</th>
                <th style="padding:12px 16px;font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--gray-500)">Reference</th>
                <th style="padding:12px 16px;font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--gray-500)">Status</th>
                <th style="padding:12px 16px;font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--gray-500);text-align:right">Amount</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($payments as $p):
                $st = $p['payment_status'];
                $badge = 'badge-medium';
                if ($st === 'paid' || $st === 'unlocked') $badge = 'badge-low';
                elseif ($st === 'pending') $badge = 'badge-soft';
                elseif ($st === 'failed' || $st === 'cancelled') $badge = 'badge-high';
              ?>
              <tr style="border-top:1px solid var(--gray-100)">
                <td style="padding:12px 16px;white-space:nowrap"><?php echo sanitize(substr($p['created_at'] ?? '', 0, 10)); ?><div style="font-size:10px;color:var(--gray-400)"><?php echo sanitize(substr($p['created_at'] ?? '', 11, 8)); ?></div></td>
                <td style="padding:12px 16px;font-weight:600"><?php echo sanitize($p['plan'] ?? 'Verified+'); ?></td>
                <td style="padding:12px 16px;font-family:monospace;font-size:11px;color:var(--gray-600)"><?php echo sanitize($p['payment_ref']); ?><?php if (!empty($p['paystack_ref'])): ?><div style="color:var(--gray-400);font-size:10px">PS: <?php echo sanitize(substr($p['paystack_ref'], 0, 16)); ?></div><?php endif; ?></td>
                <td style="padding:12px 16px"><span class="badge <?php echo $badge; ?>" style="font-size:10px"><?php echo sanitize($st); ?></span></td>
                <td style="padding:12px 16px;text-align:right;font-weight:700">₦<?php echo number_format((float)$p['amount']); ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
