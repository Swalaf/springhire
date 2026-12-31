<?php
/**
 * Jobs board for driver and rider jobs (see migrations/2026-11-30-jobs.sql).
 * Jobs are posted by SpringHire employers (origin=native) or imported from other sites
 * (origin=imported, see cron/import-jobs.php). Ranking ideas come from SwiftKudi's feed.
 */

const JOB_EMPLOYMENT_TYPES = ['Full-time', 'Part-time', 'Contract', 'Remittance / Work & Pay', 'Temporary'];
const JOB_PAY_PERIODS = ['month' => 'per month', 'week' => 'per week', 'day' => 'per day', 'trip' => 'per trip'];
const JOB_IMPORTED_MAX_DAYS = 30;

function job_slugify(string $s): string {
    return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-');
}

/** URL of a job page, e.g. /jobs/dispatch-rider-wanted-lekki-42 */
function job_url(array $j): string {
    $base = job_slugify(mb_substr($j['title'] . ($j['city'] ? ' ' . $j['city'] : ''), 0, 70));
    return '/jobs/' . ($base !== '' ? $base . '-' : '') . (int)$j['id'];
}

function job_pay_label(array $j): string {
    $min = (int)($j['pay_min'] ?? 0); $max = (int)($j['pay_max'] ?? 0);
    if (!$min && !$max) return '';
    $fmt = fn($n) => '₦' . number_format($n);
    $amount = ($min && $max && $max > $min) ? $fmt($min) . ' – ' . $fmt($max) : $fmt($max ?: $min);
    return $amount . ' ' . (JOB_PAY_PERIODS[$j['pay_period'] ?? 'month'] ?? '');
}

function job_location_label(array $j): string {
    return trim(implode(', ', array_filter([$j['city'] ?? '', ($j['state'] ?? '') === 'FCT' ? 'Abuja' : ($j['state'] ?? '')])), ', ') ?: 'Nigeria';
}

function job_age_label(string $date): string {
    $h = max(0, (time() - strtotime($date)) / 3600);
    if ($h < 1) return 'Just now';
    if ($h < 24) return floor($h) . 'h ago';
    $d = floor($h / 24);
    return $d === 1.0 ? 'Yesterday' : $d . ' days ago';
}

function job_subtitle(array $j): string {
    return implode(' · ', array_filter([$j['company'] ?? '', job_location_label($j), job_pay_label($j)]));
}

/** SQL condition for jobs that may be shown publicly. */
function jobs_visible_sql(string $alias = 'j'): string {
    $a = $alias ? $alias . '.' : '';
    return "{$a}status='active' AND ({$a}expires_at IS NULL OR {$a}expires_at > NOW())"
         . " AND ({$a}origin='native' OR {$a}published_at > NOW() - INTERVAL " . JOB_IMPORTED_MAX_DAYS . " DAY)";
}

function job_get($conn, int $id): ?array {
    if (!$conn || $id <= 0) return null;
    $r = @mysqli_query($conn, "SELECT * FROM jobs WHERE id=$id LIMIT 1");
    return $r ? (mysqli_fetch_assoc($r) ?: null) : null;
}

/**
 * Score a job for the feed: SpringHire-posted jobs first, then fresh ones, then those that
 * match the driver's type and state, then jobs with stated pay.
 */
function job_score(array $j, ?array $driver = null): float {
    $hours = max(0, (time() - strtotime($j['published_at'])) / 3600);
    $s = 60 * exp(-$hours / 96);
    if ($j['origin'] === 'native') $s += 100;
    if ((int)$j['pay_min'] || (int)$j['pay_max']) $s += 8;
    if (strlen((string)$j['description']) > 120) $s += 4;
    if ($driver) {
        if ($j['driver_type'] !== '' && $j['driver_type'] === ($driver['driver_type'] ?? '')) $s += 30;
        $home = [$driver['state'] ?? '', $driver['preferred_work_state'] ?? ''];
        if ($j['state'] !== '' && in_array($j['state'], $home, true)) $s += 25;
    }
    return $s;
}

