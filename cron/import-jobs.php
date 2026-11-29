<?php
/**
 * Cron: import driver & rider jobs from other job sites. Runs every 3 hours from
 * /etc/cron.d/springhire as app-springhire (DB settings come from that file's environment).
 *   php cron/import-jobs.php            all enabled sources
 *   php cron/import-jobs.php MyJobMag   one source
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['HTTP_HOST'] = 'springhire.ng';
$_SERVER['HTTPS'] = 'on';
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/jobs.php';
require_once __DIR__ . '/../includes/job-import.php';

$lock = fopen(sys_get_temp_dir() . '/springhire-import-jobs.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { echo date('c') . " another import is running\n"; exit; }
if (!$conn) { fwrite(STDERR, date('c') . " no database connection\n"); exit(1); }

$only = $argv[1] ?? '';
foreach (JOB_SOURCES as $name => $src) {
    if (!$src['enabled'] || ($only !== '' && strcasecmp($only, $name) !== 0)) continue;
    @mysqli_query($conn, "INSERT INTO job_import_runs (source) VALUES ('" . mysqli_real_escape_string($conn, $name) . "')");
    $runId = (int)mysqli_insert_id($conn);
    try {
        $r = ji_import_source($conn, $name, $src);
    } catch (Throwable $e) {
        $r = ['fetched' => 0, 'added' => 0, 'updated' => 0, 'skipped' => 0, 'error' => substr($e->getMessage(), 0, 400)];
    }
    $err = mysqli_real_escape_string($conn, substr($r['error'], 0, 500));
    @mysqli_query($conn, "UPDATE job_import_runs SET finished_at=NOW(), fetched={$r['fetched']}, added={$r['added']}, updated={$r['updated']}, skipped={$r['skipped']}, error='$err' WHERE id=$runId");
    echo date('c') . " $name: found {$r['fetched']}, added {$r['added']}, skipped {$r['skipped']}" . ($r['error'] ? " ({$r['error']})" : '') . "\n";
}
$gone = ji_recheck($conn);
if ($gone) echo date('c') . " marked $gone removed listings as expired\n";
