<?php
/**
 * One job. Reached through jobs.php (/jobs/{slug}-{id}), which sets $job_id.
 * SpringHire jobs: listed drivers apply in one tap; the employer sees the applicant and
 * unlocks their phone number as usual. Imported jobs: logged-in drivers see the employer's
 * contact (WhatsApp / call / email) or the original listing.
 */
if (!isset($job_id)) { header('Location: /jobs'); exit; }
$job = job_get($conn, (int)$job_id);
$visible = $job && $conn && ($r = @mysqli_query($conn, 'SELECT 1 FROM jobs WHERE id=' . (int)$job_id . ' AND ' . jobs_visible_sql(''))) && mysqli_num_rows($r) > 0;
$is_owner = $job && employer_logged_in() && (int)$job['employer_id'] === (int)$_SESSION['employer_id'];

if (!$job || (!$visible && !$is_owner)) {
    http_response_code($job ? 410 : 404);
    $page_title = 'Job no longer available'; $base_root = true;
    require_once __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container" style="max-width:560px;text-align:center"><h2>This job is no longer available</h2><p style="color:var(--gray-500)">It may have been filled or closed.</p><a href="/jobs" class="btn btn-primary">See open jobs</a></div></section>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

// Old or wrong slug: send to the right address.
$canonical = job_url($job);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if ($path !== $canonical && $_SERVER['REQUEST_METHOD'] === 'GET') { header('Location: ' . $canonical, true, 301); exit; }

$me = null;
if (driver_logged_in()) {
    $r = @mysqli_query($conn, 'SELECT * FROM drivers WHERE id=' . (int)$_SESSION['driver_id']);
    $me = $r ? mysqli_fetch_assoc($r) : null;
}
$did = (int)($me['id'] ?? 0);
$flash = '';

// Actions: apply / save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $me && $visible) {
    if (isset($_POST['save_job'])) {
        if (job_is_saved($conn, (int)$job['id'], $did)) @mysqli_query($conn, "DELETE FROM saved_jobs WHERE driver_id=$did AND job_id=" . (int)$job['id']);
        else @mysqli_query($conn, "INSERT IGNORE INTO saved_jobs (driver_id, job_id) VALUES ($did, " . (int)$job['id'] . ")");
        header('Location: ' . $canonical); exit;
    }
    if (isset($_POST['apply']) && $job['origin'] === 'native' && ($me['status'] ?? '') === 'approved' && !driver_applied($conn, (int)$job['id'], $did)) {
        $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 600);
        $st = mysqli_prepare($conn, 'INSERT IGNORE INTO job_applications (job_id, driver_id, note) VALUES (?,?,?)');
        $jid = (int)$job['id'];
        mysqli_stmt_bind_param($st, 'iis', $jid, $did, $note);
        mysqli_stmt_execute($st);
        if (mysqli_stmt_affected_rows($st) > 0) {
            @mysqli_query($conn, "UPDATE jobs SET applications_count=applications_count+1 WHERE id=$jid");
            send_notification($conn, (int)$job['employer_id'], 'employer', 'job_application', 'New applicant: ' . get_first_name($me['full_name']),
                get_first_name($me['full_name']) . ' (' . ($me['driver_type'] ?: 'Driver') . ', ' . ($me['state'] ?: 'Nigeria') . ') applied for "' . $job['title'] . '".',
                'employer-post-job.php?id=' . $jid . '#applicants');
            if (function_exists('push_to_user')) push_to_user($conn, 'employer', (int)$job['employer_id'], 'New applicant for ' . $job['title'], get_first_name($me['full_name']) . ' applied. Tap to see their profile.', '/employer-post-job.php?id=' . $jid . '#applicants');
            $_SESSION['fb_event'] = 'SubmitApplication';
        }
        mysqli_stmt_close($st);
        header('Location: ' . $canonical . '?applied=1'); exit;
    }
}
if (!$is_owner && $_SERVER['REQUEST_METHOD'] === 'GET') @mysqli_query($conn, 'UPDATE jobs SET views=views+1 WHERE id=' . (int)$job['id']);

$applied = $me ? driver_applied($conn, (int)$job['id'], $did) : null;
$saved = $me ? job_is_saved($conn, (int)$job['id'], $did) : false;
$listed = $me && ($me['status'] ?? '') === 'approved';
$pay = job_pay_label($job);
$url_abs = 'https://springhire.ng' . $canonical;
$share_text = $job['title'] . ' – ' . job_location_label($job) . ($pay ? ' – ' . $pay : '') . "\n" . $url_abs;

