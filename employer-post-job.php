<?php
/**
 * Employers post driver jobs for free, edit or close them, and see who applied.
 *   employer-post-job.php          new job
 *   employer-post-job.php?id=N     edit job N + its applicants
 */
$page_title = 'Post a Job';
require_once 'includes/header.php';
require_once __DIR__ . '/includes/dash-nav.php';
require_once __DIR__ . '/includes/seo-landing.php';

if (!employer_logged_in()) {
    header('Location: login.php');
    exit;
}
$eid = (int)$_SESSION['employer_id'];
$emp = null;
if ($conn) { $r = @mysqli_query($conn, "SELECT * FROM employers WHERE id=$eid"); $emp = $r ? mysqli_fetch_assoc($r) : null; }

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$job = $id ? job_get($conn, $id) : null;
if ($job && ((int)$job['employer_id'] !== $eid || $job['origin'] !== 'native')) { $job = null; $id = 0; }
$errors = [];
$flash = $_SESSION['job_flash'] ?? ''; unset($_SESSION['job_flash']);

$v = $job ?: ['title' => '', 'company' => $emp['company_name'] ?? '', 'driver_type' => '', 'state' => $emp['state'] ?? '', 'city' => '', 'employment_type' => 'Full-time',
              'pay_min' => '', 'pay_max' => '', 'pay_period' => 'month', 'description' => '', 'requirements' => '', 'status' => 'active'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn) {
    // Applicant status changes
    if (isset($_POST['app_status']) && $job) {
        $aid = (int)$_POST['app_id'];
        $st = in_array($_POST['app_status'], ['new', 'shortlisted', 'hired', 'rejected'], true) ? $_POST['app_status'] : 'new';
        @mysqli_query($conn, "UPDATE job_applications SET status='$st' WHERE id=$aid AND job_id=" . (int)$job['id']);
        if ($st === 'shortlisted' || $st === 'hired') {
            $r = @mysqli_query($conn, "SELECT driver_id FROM job_applications WHERE id=$aid");
            if ($r && ($a = mysqli_fetch_assoc($r))) {
                send_notification($conn, (int)$a['driver_id'], 'driver', 'job_application',
                    $st === 'hired' ? 'You got the job! 🎉' : 'You were shortlisted',
                    ($st === 'hired' ? 'You were hired for "' : 'An employer shortlisted you for "') . $job['title'] . '". Keep your phone on.', job_url($job));
                if (function_exists('push_to_user')) push_to_user($conn, 'driver', (int)$a['driver_id'], $st === 'hired' ? 'You got the job! 🎉' : 'You were shortlisted', $job['title'], job_url($job));
            }
        }
        header('Location: employer-post-job.php?id=' . (int)$job['id'] . '#applicants'); exit;
    }
    // Close / reopen
    if (isset($_POST['set_status']) && $job) {
        $st = $_POST['set_status'] === 'active' ? 'active' : 'closed';
        $exp = $st === 'active' ? ", expires_at=GREATEST(COALESCE(expires_at, NOW()), NOW() + INTERVAL 30 DAY)" : '';
        @mysqli_query($conn, "UPDATE jobs SET status='$st'$exp WHERE id=" . (int)$job['id']);
        if ($st === 'active') job_after_publish($conn, (int)$job['id']);
        $_SESSION['job_flash'] = $st === 'active' ? 'Job reopened for 30 days.' : 'Job closed. Drivers can no longer apply.';
        header('Location: employer-post-job.php?id=' . (int)$job['id']); exit;
    }
    // Create / update
    if (isset($_POST['save_job'])) {
        $v = [
            'title' => trim((string)$_POST['title']),
            'company' => trim((string)($_POST['company'] ?? '')),
            'driver_type' => in_array($_POST['driver_type'] ?? '', DRIVER_TYPES, true) ? $_POST['driver_type'] : '',
            'state' => in_array($_POST['state'] ?? '', NIGERIA_STATES, true) ? $_POST['state'] : '',
            'city' => trim((string)($_POST['city'] ?? '')),
            'employment_type' => in_array($_POST['employment_type'] ?? '', JOB_EMPLOYMENT_TYPES, true) ? $_POST['employment_type'] : 'Full-time',
            'pay_min' => (int)preg_replace('/\D/', '', (string)($_POST['pay_min'] ?? '')) ?: null,
            'pay_max' => (int)preg_replace('/\D/', '', (string)($_POST['pay_max'] ?? '')) ?: null,
            'pay_period' => isset(JOB_PAY_PERIODS[$_POST['pay_period'] ?? '']) ? $_POST['pay_period'] : 'month',
            'description' => trim((string)$_POST['description']),
            'requirements' => trim((string)($_POST['requirements'] ?? '')),
        ];
        if (mb_strlen($v['title']) < 5) $errors[] = 'Give the job a clear title, e.g. "Dispatch rider needed in Lekki".';
        if ($v['driver_type'] === '') $errors[] = 'Choose the type of driver you need.';
        if ($v['state'] === '') $errors[] = 'Choose the state where the job is.';
        if (mb_strlen($v['description']) < 30) $errors[] = 'Describe the job in a few sentences (at least 30 characters).';
        if ($v['pay_min'] && $v['pay_max'] && $v['pay_max'] < $v['pay_min']) $errors[] = 'The highest pay must be more than the lowest pay.';
        if (preg_match('/\b(0[789][01]\d{8}|\+?234\d{10}|[\w.+-]+@[\w-]+\.[\w.]+)\b/', $v['description'] . ' ' . $v['requirements'])) {
            $errors[] = 'Please remove phone numbers and emails from the description. Drivers apply through SpringHire and you see their contact when you unlock them.';
        }
        if (!$errors) {
            $company = $v['company'] !== '' ? $v['company'] : ($emp['company_name'] ?? '');
            if ($job) {
                $st = mysqli_prepare($conn, 'UPDATE jobs SET title=?, company=?, driver_type=?, state=?, city=?, employment_type=?, pay_min=?, pay_max=?, pay_period=?, description=?, requirements=? WHERE id=? AND employer_id=?');
                $jid = (int)$job['id'];
                mysqli_stmt_bind_param($st, 'ssssssiisssii', $v['title'], $company, $v['driver_type'], $v['state'], $v['city'], $v['employment_type'], $v['pay_min'], $v['pay_max'], $v['pay_period'], $v['description'], $v['requirements'], $jid, $eid);
                mysqli_stmt_execute($st); mysqli_stmt_close($st);
                $_SESSION['job_flash'] = 'Job updated.';
            } else {
                $st = mysqli_prepare($conn, "INSERT INTO jobs (origin, employer_id, title, company, driver_type, state, city, employment_type, pay_min, pay_max, pay_period, description, requirements, status, published_at, expires_at, source_name)
                    VALUES ('native',?,?,?,?,?,?,?,?,?,?,?,?,'active',NOW(),NOW() + INTERVAL 30 DAY,'SpringHire')");
                mysqli_stmt_bind_param($st, 'issssssiisss', $eid, $v['title'], $company, $v['driver_type'], $v['state'], $v['city'], $v['employment_type'], $v['pay_min'], $v['pay_max'], $v['pay_period'], $v['description'], $v['requirements']);
                mysqli_stmt_execute($st);
                $jid = (int)mysqli_insert_id($conn); mysqli_stmt_close($st);
                @mysqli_query($conn, "UPDATE jobs SET slug='" . mysqli_real_escape_string($conn, ltrim(job_url(job_get($conn, $jid)), '/')) . "' WHERE id=$jid");
                audit_log($conn, 'job_posted', 'Job #' . $jid . ' "' . $v['title'] . '" by employer #' . $eid);
                job_after_publish($conn, $jid);
                $_SESSION['job_flash'] = 'Your job is live! Matching drivers are being alerted.';
                $_SESSION['fb_event'] = 'Lead';
            }
            header('Location: employer-post-job.php?id=' . $jid); exit;
        }
    }
}

$applicants = [];
if ($job && $conn) {
    $r = @mysqli_query($conn, 'SELECT a.*, d.full_name, d.driver_type, d.state, d.lga, d.years_experience, d.overall_score, d.passport_photo, d.status AS driver_status,
        (SELECT COUNT(*) FROM contact_unlocks cu WHERE cu.driver_id=d.id AND cu.employer_id=' . $eid . " AND cu.payment_status IN ('paid','unlocked')) AS unlocked
        FROM job_applications a JOIN drivers d ON d.id=a.driver_id WHERE a.job_id=" . (int)$job['id'] . ' ORDER BY FIELD(a.status,"new","shortlisted","hired","rejected"), a.created_at DESC');
    if ($r) $applicants = mysqli_fetch_all($r, MYSQLI_ASSOC);
}
$my_jobs = employer_jobs($conn, $eid, 30);

dash_open('employer', 'post', $emp['company_name'] ?? 'Employer', (string)($emp['company_logo'] ?? ''), 'Employer');
?>
<?php if ($flash): ?><div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?php echo sanitize($flash); ?></div><?php endif; ?>

<div class="dcard">
  <div class="dcard-head">
    <h2><?php echo $job ? 'Edit job' : 'Post a driver job (free)'; ?></h2>
    <?php if ($job): ?><a href="<?php echo sanitize(job_url($job)); ?>" target="_blank">View job page ↗</a><?php endif; ?>
  </div>
  <?php if ($job): ?>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:12px">
      <span class="pill <?php echo $job['status'] === 'active' ? 'live' : 'off'; ?>" style="margin:0"><span class="dot"></span><?php echo $job['status'] === 'active' ? 'Live until ' . date('j M', strtotime($job['expires_at'])) : ucfirst($job['status']); ?></span>
      <span class="badge badge-soft"><?php echo (int)$job['views']; ?> views</span>
      <form method="POST" style="margin-left:auto"><input type="hidden" name="id" value="<?php echo (int)$job['id']; ?>">
        <?php if ($job['status'] === 'active'): ?><button name="set_status" value="closed" class="btn btn-white btn-sm">Close job</button>
        <?php else: ?><button name="set_status" value="active" class="btn btn-primary btn-sm">Reopen for 30 days</button><?php endif; ?>
      </form>
    </div>
  <?php endif; ?>
  <?php if ($errors): ?><div class="alert alert-error"><?php foreach ($errors as $e): ?><div>• <?php echo sanitize($e); ?></div><?php endforeach; ?></div><?php endif; ?>
  <form method="POST">
    <?php if ($job): ?><input type="hidden" name="id" value="<?php echo (int)$job['id']; ?>"><?php endif; ?>
    <div class="form-group"><label>Job title *</label><input class="input" name="title" required maxlength="160" value="<?php echo sanitize($v['title']); ?>" placeholder="e.g. Dispatch rider needed in Lekki"></div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
      <div class="form-group"><label>Type of driver *</label><select class="input" name="driver_type" required><option value="">Choose…</option><?php foreach (DRIVER_TYPES as $t): ?><option <?php echo $v['driver_type'] === $t ? 'selected' : ''; ?>><?php echo sanitize($t); ?></option><?php endforeach; ?></select></div>
      <div class="form-group"><label>Job type</label><select class="input" name="employment_type"><?php foreach (JOB_EMPLOYMENT_TYPES as $t): ?><option <?php echo $v['employment_type'] === $t ? 'selected' : ''; ?>><?php echo sanitize($t); ?></option><?php endforeach; ?></select></div>
      <div class="form-group"><label>State *</label><select class="input" name="state" required><option value="">Choose…</option><?php foreach (NIGERIA_STATES as $s): ?><option value="<?php echo sanitize($s); ?>" <?php echo $v['state'] === $s ? 'selected' : ''; ?>><?php echo sanitize(sh_state_name($s) === $s ? $s : $s . ' (' . sh_state_name($s) . ')'); ?></option><?php endforeach; ?></select></div>
      <div class="form-group"><label>Area / city</label><input class="input" name="city" maxlength="100" value="<?php echo sanitize($v['city']); ?>" placeholder="e.g. Lekki, Ikeja"></div>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px">
      <div class="form-group"><label>Pay from (₦)</label><input class="input" name="pay_min" inputmode="numeric" value="<?php echo sanitize((string)$v['pay_min']); ?>" placeholder="e.g. 80000"></div>
      <div class="form-group"><label>Pay up to (₦)</label><input class="input" name="pay_max" inputmode="numeric" value="<?php echo sanitize((string)$v['pay_max']); ?>" placeholder="e.g. 120000"></div>
      <div class="form-group"><label>Paid</label><select class="input" name="pay_period"><?php foreach (JOB_PAY_PERIODS as $k => $l): ?><option value="<?php echo $k; ?>" <?php echo $v['pay_period'] === $k ? 'selected' : ''; ?>><?php echo $l; ?></option><?php endforeach; ?></select></div>
    </div>
    <p style="font-size:12px;color:var(--gray-500);margin:-6px 0 12px">Jobs that show pay get many more applicants.</p>
    <div class="form-group"><label>About the job *</label><textarea class="input" name="description" rows="6" required placeholder="Working hours, routes, vehicle provided or not, how you pay, start date…"><?php echo sanitize($v['description']); ?></textarea></div>
    <div class="form-group"><label>Requirements</label><textarea class="input" name="requirements" rows="3" placeholder="e.g. Valid licence, 2+ years experience, lives in Lagos Island"><?php echo sanitize($v['requirements']); ?></textarea></div>
    <button name="save_job" value="1" class="btn btn-primary btn-lg btn-block"><?php echo $job ? 'Save changes' : 'Post job for free'; ?></button>
    <p style="font-size:12px;color:var(--gray-500);margin:8px 0 0">Jobs stay live for 30 days. Matching drivers get an alert. You see applicants here and unlock their phone number as usual.</p>
  </form>
</div>

<?php if ($job): ?>
<div class="dcard" id="applicants">
  <div class="dcard-head"><h2>Applicants (<?php echo count($applicants); ?>)</h2></div>
  <?php if (!$applicants): ?>
    <div class="dempty"><i class="fa-solid fa-users"></i>No applicants yet. Share your job on WhatsApp to reach more drivers.
      <div style="margin-top:10px"><a class="btn btn-sm" style="background:#25D366;color:#fff" target="_blank" rel="noopener" href="https://wa.me/?text=<?php echo rawurlencode($job['title'] . ' – apply on SpringHire: https://springhire.ng' . job_url($job)); ?>"><i class="fa-brands fa-whatsapp"></i> Share job</a></div></div>
  <?php else: ?>
    <div class="dlist">
      <?php foreach ($applicants as $a): ?>
        <div class="dlist-item" style="flex-wrap:wrap">
          <?php echo dash_avatar($a['full_name'], (string)$a['passport_photo']); ?>
          <div class="t" style="min-width:160px">
            <b><?php echo sanitize(get_first_name($a['full_name'])); ?> <span class="badge badge-soft">Trust <?php echo (int)$a['overall_score']; ?></span></b>
            <small><?php echo sanitize($a['driver_type']); ?> · <?php echo sanitize($a['lga'] ? $a['lga'] . ', ' : ''); ?><?php echo sanitize($a['state']); ?> · <?php echo (int)$a['years_experience']; ?> yrs · applied <?php echo sanitize(strtolower(job_age_label($a['created_at']))); ?></small>
            <?php if ($a['note'] !== ''): ?><div style="font-size:13px;margin-top:4px;color:var(--gray-700)">“<?php echo sanitize($a['note']); ?>”</div><?php endif; ?>
          </div>
          <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
            <a class="btn btn-white btn-sm" href="driver-profile.php?id=<?php echo (int)$a['driver_id']; ?>" target="_blank">Profile</a>
            <?php if ((int)$a['unlocked']): ?><span class="badge badge-low">Contact unlocked</span>
            <?php else: ?><a class="btn btn-primary btn-sm" href="employer-unlock.php?driver_id=<?php echo (int)$a['driver_id']; ?>"><i class="fa-solid fa-lock-open"></i> Unlock contact</a><?php endif; ?>
            <form method="POST" style="display:inline"><input type="hidden" name="id" value="<?php echo (int)$job['id']; ?>"><input type="hidden" name="app_id" value="<?php echo (int)$a['id']; ?>">
              <select name="app_status" class="input" style="padding:6px 8px;font-size:12px;width:auto" onchange="this.form.submit()">
                <?php foreach (['new' => 'New', 'shortlisted' => 'Shortlisted', 'hired' => 'Hired', 'rejected' => 'Not a fit'] as $k => $l): ?><option value="<?php echo $k; ?>" <?php echo $a['status'] === $k ? 'selected' : ''; ?>><?php echo $l; ?></option><?php endforeach; ?>
              </select>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($my_jobs): ?>
<div class="dcard">
  <div class="dcard-head"><h2>All your jobs</h2><?php if ($job): ?><a href="employer-post-job.php">+ New job</a><?php endif; ?></div>
  <div class="dlist">
    <?php foreach ($my_jobs as $j): ?>
      <a class="dlist-item" href="employer-post-job.php?id=<?php echo (int)$j['id']; ?>">
        <div class="t"><b><?php echo sanitize($j['title']); ?></b><small><?php echo sanitize(ucfirst($j['status'])); ?> · <?php echo sanitize(job_location_label($j)); ?></small></div>
        <span class="badge <?php echo (int)$j['new_applicants'] ? 'badge-low' : 'badge-soft'; ?>"><?php echo (int)$j['applications_count']; ?> applicant<?php echo (int)$j['applications_count'] === 1 ? '' : 's'; ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php dash_close(); require_once 'includes/footer.php'; ?>