/** Avoid long runs from one source: no more than 2 in a row from the same site. */
function jobs_spread(array $jobs): array {
    $out = []; $rest = $jobs;
    while ($rest) {
        $last = array_slice($out, -2);
        $blocked = count($last) === 2 && $last[0]['source_name'] === $last[1]['source_name'] ? $last[0]['source_name'] : null;
        $pick = 0;
        if ($blocked !== null) {
            foreach ($rest as $i => $j) { if ($j['source_name'] !== $blocked) { $pick = $i; break; } }
        }
        $out[] = $rest[$pick];
        array_splice($rest, $pick, 1);
    }
    return $out;
}

/**
 * Jobs for the feed. $f: q, type, state, pay (min monthly-ish), days, employment.
 * Returns ['jobs' => [...], 'total' => n].
 */
function jobs_feed($conn, array $f = [], ?array $driver = null, int $limit = 30, int $offset = 0): array {
    if (!$conn) return ['jobs' => [], 'total' => 0];
    $where = [jobs_visible_sql('')]; $types = ''; $params = [];
    if (!empty($f['q'])) { $where[] = '(title LIKE ? OR company LIKE ? OR description LIKE ?)'; $q = '%' . $f['q'] . '%'; array_push($params, $q, $q, $q); $types .= 'sss'; }
    if (!empty($f['type'])) { $where[] = 'driver_type = ?'; $params[] = $f['type']; $types .= 's'; }
    if (!empty($f['state'])) { $where[] = 'state = ?'; $params[] = $f['state']; $types .= 's'; }
    if (!empty($f['employment'])) { $where[] = 'employment_type = ?'; $params[] = $f['employment']; $types .= 's'; }
    if (!empty($f['pay'])) { $where[] = 'GREATEST(COALESCE(pay_min,0), COALESCE(pay_max,0)) >= ?'; $params[] = (int)$f['pay']; $types .= 'i'; }
    if (!empty($f['days'])) { $where[] = 'published_at > NOW() - INTERVAL ' . (int)$f['days'] . ' DAY'; }
    $sql = 'SELECT * FROM jobs WHERE ' . implode(' AND ', $where) . ' ORDER BY published_at DESC LIMIT 400';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return ['jobs' => [], 'total' => 0];
    if ($params) mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    foreach ($rows as &$r) $r['_score'] = job_score($r, $driver);
    unset($r);
    usort($rows, fn($a, $b) => $b['_score'] <=> $a['_score']);
    $rows = jobs_spread($rows);
    return ['jobs' => array_slice($rows, $offset, $limit), 'total' => count($rows)];
}

/** Best current jobs for a driver (dashboard widget, alerts). */
function jobs_for_driver($conn, array $driver, int $n = 4): array {
    $f = [];
    $res = jobs_feed($conn, $f, $driver, 40);
    $match = array_values(array_filter($res['jobs'], function ($j) use ($driver) {
        $typeOk = $j['driver_type'] === '' || $j['driver_type'] === ($driver['driver_type'] ?? '');
        $stateOk = $j['state'] === '' || in_array($j['state'], [$driver['state'] ?? '', $driver['preferred_work_state'] ?? ''], true);
        return $typeOk && $stateOk;
    }));
    return array_slice($match ?: $res['jobs'], 0, $n);
}