$page_title = $job['title'] . ' – ' . job_location_label($job);
$page_desc = mb_substr(trim(preg_replace('/\s+/', ' ', ($job['company'] ? $job['company'] . ' is hiring: ' : '') . $job['title'] . '. ' . job_location_label($job) . '. ' . ($pay ? $pay . '. ' : '') . strip_tags((string)$job['description']))), 0, 155);
$base_root = true;
require_once __DIR__ . '/includes/header.php';
echo job_jsonld($job);

$related = array_values(array_filter(jobs_feed($conn, ['type' => $job['driver_type']], $me, 6)['jobs'], fn($x) => (int)$x['id'] !== (int)$job['id']));
?>
<section class="section" style="padding-top:28px">
  <div class="container">
    <a href="/jobs" style="font-size:13px;font-weight:600"><i class="fa-solid fa-arrow-left"></i> All jobs</a>
    <?php if (isset($_GET['applied']) && $applied): ?>
      <div class="alert alert-success" style="margin-top:12px"><i class="fa-solid fa-circle-check"></i> <strong>Application sent!</strong> The employer can now see your profile. You'll get an alert when they contact you.</div>
    <?php endif; ?>
    <?php if ($is_owner && !$visible): ?><div class="alert alert-warning" style="margin-top:12px">This job is <?php echo sanitize($job['status']); ?> and not visible to drivers. <a href="/employer-post-job.php?id=<?php echo (int)$job['id']; ?>">Manage</a></div><?php endif; ?>

    <div class="job-layout" style="margin-top:14px">
      <div class="dcard">
        <div class="job-card-top">
          <div class="dash-avatar lg"><i class="fa-solid <?php echo stripos($job['driver_type'] . $job['title'], 'rider') !== false ? 'fa-motorcycle' : 'fa-car-side'; ?>"></i></div>
          <div style="flex:1;min-width:0">
            <h1 style="font-size:clamp(20px,3vw,28px);margin:0 0 4px"><?php echo sanitize($job['title']); ?></h1>
            <div class="job-meta" style="font-size:14px"><?php echo sanitize($job['company'] ?: 'Employer'); ?> · <i class="fa-solid fa-location-dot"></i> <?php echo sanitize(job_location_label($job)); ?></div>
          </div>
        </div>
        <div class="job-tags">
          <?php if ($pay): ?><span class="job-tag pay"><?php echo sanitize($pay); ?></span><?php endif; ?>
          <?php if ($job['driver_type']): ?><span class="job-tag"><?php echo sanitize($job['driver_type']); ?></span><?php endif; ?>
          <span class="job-tag"><?php echo sanitize($job['employment_type']); ?></span>
          <span class="job-tag muted"><i class="fa-regular fa-clock"></i> Posted <?php echo sanitize(strtolower(job_age_label($job['published_at']))); ?></span>
          <?php if ($job['origin'] === 'native'): ?><span class="job-tag" style="background:var(--primary-soft);color:var(--primary)"><i class="fa-solid fa-shield-halved"></i> Posted on SpringHire</span><?php endif; ?>
        </div>
        <hr style="border:none;border-top:1px solid var(--gray-100);margin:18px 0">
        <h2 style="font-size:16px">About the job</h2>
        <?php sh_promo_text(trim((string)$job['description']) ?: 'No description provided.', 'job-body', crc32((string)$job['id'])); ?>
        <?php if (trim((string)$job['requirements']) !== ''): ?>
          <h2 style="font-size:16px;margin-top:18px">Requirements</h2>
          <div class="job-body"><?php echo sanitize($job['requirements']); ?></div>
        <?php endif; ?>
        <?php if ($job['origin'] === 'imported' && $job['source_name']): ?>
          <p style="font-size:12px;color:var(--gray-500);margin-top:18px">Source: <?php echo sanitize($job['source_name']); ?>. SpringHire is not the employer; check the details before you go to an interview and never pay money to get a job.</p>
        <?php endif; ?>
      </div>

      <aside class="job-aside">
        <div class="dcard" id="apply">
          <?php if ($job['origin'] === 'native'): ?>
            <?php if ($is_owner): ?>
              <b><?php echo (int)$job['applications_count']; ?> applicant<?php echo (int)$job['applications_count'] === 1 ? '' : 's'; ?></b>
              <a href="/employer-post-job.php?id=<?php echo (int)$job['id']; ?>#applicants" class="btn btn-primary btn-block" style="margin-top:10px">See applicants</a>
            <?php elseif ($applied): ?>
              <div style="font-weight:700;color:var(--success)"><i class="fa-solid fa-circle-check"></i> You applied <?php echo sanitize(strtolower(job_age_label($applied['created_at']))); ?></div>
              <p style="font-size:13px;color:var(--gray-600);margin:6px 0 0">The employer can see your profile. Keep your phone on.</p>
            <?php elseif ($listed): ?>
              <form method="POST">
                <label style="font-size:13px;font-weight:600">Message to the employer (optional)</label>
                <textarea name="note" class="input" rows="3" maxlength="600" placeholder="e.g. I have 4 years dispatch experience in Lekki and my own bike."></textarea>
                <button name="apply" value="1" class="btn btn-primary btn-block btn-lg" style="margin-top:10px"><i class="fa-solid fa-paper-plane"></i> Apply now</button>
              </form>
              <p style="font-size:12px;color:var(--gray-500);margin:8px 0 0">Your SpringHire profile and SpringTrust score are shared with this employer.</p>
            <?php elseif ($me): ?>
              <b>Finish your profile to apply</b>
              <p style="font-size:13px;color:var(--gray-600)">Employers only accept drivers with a complete, verified profile.</p>
              <a href="/driver-dashboard.php" class="btn btn-primary btn-block">Finish my profile</a>
            <?php elseif (employer_logged_in()): ?>
              <p style="font-size:13px;color:var(--gray-600);margin:0">Drivers apply to this job from their SpringHire account.</p>
            <?php else: ?>
              <b>Apply in 1 minute</b>
              <p style="font-size:13px;color:var(--gray-600)">Create your free driver account, then apply with one tap.</p>
              <a href="/register" class="btn btn-primary btn-block">Join free & apply</a>
              <a href="/driver-login.php" class="btn btn-white btn-block" style="margin-top:8px">I have an account</a>
            <?php endif; ?>
          <?php else: $links = job_contact_links($job); ?>
            <b>How to apply</b>
            <?php if ($me || employer_logged_in()): ?>
              <?php if (!$links): ?><p style="font-size:13px;color:var(--gray-600)">No contact was given for this job.</p><?php endif; ?>
              <div style="display:grid;gap:8px;margin-top:10px">
                <?php foreach ($links as [$label, $icon, $href, $color]): ?>
                  <a href="<?php echo sanitize($href); ?>" target="_blank" rel="noopener nofollow" class="btn btn-block" style="background:<?php echo $color; ?>;color:#fff;border-color:<?php echo $color; ?>"><i class="<?php echo $icon; ?>"></i> <?php echo sanitize($label); ?></a>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <p style="font-size:13px;color:var(--gray-600)">Log in or create a free driver account to see the employer's contact.</p>
              <a href="/register" class="btn btn-primary btn-block">Join free to see contact</a>
              <a href="/driver-login.php" class="btn btn-white btn-block" style="margin-top:8px">Log in</a>
            <?php endif; ?>
          <?php endif; ?>
        </div>

        <div class="dcard" style="display:grid;gap:8px">
          <?php if ($me): ?>
            <form method="POST"><button name="save_job" value="1" class="btn btn-white btn-block"><i class="fa-<?php echo $saved ? 'solid' : 'regular'; ?> fa-bookmark"></i> <?php echo $saved ? 'Saved' : 'Save job'; ?></button></form>
          <?php endif; ?>
          <a class="btn btn-block" style="background:#25D366;color:#fff;border-color:#25D366" target="_blank" rel="noopener" href="https://wa.me/?text=<?php echo rawurlencode($share_text); ?>"><i class="fa-brands fa-whatsapp"></i> Share on WhatsApp</a>
          <button type="button" class="btn btn-white btn-block" onclick="navigator.clipboard&&navigator.clipboard.writeText('<?php echo sanitize($url_abs); ?>');this.textContent='Link copied ✓'"><i class="fa-solid fa-link"></i> Copy link</button>
        </div>
      </aside>
    </div>

    <?php if ($related): ?>
      <h2 style="font-size:18px;margin:30px 0 12px">Similar jobs</h2>
      <div class="jobs-list">
        <?php foreach (array_slice($related, 0, 4) as $j): ?>
          <a class="job-card" href="<?php echo sanitize(job_url($j)); ?>"><h3><?php echo sanitize($j['title']); ?></h3><div class="job-meta"><?php echo sanitize(job_subtitle($j)); ?></div></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php if (!$is_owner && !$applied): ?>
<div class="job-apply-bar">
  <a href="#apply" class="btn btn-primary"><?php echo $job['origin'] === 'native' ? 'Apply now' : 'How to apply'; ?></a>
  <a class="btn" style="background:#25D366;color:#fff;border-color:#25D366;flex:0 0 auto" target="_blank" rel="noopener" href="https://wa.me/?text=<?php echo rawurlencode($share_text); ?>" aria-label="Share on WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
</div>
<script>document.body.classList.add('has-applybar');</script>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
