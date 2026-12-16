<?php
/**
 * Driver & rider jobs feed.
 *   /jobs                          all jobs (filters in the query string)
 *   /jobs/{title-slug}-{id}        one job (handled by job.php)
 *   /jobs/{type}-in-{city} etc.    search landing pages, e.g. /jobs/dispatch-riders-in-lagos
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/jobs.php';
require_once __DIR__ . '/includes/seo-landing.php';

$slug = strtolower(trim((string)($_GET['slug'] ?? ''), '/'));
if ($slug !== '' && preg_match('/(?:^|-)(\d+)$/', $slug, $m)) {
    $job_id = (int)$m[1];
    require __DIR__ . '/job.php';
    exit;
}

$landing_jobs = null;
if ($slug !== '') {
    $landing_jobs = sh_landing_from_slug($slug);
    if (!$landing_jobs) {
        http_response_code(404);
        $page_title = 'Page not found'; $base_root = true;
        require_once __DIR__ . '/includes/header.php';
        echo '<section class="section"><div class="container" style="max-width:560px;text-align:center"><h2>Page not found</h2><a href="/jobs" class="btn btn-primary">See all jobs</a></div></section>';
        require_once __DIR__ . '/includes/footer.php';
        exit;
    }
    $base_root = true;
}

$f = [
    'q' => trim((string)($_GET['q'] ?? '')),
    'type' => $landing_jobs['type'] ?? trim((string)($_GET['type'] ?? '')),
    'state' => $landing_jobs['state'] ?? trim((string)($_GET['state'] ?? '')),
    'employment' => trim((string)($_GET['employment'] ?? '')),
    'pay' => (int)($_GET['pay'] ?? 0),
    'days' => (int)($_GET['days'] ?? 0),
];
if ($f['type'] !== '' && !in_array($f['type'], DRIVER_TYPES, true)) $f['type'] = '';
if ($f['state'] !== '' && !in_array($f['state'], NIGERIA_STATES, true)) $f['state'] = '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per = 20;

$me = null;
if (driver_logged_in() && $conn) {
    $r = @mysqli_query($conn, 'SELECT * FROM drivers WHERE id=' . (int)$_SESSION['driver_id']);
    $me = $r ? mysqli_fetch_assoc($r) : null;
}
$feed = jobs_feed($conn, $f, $me, $per, ($page - 1) * $per);
$jobs = $feed['jobs'];
$total = $feed['total'];

$who = $f['type'] !== '' ? $f['type'] : 'Driver & Rider';
$where = $f['state'] !== '' ? sh_state_name($f['state']) : 'Nigeria';
$page_title = $who . ' Jobs in ' . $where;
$page_desc = 'Latest ' . strtolower($who) . ' jobs in ' . $where . ': company, pay and how to apply. New jobs added daily on SpringHire, free for drivers.';
$active_filters = count(array_filter([$f['q'], $f['employment'], $f['pay'], $f['days'], $landing_jobs ? '' : $f['type'], $landing_jobs ? '' : $f['state']]));

require_once __DIR__ . '/includes/header.php';
$qs = function (array $over) use ($f, $page) {
    $p = array_filter(array_merge(['q' => $f['q'], 'type' => $f['type'], 'state' => $f['state'], 'employment' => $f['employment'], 'pay' => $f['pay'] ?: '', 'days' => $f['days'] ?: '', 'page' => $page], $over));
    return '/jobs?' . http_build_query($p);
};
?>
<section class="section" style="padding-top:32px" data-push-prompt="jobs" data-push-types="<?php echo sanitize($f['type']); ?>" data-push-states="<?php echo sanitize($f['state']); ?>">
  <div class="container">
    <div class="section-head" style="margin-bottom:22px">
      <span class="kicker"><i class="fa-solid fa-briefcase"></i> <?php echo number_format($total); ?> open job<?php echo $total === 1 ? '' : 's'; ?></span>
      <h1 style="font-size:clamp(26px,4vw,38px)"><?php echo sanitize($page_title); ?></h1>
      <p>Driving and riding jobs only: dispatch, company, executive, truck, ride-hailing and more. Free for drivers. New jobs added every day.</p>
    </div>

    <form method="GET" action="/jobs" class="form-card jobs-filter" style="padding:14px;margin-bottom:16px">
      <div style="display:flex;gap:8px">
        <input class="input" name="q" value="<?php echo sanitize($f['q']); ?>" placeholder="Search jobs, e.g. dispatch, Lekki" style="flex:1">
        <button class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i><span class="hide-sm"> Search</span></button>
        <button type="button" class="btn btn-white jobs-more-toggle" onclick="this.closest('form').classList.toggle('open')"><i class="fa-solid fa-sliders"></i><?php echo $active_filters ? ' ' . $active_filters : ''; ?></button>
      </div>
      <div class="jobs-more" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;margin-top:10px">
        <div><label style="font-size:12px;font-weight:600">Driver type</label>
          <select class="input" name="type"><option value="">All types</option><?php foreach (DRIVER_TYPES as $t): ?><option <?php echo $f['type'] === $t ? 'selected' : ''; ?>><?php echo sanitize($t); ?></option><?php endforeach; ?></select></div>
        <div><label style="font-size:12px;font-weight:600">State</label>
          <select class="input" name="state"><option value="">All of Nigeria</option><?php foreach (NIGERIA_STATES as $s): ?><option value="<?php echo sanitize($s); ?>" <?php echo $f['state'] === $s ? 'selected' : ''; ?>><?php echo sanitize(sh_state_name($s)); ?></option><?php endforeach; ?></select></div>
        <div><label style="font-size:12px;font-weight:600">Job type</label>
          <select class="input" name="employment"><option value="">Any</option><?php foreach (JOB_EMPLOYMENT_TYPES as $t): ?><option <?php echo $f['employment'] === $t ? 'selected' : ''; ?>><?php echo sanitize($t); ?></option><?php endforeach; ?></select></div>
        <div><label style="font-size:12px;font-weight:600">Posted</label>
          <select class="input" name="days"><option value="">Any time</option><?php foreach ([1 => 'Last 24 hours', 3 => 'Last 3 days', 7 => 'Last 7 days'] as $d => $l): ?><option value="<?php echo $d; ?>" <?php echo $f['days'] === $d ? 'selected' : ''; ?>><?php echo $l; ?></option><?php endforeach; ?></select></div>
        <?php if ($active_filters || $landing_jobs): ?><div style="align-self:end"><a class="btn btn-white btn-block" href="/jobs">Clear filters</a></div><?php endif; ?>
      </div>
    </form>

    <?php if (!$me && !employer_logged_in()): ?>
      <div class="alert alert-info" style="margin-bottom:16px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
        <span style="flex:1;min-width:220px"><i class="fa-solid fa-bell"></i> <strong>Get job alerts on your phone.</strong> Create a free driver account and we'll alert you when jobs near you are posted.</span>
        <a href="/register" class="btn btn-primary btn-sm">Join free</a>
      </div>
    <?php elseif (employer_logged_in()): ?>
      <div class="alert alert-info" style="margin-bottom:16px"><i class="fa-solid fa-bullhorn"></i> Hiring? <a href="/employer-post-job.php" style="font-weight:700">Post a job for free</a> and matching drivers get an alert.</div>
    <?php endif; ?>

    <?php if (!$jobs): ?>
      <div class="dcard"><div class="dempty"><i class="fa-solid fa-briefcase"></i>No jobs match right now. New driver jobs are added every day.
        <div style="margin-top:12px;display:flex;gap:8px;justify-content:center;flex-wrap:wrap"><a class="btn btn-dark btn-sm" href="/jobs">See all jobs</a><a class="btn btn-white btn-sm" href="/register">Get job alerts</a></div></div></div>
    <?php else: ?>
      <div class="jobs-list">
        <?php foreach ($jobs as $ji => $j): $pay = job_pay_label($j); if ($ji > 0 && $ji % 4 === 0) sh_promo(intdiv($ji, 4) - 1 + ($page ?? 1)); ?>
          <a class="job-card" href="<?php echo sanitize(job_url($j)); ?>">
            <div class="job-card-top">
              <div class="dash-avatar" style="width:44px;height:44px"><i class="fa-solid <?php echo stripos($j['driver_type'], 'rider') !== false || stripos($j['title'], 'rider') !== false ? 'fa-motorcycle' : 'fa-car-side'; ?>"></i></div>
              <div style="flex:1;min-width:0">
                <h3><?php echo sanitize($j['title']); ?></h3>
                <div class="job-meta"><?php echo sanitize($j['company'] ?: 'Employer'); ?> · <i class="fa-solid fa-location-dot"></i> <?php echo sanitize(job_location_label($j)); ?></div>
              </div>
              <?php if ($j['origin'] === 'native'): ?><span class="badge badge-low" title="Posted on SpringHire">SpringHire</span><?php endif; ?>
            </div>
            <div class="job-tags">
              <?php if ($pay): ?><span class="job-tag pay"><?php echo sanitize($pay); ?></span><?php endif; ?>
              <?php if ($j['driver_type']): ?><span class="job-tag"><?php echo sanitize($j['driver_type']); ?></span><?php endif; ?>
              <span class="job-tag"><?php echo sanitize($j['employment_type']); ?></span>
              <span class="job-tag muted"><i class="fa-regular fa-clock"></i> <?php echo sanitize(job_age_label($j['published_at'])); ?></span>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
      <?php if ($total > $page * $per): ?>
        <div style="text-align:center;margin-top:18px"><a class="btn btn-dark" href="<?php echo sanitize($qs(['page' => $page + 1])); ?>">Show more jobs</a></div>
      <?php endif; ?>
    <?php endif; ?>

    <div style="margin-top:36px">
      <h2 style="font-size:18px;margin-bottom:12px">Popular job searches</h2>
      <div style="display:flex;flex-wrap:wrap;gap:8px">
        <?php foreach (SH_TOP_STATES as $st): ?><a class="badge badge-soft" style="padding:7px 12px;font-size:12px" href="/jobs/<?php echo sh_landing_slug('', $st); ?>">Driver jobs in <?php echo sanitize(sh_state_name($st)); ?></a><?php endforeach; ?>
        <?php foreach (array_slice(SH_TOP_TYPES, 0, 4) as $tp): ?><a class="badge badge-soft" style="padding:7px 12px;font-size:12px" href="/jobs/<?php echo sh_landing_slug($tp); ?>"><?php echo sanitize(sh_type_plural($tp)); ?> jobs</a><?php endforeach; ?>
      </div>
    </div>
  </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
