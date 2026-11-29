<?php
/**
 * Cron (every 10 minutes): push new driver jobs to people who turned on job alerts.
 * - only jobs not alerted yet and posted in the last 2 days
 * - matched by driver type and state preferences (empty = all)
 * - at most PUSH_DAILY_CAP alerts per subscription per day; several jobs are bundled into one
 * - quiet between 22:00 and 06:00 Nigerian time (jobs wait for the morning)
 * - new job pages are also sent to IndexNow so search engines pick them up quickly
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['HTTP_HOST'] = 'springhire.ng'; $_SERVER['HTTPS'] = 'on'; $_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/jobs.php';
require_once __DIR__ . '/../includes/push.php';

$lock = fopen(sys_get_temp_dir() . '/springhire-job-alerts.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit;
if (!$conn) exit(1);

$hourWAT = (int)gmdate('G', time() + 3600);
if ($hourWAT >= 22 || $hourWAT < 6) exit; // quiet hours

$r = @mysqli_query($conn, 'SELECT * FROM jobs WHERE alerted_at IS NULL AND published_at > NOW() - INTERVAL 2 DAY AND ' . jobs_visible_sql('') . ' ORDER BY origin="native" DESC, published_at DESC LIMIT 100');
$jobs = $r ? mysqli_fetch_all($r, MYSQLI_ASSOC) : [];
if (!$jobs) exit;
$ids = implode(',', array_map(fn($j) => (int)$j['id'], $jobs));
@mysqli_query($conn, "UPDATE jobs SET alerted_at=NOW() WHERE id IN ($ids)");

// IndexNow for the new job pages (key file: /{key}.txt in the web root)
$key = trim((string)@file_get_contents(__DIR__ . '/../indexnow-key.txt'));
if ($key !== '') {
    $urls = array_map(fn($j) => 'https://springhire.ng' . job_url($j), $jobs);
    $ch = curl_init('https://api.indexnow.org/indexnow');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
        CURLOPT_POSTFIELDS => json_encode(['host' => 'springhire.ng', 'key' => $key, 'keyLocation' => 'https://springhire.ng/' . $key . '.txt', 'urlList' => array_values($urls)])]);
    curl_exec($ch); curl_close($ch);
}

if (!push_enabled()) { echo date('c') . ' ' . count($jobs) . " new jobs (push not configured)\n"; exit; }

$today = gmdate('Y-m-d', time() + 3600);
$sent = 0; $gone = 0;
$subs = @mysqli_query($conn, 'SELECT * FROM push_subscriptions WHERE job_alerts=1');
while ($subs && ($s = mysqli_fetch_assoc($subs))) {
    $count = $s['sent_day'] === $today ? (int)$s['sent_today'] : 0;
    if ($count >= PUSH_DAILY_CAP) continue;
    $match = array_values(array_filter($jobs, fn($j) => push_wants($s, $j)));
    if (!$match) continue;
    if (count($match) === 1) {
        $j = $match[0];
        $payload = ['title' => 'New job: ' . $j['title'], 'body' => job_subtitle($j), 'url' => job_url($j) . '?utm_source=push', 'tag' => 'sh-job-' . $j['id']];
    } else {
        $types = array_filter(explode('|', $s['driver_types'])); $states = array_filter(explode('|', $s['states']));
        $what = count($types) === 1 ? strtolower($types[0]) : 'driver';
        $where = count($states) === 1 ? ' in ' . ($states[0] === 'FCT' ? 'Abuja' : $states[0]) : '';
        $q = array_filter(['type' => count($types) === 1 ? $types[0] : '', 'state' => count($states) === 1 ? $states[0] : '', 'utm_source' => 'push']);
        $payload = ['title' => count($match) . ' new ' . $what . ' jobs' . $where, 'body' => implode(' · ', array_map(fn($j) => $j['title'], array_slice($match, 0, 3))), 'url' => '/jobs?' . http_build_query($q), 'tag' => 'sh-jobs-' . $today];
    }
    $ok = push_send($s, $payload);
    if ($ok === null) { push_forget($conn, (int)$s['id']); $gone++; continue; }
    if ($ok) {
        $sent++;
        @mysqli_query($conn, "UPDATE push_subscriptions SET sent_day='$today', sent_today=" . ($count + 1) . ', last_sent_at=NOW() WHERE id=' . (int)$s['id']);
    }
}
echo date('c') . ' ' . count($jobs) . " new jobs, $sent alerts sent" . ($gone ? ", $gone expired subscriptions removed" : '') . "\n";
