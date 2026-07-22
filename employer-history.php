<?php
$page_title = 'Hiring History';
require_once 'includes/header.php';

if (!employer_logged_in()) {
    header('Location: login.php');
    exit;
}

$eid = (int)$_SESSION['employer_id'];
$unlocks = [];
$payments = [];

if ($conn) {
    $stmt = mysqli_prepare($conn, "SELECT cu.*, d.full_name, d.driver_type, d.state as dstate, d.status as driver_status, d.overall_score, d.whatsapp FROM contact_unlocks cu LEFT JOIN drivers d ON d.id=cu.driver_id WHERE cu.employer_id=? ORDER BY cu.created_at DESC");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $eid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $unlocks[] = $r;
        mysqli_stmt_close($stmt);
    }
    
    $stmt = mysqli_prepare($conn, "SELECT * FROM employer_payments WHERE employer_id=? ORDER BY created_at DESC");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $eid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $payments[] = $r;
        mysqli_stmt_close($stmt);
    }
}
?>

<section class="section" style="padding-top:32px">
  <div class="container">
    <a href="employer-dashboard.php" class="small" style="color:var(--gray-500)"><i class="fa-solid fa-arrow-left"></i> Back to dashboard</a>
    <h2 style="margin:18px 0 20px">Hiring & Payment History</h2>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px" class="history-grid">
      <div class="form-card" style="padding:18px">
        <h3 style="font-size:15px;margin-bottom:12px">Unlock History — Driver Name, Date, Status</h3>
        <?php if (empty($unlocks)): ?>
          <p style="color:var(--gray-500);font-size:13px;text-align:center;padding:20px 0">No unlocks yet.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Driver</th><th>Unlock Date</th><th>Current Status</th><th>Score</th><th>Actions</th></tr></thead>
              <tbody>
                <?php foreach ($unlocks as $u): ?>
                <tr>
                  <td style="font-weight:600;font-size:12px"><?php echo sanitize($u['full_name'] ?? '—'); ?><div style="font-size:11px;color:var(--gray-500)"><?php echo sanitize($u['driver_type'] ?? ''); ?></div></td>
                  <td style="font-size:12px"><?php echo substr($u['created_at'], 0, 16); ?></td>
                  <td><span class="badge <?php echo ($u['driver_status'] ?? '')=='approved'?'badge-low':'badge-medium'; ?>" style="font-size:10px"><?php echo sanitize($u['driver_status'] ?? '—'); ?></span> <span class="badge" style="font-size:10px"><?php echo sanitize($u['payment_status']); ?></span></td>
                  <td style="font-weight:700"><?php echo (int)($u['overall_score'] ?? 0); ?></td>
                  <td style="text-align:right;white-space:nowrap">
                    <?php if (!empty($u['driver_id']) && $u['payment_status']==='unlocked'): ?>
                    <a href="driver-profile.php?id=<?php echo (int)$u['driver_id']; ?>" class="btn btn-white btn-sm" style="padding:3px 8px;font-size:10px;margin-right:4px">Profile</a>
                    <?php
                      $wa_hist = !empty($u['whatsapp']) ? $u['whatsapp'] : ($u['phone'] ?? '');
                      if (!empty($wa_hist)):
                    ?>
                    <a href="<?php echo whatsapp_chat($wa_hist, 'Hello, I found you on SpringHire and would like to discuss a driving opportunity.'); ?>" target="_blank" rel="noopener" class="btn btn-sm" style="padding:3px 8px;font-size:10px;background:#25D366;color:white;border-color:#25D366"><i class="fa-brands fa-whatsapp"></i></a>
                    <?php endif; ?>
                    <?php endif; ?>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <div class="form-card" style="padding:18px">
        <h3 style="font-size:15px;margin-bottom:12px">Payment History — Date, Plan, Amount, Status</h3>
        <?php if (empty($payments)): ?>
          <p style="color:var(--gray-500);font-size:13px;text-align:center;padding:20px 0">No payments yet.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Date</th><th>Plan</th><th>Amount</th><th>Status</th><th>Reference</th></tr></thead>
              <tbody>
                <?php foreach ($payments as $p): ?>
                <tr>
                  <td style="font-size:12px"><?php echo substr($p['created_at'], 0, 16); ?></td>
                  <td style="font-size:12px"><?php echo sanitize(employer_plan_label($p['plan'])); ?></td>
                  <td style="font-weight:600"><?php echo format_naira($p['amount']); ?></td>
                  <td><span class="badge <?php echo in_array($p['payment_status'],['paid','unlocked'])?'badge-low':($p['payment_status']=='failed'?'badge-high':'badge-medium'); ?>" style="font-size:10px;text-transform:uppercase"><?php echo sanitize($p['payment_status']); ?></span></td>
                  <td style="font-size:11px;color:var(--gray-500);font-family:monospace"><?php echo sanitize($p['payment_ref'] ?? '—'); ?></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <style>@media(max-width:820px){.history-grid{grid-template-columns:1fr!important}}</style>
  </div>
</section>

<?php require_once 'includes/footer.php'; ?>