/** An employer's own jobs with applicant counts. */
function employer_jobs($conn, int $eid, int $n = 20): array {
    if (!$conn || $eid <= 0) return [];
    $r = @mysqli_query($conn, "SELECT j.*, (SELECT COUNT(*) FROM job_applications a WHERE a.job_id=j.id AND a.status='new') AS new_applicants
        FROM jobs j WHERE j.employer_id=$eid AND j.origin='native' AND j.status<>'hidden' ORDER BY j.created_at DESC LIMIT " . (int)$n);
    return $r ? mysqli_fetch_all($r, MYSQLI_ASSOC) : [];
}

function driver_applied($conn, int $job_id, int $driver_id): ?array {
    if (!$conn || !$driver_id) return null;
    $r = @mysqli_query($conn, "SELECT * FROM job_applications WHERE job_id=$job_id AND driver_id=$driver_id LIMIT 1");
    return $r ? (mysqli_fetch_assoc($r) ?: null) : null;
}

function job_is_saved($conn, int $job_id, int $driver_id): bool {
    if (!$conn || !$driver_id) return false;
    $r = @mysqli_query($conn, "SELECT 1 FROM saved_jobs WHERE job_id=$job_id AND driver_id=$driver_id");
    return $r && mysqli_num_rows($r) > 0;
}

/** Called after a job is published or reopened (push alerts hook in Phase 5). */
function job_after_publish($conn, int $job_id): void {
    if (function_exists('push_alert_new_job')) push_alert_new_job($conn, $job_id);
}

/** Google JobPosting structured data for a job page. */
function job_jsonld(array $j): string {
    $data = [
        '@context' => 'https://schema.org/',
        '@type' => 'JobPosting',
        'title' => $j['title'],
        'description' => nl2br(htmlspecialchars(trim(($j['description'] ?? '') . "\n\n" . ($j['requirements'] ?? '')))),
        'datePosted' => date('c', strtotime($j['published_at'])),
        'employmentType' => in_array($j['employment_type'], ['Part-time'], true) ? 'PART_TIME' : (in_array($j['employment_type'], ['Contract', 'Temporary'], true) ? 'CONTRACTOR' : 'FULL_TIME'),
        'hiringOrganization' => ['@type' => 'Organization', 'name' => $j['company'] ?: 'Confidential employer'],
        'jobLocation' => ['@type' => 'Place', 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $j['city'] ?: ($j['state'] ?: 'Nigeria'), 'addressRegion' => $j['state'] ?: '', 'addressCountry' => 'NG']],
    ];
    if (!empty($j['expires_at'])) $data['validThrough'] = date('c', strtotime($j['expires_at']));
    if ((int)$j['pay_min'] || (int)$j['pay_max']) {
        $unit = ['month' => 'MONTH', 'week' => 'WEEK', 'day' => 'DAY', 'trip' => 'DAY'][$j['pay_period']] ?? 'MONTH';
        $val = ['@type' => 'QuantitativeValue', 'unitText' => $unit];
        if ((int)$j['pay_min']) $val['minValue'] = (int)$j['pay_min'];
        if ((int)$j['pay_max']) $val['maxValue'] = (int)$j['pay_max'];
        if (!(int)$j['pay_min']) $val['value'] = (int)$j['pay_max'];
        $data['baseSalary'] = ['@type' => 'MonetaryAmount', 'currency' => 'NGN', 'value' => $val];
    }
    if ($j['origin'] === 'native') $data['directApply'] = true;
    return '<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>';
}

/** Links to contact the employer of an imported job (WhatsApp message is prefilled). */
function job_contact_links(array $j): array {
    $links = [];
    $msg = 'Hello, I saw your job "' . $j['title'] . '" on SpringHire (springhire.ng) and I am interested.';
    if ($j['contact_whatsapp'] !== '' && function_exists('whatsapp_chat')) $links[] = ['WhatsApp', 'fa-brands fa-whatsapp', whatsapp_chat($j['contact_whatsapp'], $msg), '#25D366'];
    if ($j['contact_phone'] !== '') $links[] = ['Call ' . $j['contact_phone'], 'fa-solid fa-phone', 'tel:' . preg_replace('/[^0-9+]/', '', $j['contact_phone']), 'var(--dark)'];
    if ($j['contact_email'] !== '') $links[] = ['Email', 'fa-solid fa-envelope', 'mailto:' . $j['contact_email'] . '?subject=' . rawurlencode('Application: ' . $j['title']) . '&body=' . rawurlencode($msg), 'var(--primary)'];
    if ($j['apply_url'] !== '') $links[] = ['Apply on ' . ($j['source_name'] ?: 'original site'), 'fa-solid fa-arrow-up-right-from-square', $j['apply_url'], 'var(--gray-700)'];
    return $links;
}
