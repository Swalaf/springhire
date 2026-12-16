<?php
session_start();
if (!isset($_SESSION['admin_logged'])) {
    header('Location: login.php');
    exit;
}
require_once '../includes/config.php';
require_once '../includes/functions.php';

define('SH_TRACK_NO_RUN', true);
require_once '../includes/track.php';
date_default_timezone_set('Africa/Lagos');
if (empty($_SESSION['tx_csrf'])) { $_SESSION['tx_csrf'] = bin2hex(random_bytes(16)); }
$tx_csrf = $_SESSION['tx_csrf'];
try { sh_track_install($conn); } catch (Throwable $e) { }

function tx_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function tx_n($n) { return number_format((float)$n); }
function tx_pct($a, $b) { return ($b > 0) ? round($a / $b * 100, 1) : 0; }
function tx_rows($conn, $sql, $types = '', $params = array()) {
    try {
        $st = $conn->prepare($sql);
        if (!$st) { return array(); }
        if ($types !== '') { $st->bind_param($types, ...$params); }
        $st->execute();
        $res = $st->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : array();
        $st->close();
        return $rows;
    } catch (Throwable $e) {
        return array();
    }
}
function tx_val($conn, $sql, $types = '', $params = array(), $def = 0) {
    $r = tx_rows($conn, $sql, $types, $params);
    if (!$r) { return $def; }
    $v = array_values($r[0]);
    return ($v[0] === null) ? $def : $v[0];
}
function tx_delta_html($cur, $prev, $invert = false) {
    if ($prev == 0) { return '<span class="tx-delta tx-flat">no earlier data</span>'; }
    $d = round(($cur - $prev) / $prev * 100);
    if ($d == 0) { return '<span class="tx-delta tx-flat">no change</span>'; }
    $good = $invert ? ($d < 0) : ($d > 0);
    return '<span class="tx-delta ' . ($good ? 'tx-up' : 'tx-down') . '">' . ($d > 0 ? '&#9650; ' : '&#9660; ') . abs($d) . '% vs previous period</span>';
}
function tx_flag($cc) {
    if (!preg_match('~^[A-Z]{2}$~', (string)$cc) || !function_exists('mb_chr')) { return ''; }
    return mb_chr(0x1F1E6 + ord($cc[0]) - 65, 'UTF-8') . mb_chr(0x1F1E6 + ord($cc[1]) - 65, 'UTF-8');
}
function tx_cname($cc) {
    $m = array('NG' => 'Nigeria', 'US' => 'United States', 'GB' => 'United Kingdom', 'GH' => 'Ghana', 'ZA' => 'South Africa', 'KE' => 'Kenya', 'CA' => 'Canada', 'AE' => 'UAE', 'IN' => 'India', 'DE' => 'Germany', 'FR' => 'France', 'CN' => 'China', 'NL' => 'Netherlands', 'IE' => 'Ireland', 'CM' => 'Cameroon', 'BJ' => 'Benin', 'TG' => 'Togo', 'SN' => 'Senegal', 'EG' => 'Egypt', 'SA' => 'Saudi Arabia', 'AU' => 'Australia', 'BR' => 'Brazil', 'TR' => 'Turkey', 'SG' => 'Singapore');
    return isset($m[$cc]) ? $m[$cc] : $cc;
}
function tx_lab($r, $key, $fmt) {
    $v = isset($r[$key]) ? (string)$r[$key] : '';
    if ($fmt === 'ucfirst') { return ucfirst($v); }
    if ($fmt === 'country') { return trim(tx_flag($v) . ' ' . tx_cname($v)); }
    if ($fmt === 'source') { return ucfirst($v) . ' / ' . (isset($r['medium']) ? $r['medium'] : ''); }
    return $v;
}
function tx_list($rows, $labelKey, $fmt, $valKey, $valLabel, $extra = array()) {
    if (!$rows) { return '<div class="tx-empty">No data yet for this period.</div>'; }
    $max = 0;
    foreach ($rows as $r) { $max = max($max, (float)$r[$valKey]); }
    $h = '<div class="tx-scroll"><table class="tx-table"><thead><tr><th></th><th>' . tx_h($valLabel) . '</th>';
    foreach ($extra as $lab => $key) { $h .= '<th>' . tx_h($lab) . '</th>'; }
    $h .= '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $w = ($max > 0) ? round($r[$valKey] / $max * 100) : 0;
        $h .= '<tr><td class="tx-lab"><div class="tx-bar" style="width:' . $w . '%"></div><span>' . tx_h(tx_lab($r, $labelKey, $fmt)) . '</span></td><td class="tx-num">' . tx_n($r[$valKey]) . '</td>';
        foreach ($extra as $lab => $key) { $h .= '<td class="tx-num">' . tx_n($r[$key]) . '</td>'; }
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div>';
}
function tx_kpis($conn, $f, $t) {
    $k = array();
    $k['pv'] = (int)tx_val($conn, "SELECT COUNT(*) FROM site_visits WHERE is_bot = 0 AND visit_date BETWEEN ? AND ?", 'ss', array($f, $t));
    $k['visitors'] = (int)tx_val($conn, "SELECT COUNT(DISTINCT visitor_hash) FROM site_visits WHERE is_bot = 0 AND visit_date BETWEEN ? AND ?", 'ss', array($f, $t));
    $r = tx_rows($conn, "SELECT COUNT(*) s, COALESCE(SUM(c = 1), 0) b FROM (SELECT COUNT(*) c FROM site_visits WHERE is_bot = 0 AND visit_date BETWEEN ? AND ? GROUP BY visitor_hash, visit_date) t", 'ss', array($f, $t));
    $k['sessions'] = $r ? (int)$r[0]['s'] : 0;
    $k['bounces'] = $r ? (int)$r[0]['b'] : 0;
    $k['new'] = (int)tx_val($conn, "SELECT COUNT(*) FROM (SELECT visitor_hash FROM site_visits WHERE is_bot = 0 GROUP BY visitor_hash HAVING MIN(visit_date) BETWEEN ? AND ?) t", 'ss', array($f, $t));
    return $k;
}
function tx_http($url, $timeout = 12, $follow = true) {
    if (!function_exists('curl_init')) { return array('code' => 0, 'headers' => '', 'body' => '', 'ms' => 0, 'final' => $url); }
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => 1, CURLOPT_HEADER => 1, CURLOPT_FOLLOWLOCATION => $follow ? 1 : 0,
        CURLOPT_MAXREDIRS => 4, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_USERAGENT => 'SpringHire-SEO-Audit/1.0'
    ));
    $t0 = microtime(true);
    $out = curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    $hs = isset($info['header_size']) ? (int)$info['header_size'] : 0;
    return array(
        'code' => isset($info['http_code']) ? (int)$info['http_code'] : 0,
        'headers' => substr((string)$out, 0, $hs),
        'body' => (string)substr((string)$out, $hs),
        'ms' => (int)round((microtime(true) - $t0) * 1000),
        'final' => isset($info['url']) ? $info['url'] : $url
    );
}
function tx_seo_audit() {
    @set_time_limit(120);
    $host = preg_replace('~[^a-zA-Z0-9.\-:]~', '', (string)(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : ''));
    $base = 'https://' . $host;
    $site = array();
    $rb = tx_http($base . '/robots.txt');
    $site[] = array('robots.txt is reachable', $rb['code'] === 200, 'HTTP ' . $rb['code']);
    $site[] = array('robots.txt points to the sitemap', $rb['code'] === 200 && stripos($rb['body'], 'sitemap:') !== false, '');
    $site[] = array('robots.txt does not block the whole site', !preg_match('~^\s*Disallow:\s*/\s*$~mi', $rb['body']), '');
    $sm = tx_http($base . '/sitemap.xml');
    $urls = array();
    if ($sm['code'] === 200 && preg_match_all('~<loc>\s*([^<\s]+)\s*</loc>~i', $sm['body'], $mm)) { $urls = $mm[1]; }
    $site[] = array('sitemap.xml is reachable and lists pages', $sm['code'] === 200 && count($urls) > 0, count($urls) . ' URLs');
    $plain = tx_http('http://' . $host . '/', 8, false);
    $site[] = array('http:// redirects to https://', in_array($plain['code'], array(301, 302, 307, 308)) && stripos($plain['headers'], 'location: https://') !== false, 'HTTP ' . $plain['code']);
    $pages = array();
    $list = array($base . '/');
    foreach ($urls as $u) {
        $p = parse_url($u);
        if (!$p || empty($p['host']) || strtolower(preg_replace('~^www\.~', '', $p['host'])) !== strtolower(preg_replace('~^www\.~', '', $host))) { continue; }
        $full = $base . (isset($p['path']) ? $p['path'] : '/');
        if (!in_array($full, $list)) { $list[] = $full; }
    }
    $list = array_slice($list, 0, 14);
    libxml_use_internal_errors(true);
    $total = 0;
    foreach ($list as $u) {
        $r = tx_http($u);
        $row = array('url' => $u, 'status' => $r['code'], 'ms' => $r['ms'], 'issues' => array(), 'score' => 100);
        if ($r['code'] !== 200) {
            $row['issues'][] = 'Returned HTTP ' . $r['code'];
            $row['score'] = 40;
            $pages[] = $row;
            $total += $row['score'];
            continue;
        }
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $r['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xp = new DOMXPath($dom);
        $title = trim($xp->evaluate('string(//title)'));
        $desc = trim($xp->evaluate('string(//meta[@name="description"]/@content)'));
        $h1 = (int)$xp->query('//h1')->length;
        $canon = trim($xp->evaluate('string(//link[@rel="canonical"]/@href)'));
        $og = ((int)$xp->evaluate('count(//meta[@property="og:title"])') > 0) && ((int)$xp->evaluate('count(//meta[@property="og:image"])') > 0);
        $viewport = (int)$xp->evaluate('count(//meta[@name="viewport"])') > 0;
        $noAlt = (int)$xp->query('//img[not(@alt)]')->length;
        $robotsMeta = strtolower(trim($xp->evaluate('string(//meta[@name="robots"]/@content)')));
        $noindex = (strpos($robotsMeta, 'noindex') !== false) || (bool)preg_match('~x-robots-tag:[^\r\n]*noindex~i', $r['headers']);
        $text = trim(preg_replace('~\s+~', ' ', (string)$xp->evaluate('string(//body)')));
        $words = ($text === '') ? 0 : count(explode(' ', $text));
        $tl = function_exists('mb_strlen') ? mb_strlen($title) : strlen($title);
        $dl = function_exists('mb_strlen') ? mb_strlen($desc) : strlen($desc);
        $row['title'] = $title; $row['tl'] = $tl; $row['dl'] = $dl; $row['h1'] = $h1;
        $row['canon'] = ($canon !== ''); $row['og'] = $og; $row['noalt'] = $noAlt; $row['words'] = $words;
        $s = 100;
        if ($title === '') { $row['issues'][] = 'Missing title'; $s -= 20; }
        elseif ($tl < 30 || $tl > 65) { $row['issues'][] = 'Title length ' . $tl . ' (aim for 30-65)'; $s -= 5; }
        if ($desc === '') { $row['issues'][] = 'Missing meta description'; $s -= 15; }
        elseif ($dl < 70 || $dl > 160) { $row['issues'][] = 'Description length ' . $dl . ' (aim for 70-160)'; $s -= 5; }
        if ($h1 !== 1) { $row['issues'][] = ($h1 === 0 ? 'No H1 heading' : 'More than one H1'); $s -= 10; }
        if ($canon === '') { $row['issues'][] = 'No canonical link'; $s -= 5; }
        if (!$og) { $row['issues'][] = 'Missing Open Graph tags (social previews)'; $s -= 5; }
        if ($noAlt > 0) { $row['issues'][] = $noAlt . ' image(s) without alt text'; $s -= 5; }
        if (!$viewport) { $row['issues'][] = 'No mobile viewport tag'; $s -= 10; }
        if ($noindex) { $row['issues'][] = 'Page is set to NOINDEX'; $s -= 30; }
        if ($words < 150) { $row['issues'][] = 'Thin content (' . $words . ' words)'; $s -= 5; }
        if ($r['ms'] > 2500) { $row['issues'][] = 'Slow response (' . $r['ms'] . ' ms)'; $s -= 5; }
        $row['score'] = max(0, $s);
        $total += $row['score'];
        $pages[] = $row;
    }
    return array('site' => $site, 'pages' => $pages, 'avg' => count($pages) ? round($total / count($pages)) : 0, 'at' => date('M j, Y g:i a'));
}

/* ---------- date range ---------- */
$today = date('Y-m-d');
$preset = isset($_GET['range']) ? (string)$_GET['range'] : '30d';
$valid = array('today', 'yesterday', '7d', '30d', '90d', '12m', 'custom');
if (!in_array($preset, $valid, true)) { $preset = '30d'; }
$from = date('Y-m-d', strtotime('-29 days'));
$to = $today;
if ($preset === 'today') { $from = $today; }
elseif ($preset === 'yesterday') { $from = $to = date('Y-m-d', strtotime('-1 day')); }
elseif ($preset === '7d') { $from = date('Y-m-d', strtotime('-6 days')); }
elseif ($preset === '90d') { $from = date('Y-m-d', strtotime('-89 days')); }
elseif ($preset === '12m') { $from = date('Y-m-d', strtotime('-364 days')); }
elseif ($preset === 'custom') {
    $cf = isset($_GET['from']) ? (string)$_GET['from'] : '';
    $ct = isset($_GET['to']) ? (string)$_GET['to'] : '';
    if (preg_match('~^\d{4}-\d{2}-\d{2}$~', $cf) && preg_match('~^\d{4}-\d{2}-\d{2}$~', $ct) && $cf <= $ct) { $from = $cf; $to = $ct; }
    else { $preset = '30d'; }
}
if ((strtotime($to) - strtotime($from)) > 400 * 86400) { $from = date('Y-m-d', strtotime($to . ' -400 days')); }
$days = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;
$prevTo = date('Y-m-d', strtotime($from . ' -1 day'));
$prevFrom = date('Y-m-d', strtotime($prevTo . ' -' . ($days - 1) . ' days'));

function tx_csv_cell($v) {
    $v = (string)$v;
    if ($v !== '' && strpos('=+-@', $v[0]) !== false) { return "'" . $v; }
    return $v;
}
if (isset($_GET['export'])) {
    $erows = tx_rows($conn, "SELECT visited_at, path, is_entry, source, medium, campaign, referrer_host, device, browser, os, country, lang, is_bot, bot_name FROM site_visits WHERE visit_date BETWEEN ? AND ? ORDER BY id DESC LIMIT 100000", 'ss', array($from, $to));
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="springhire-traffic-' . $from . '_to_' . $to . '.csv"');
    $o = fopen('php://output', 'w');
    fputcsv($o, array('time', 'path', 'new_session', 'source', 'medium', 'campaign', 'referrer', 'device', 'browser', 'os', 'country', 'language', 'is_bot', 'bot'), ',', '"', '\\');
    foreach ($erows as $er) {
        $line = array();
        foreach ($er as $cell) { $line[] = tx_csv_cell($cell); }
        fputcsv($o, $line, ',', '"', '\\');
    }
    fclose($o);
    exit;
}

/* ---------- actions ---------- */
$flash = '';
$seo = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($tx_csrf, (string)(isset($_POST['csrf']) ? $_POST['csrf'] : ''))) {
        $flash = 'Security check failed. Please reload the page and try again.';
    } else {
        $act = isset($_POST['action']) ? (string)$_POST['action'] : '';
        if ($act === 'geo') {
            $on = !empty($_POST['geo']) ? '1' : '0';
            try { sh_set_setting($conn, 'geo', $on); $flash = ($on === '1') ? 'Country detection is ON. New visits will include a country.' : 'Country detection is OFF.'; }
            catch (Throwable $e) { $flash = 'Could not save the setting.'; }
        } elseif ($act === 'seo_audit') {
            $seo = tx_seo_audit();
        }
    }
}
$geoOn = (sh_get_setting($conn, 'geo', '0') === '1');

/* ---------- data ---------- */
$k = tx_kpis($conn, $from, $to);
$kp = tx_kpis($conn, $prevFrom, $prevTo);
$bounceRate = tx_pct($k['bounces'], $k['sessions']);
$bounceRatePrev = tx_pct($kp['bounces'], $kp['sessions']);
$ppsess = ($k['sessions'] > 0) ? round($k['pv'] / $k['sessions'], 2) : 0;
$ppsessPrev = ($kp['sessions'] > 0) ? round($kp['pv'] / $kp['sessions'], 2) : 0;
$returning = max(0, $k['visitors'] - $k['new']);

$daily = tx_rows($conn, "SELECT visit_date d, COUNT(*) pv, COUNT(DISTINCT visitor_hash) v FROM site_visits WHERE is_bot = 0 AND visit_date BETWEEN ? AND ? GROUP BY visit_date", 'ss', array($from, $to));
$dmap = array();
foreach ($daily as $r) { $dmap[$r['d']] = $r; }
$labels = array(); $pvs = array(); $vis = array();
for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) {
    $key = date('Y-m-d', $t);
    $labels[] = date('M j', $t);
    $pvs[] = isset($dmap[$key]) ? (int)$dmap[$key]['pv'] : 0;
    $vis[] = isset($dmap[$key]) ? (int)$dmap[$key]['v'] : 0;
}

$W = "is_bot = 0 AND visit_date BETWEEN ? AND ?";
$sources = tx_rows($conn, "SELECT source, medium, COUNT(*) sessions, COUNT(DISTINCT visitor_hash) visitors FROM site_visits WHERE $W AND is_entry = 1 GROUP BY source, medium ORDER BY visitors DESC, sessions DESC LIMIT 12", 'ss', array($from, $to));
$mediums = tx_rows($conn, "SELECT medium, COUNT(DISTINCT visitor_hash) visitors FROM site_visits WHERE $W AND is_entry = 1 GROUP BY medium ORDER BY visitors DESC", 'ss', array($from, $to));
$referrers = tx_rows($conn, "SELECT referrer_host, COUNT(*) sessions, COUNT(DISTINCT visitor_hash) visitors FROM site_visits WHERE $W AND is_entry = 1 AND referrer_host IS NOT NULL AND medium <> 'internal' GROUP BY referrer_host ORDER BY visitors DESC LIMIT 12", 'ss', array($from, $to));
$campaigns = tx_rows($conn, "SELECT campaign, source, medium, COUNT(*) sessions, COUNT(DISTINCT visitor_hash) visitors FROM site_visits WHERE $W AND is_entry = 1 AND campaign IS NOT NULL GROUP BY campaign, source, medium ORDER BY visitors DESC LIMIT 12", 'ss', array($from, $to));
$topPages = tx_rows($conn, "SELECT path, COUNT(*) pv, COUNT(DISTINCT visitor_hash) visitors FROM site_visits WHERE $W GROUP BY path ORDER BY pv DESC LIMIT 15", 'ss', array($from, $to));
$landing = tx_rows($conn, "SELECT path, COUNT(*) sessions, COUNT(DISTINCT visitor_hash) visitors FROM site_visits WHERE $W AND is_entry = 1 GROUP BY path ORDER BY sessions DESC LIMIT 10", 'ss', array($from, $to));
$devices = tx_rows($conn, "SELECT device, COUNT(DISTINCT visitor_hash) visitors FROM site_visits WHERE $W GROUP BY device ORDER BY visitors DESC", 'ss', array($from, $to));
$browsers = tx_rows($conn, "SELECT browser, COUNT(DISTINCT visitor_hash) visitors FROM site_visits WHERE $W GROUP BY browser ORDER BY visitors DESC LIMIT 8", 'ss', array($from, $to));
$oses = tx_rows($conn, "SELECT os, COUNT(DISTINCT visitor_hash) visitors FROM site_visits WHERE $W GROUP BY os ORDER BY visitors DESC LIMIT 8", 'ss', array($from, $to));
$countries = tx_rows($conn, "SELECT country, COUNT(*) sessions, COUNT(DISTINCT visitor_hash) visitors FROM site_visits WHERE $W AND country IS NOT NULL AND is_entry = 1 GROUP BY country ORDER BY visitors DESC LIMIT 10", 'ss', array($from, $to));
$hourRows = tx_rows($conn, "SELECT HOUR(visited_at) h, COUNT(*) c FROM site_visits WHERE $W GROUP BY h", 'ss', array($from, $to));
$hours = array_fill(0, 24, 0);
foreach ($hourRows as $r) { $hours[(int)$r['h']] = (int)$r['c']; }
$engines = tx_rows($conn, "SELECT source, COUNT(*) sessions, COUNT(DISTINCT visitor_hash) visitors FROM site_visits WHERE $W AND is_entry = 1 AND medium = 'organic' GROUP BY source ORDER BY visitors DESC LIMIT 8", 'ss', array($from, $to));
$organicLanding = tx_rows($conn, "SELECT path, COUNT(*) sessions, COUNT(DISTINCT visitor_hash) visitors FROM site_visits WHERE $W AND is_entry = 1 AND medium = 'organic' GROUP BY path ORDER BY sessions DESC LIMIT 10", 'ss', array($from, $to));
$organicVisitors = (int)tx_val($conn, "SELECT COUNT(DISTINCT visitor_hash) FROM site_visits WHERE $W AND is_entry = 1 AND medium = 'organic'", 'ss', array($from, $to));
$bots = tx_rows($conn, "SELECT bot_name, COUNT(*) hits, COUNT(DISTINCT path) pages, MAX(visited_at) last_seen FROM site_visits WHERE is_bot = 1 AND visit_date BETWEEN ? AND ? GROUP BY bot_name ORDER BY hits DESC LIMIT 12", 'ss', array($from, $to));
$googlebotHits = 0;
foreach ($bots as $b) { if ($b['bot_name'] === 'Googlebot') { $googlebotHits = (int)$b['hits']; } }

$fpaths = array('/' => 'Home', '/find-drivers' => 'Find drivers', '/register' => 'Driver sign-up page', '/employer-register' => 'Employer sign-up page', '/login' => 'Employer login page', '/driver-login' => 'Driver login page', '/contact' => 'Contact page');
$frows = tx_rows($conn, "SELECT path, COUNT(DISTINCT visitor_hash) v FROM site_visits WHERE $W AND path IN ('/', '/find-drivers', '/register', '/employer-register', '/login', '/driver-login', '/contact') GROUP BY path", 'ss', array($from, $to));
$fmap = array();
foreach ($frows as $r) { $fmap[$r['path']] = (int)$r['v']; }

$signups = array('drivers' => null, 'employers' => null);
foreach (array('drivers', 'employers') as $tb) {
    try {
        $hasT = $conn->query("SHOW TABLES LIKE '" . $tb . "'");
        $hasC = $hasT && $hasT->num_rows > 0 ? $conn->query("SHOW COLUMNS FROM " . $tb . " LIKE 'created_at'") : false;
        if ($hasC && $hasC->num_rows > 0) {
            $signups[$tb] = (int)tx_val($conn, "SELECT COUNT(*) FROM " . $tb . " WHERE DATE(created_at) BETWEEN ? AND ?", 'ss', array($from, $to));
        }
    } catch (Throwable $e) { }
}
$signupTotal = (int)$signups['drivers'] + (int)$signups['employers'];

$m5 = date('Y-m-d H:i:s', time() - 300);
$m30 = date('Y-m-d H:i:s', time() - 1800);
$live5 = (int)tx_val($conn, "SELECT COUNT(DISTINCT visitor_hash) FROM site_visits WHERE is_bot = 0 AND visited_at >= ?", 's', array($m5));
$live30 = (int)tx_val($conn, "SELECT COUNT(DISTINCT visitor_hash) FROM site_visits WHERE is_bot = 0 AND visited_at >= ?", 's', array($m30));
$recent = tx_rows($conn, "SELECT visited_at, path, source, medium, device, country FROM site_visits WHERE is_bot = 0 ORDER BY id DESC LIMIT 8");
$totalRows = (int)tx_val($conn, "SELECT COUNT(*) FROM site_visits");
$sinceDate = tx_val($conn, "SELECT MIN(visit_date) FROM site_visits", '', array(), '');
$lastHit = tx_val($conn, "SELECT MAX(visited_at) FROM site_visits", '', array(), '');

$insights = array();
if ($k['visitors'] === 0) {
    $insights[] = 'No visitors recorded in this period yet. Your own visits as admin are never counted.';
} else {
    if ($sources) { $insights[] = 'Top traffic source: <b>' . tx_h(ucfirst($sources[0]['source'])) . '</b> (' . tx_h($sources[0]['medium']) . ') with ' . tx_n($sources[0]['visitors']) . ' visitors.'; }
    $mob = 0; $dt = 0;
    foreach ($devices as $d) { $dt += (int)$d['visitors']; if ($d['device'] === 'mobile') { $mob = (int)$d['visitors']; } }
    if ($dt > 0) { $insights[] = round($mob / $dt * 100) . '% of visitors use a phone, so mobile speed and layout matter most.'; }
    if ($k['sessions'] >= 20 && $bounceRate > 70) { $insights[] = 'Bounce rate is ' . $bounceRate . '%: many visitors leave after one page. Check the landing pages below.'; }
    $orgShare = tx_pct($organicVisitors, $k['visitors']);
    if ($orgShare < 10) { $insights[] = 'Only ' . $orgShare . '% of visitors come from search engines. Run the SEO audit and make sure Google can crawl the site.'; }
    else { $insights[] = $orgShare . '% of visitors come from search engines.'; }
    if ($kp['visitors'] > 0) {
        $dv = round(($k['visitors'] - $kp['visitors']) / $kp['visitors'] * 100);
        $insights[] = 'Visitors are ' . ($dv >= 0 ? 'up ' : 'down ') . abs($dv) . '% compared with the previous ' . $days . ' days.';
    }
    if ($k['visitors'] >= 30 && $signupTotal === 0 && $signups['drivers'] !== null) { $insights[] = 'There are visitors but no new sign-ups in this period. Review the sign-up pages in the funnel.'; }
}
if ($googlebotHits === 0) { $insights[] = 'Googlebot has not been seen crawling in this period. Check Search Console and the host bot-protection setting.'; }
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Traffic &amp; SEO - SpringHire Admin</title>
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
.kpi-card{background:white;border:1px solid var(--gray-100);border-radius:12px;padding:18px;display:flex;gap:14px;align-items:center}
.kpi-icon{width:44px;height:44px;border-radius:12px;display:grid;place-items:center;flex-shrink:0;font-size:18px}
.kpi-val{font-size:24px;font-weight:800;line-height:1}
.kpi-label{font-size:11px;color:var(--gray-500);text-transform:uppercase;letter-spacing:.08em;margin-top:2px}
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
      <a href="jobs.php"><i class="fa-solid fa-briefcase"></i> Jobs</a>
      <a href="messages.php"><i class="fa-solid fa-envelope"></i> Messages</a>
      <a href="traffic.php" class="active"><i class="fa-solid fa-chart-line"></i> Traffic</a>
<a href="audit-log.php"><i class="fa-solid fa-clipboard-list"></i> Audit Log</a>
      <a href="system-health.php"><i class="fa-solid fa-heart-pulse"></i> System Health</a>
      <a href="settings.php"><i class="fa-solid fa-sliders"></i> Settings</a>
      <a href="backup.php"><i class="fa-solid fa-database"></i> Backup</a>
      <a href="view-website.php"><i class="fa-solid fa-eye"></i> View Website As</a>
      <a href="../index.php" target="_blank"><i class="fa-solid fa-globe"></i> View Website</a>
      <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </nav>
  </aside>
  <main class="admin-main">

<div class="tx">
<style>
.tx{--tx-bg:#fff;--tx-bd:#e5e7eb;--tx-mut:#6b7280;--tx-pri:#2563eb;--tx-ok:#16a34a;--tx-bad:#dc2626;--tx-warn:#d97706;color:inherit}
.tx h1{font-size:1.5rem;margin:0 0 4px}
.tx h2{font-size:1rem;margin:0 0 10px}
.tx-sub{color:var(--tx-mut);margin:0;font-size:.875rem}
.tx-head{display:flex;flex-wrap:wrap;gap:14px;justify-content:space-between;align-items:flex-start;margin-bottom:18px}
.tx-range{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.tx-range select,.tx-range input[type=date]{padding:8px 10px;border:1px solid var(--tx-bd);border-radius:10px;background:#fff;font:inherit}
.tx-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:10px;border:1px solid var(--tx-bd);background:#fff;color:inherit;text-decoration:none;font:inherit;font-size:.875rem;cursor:pointer}
.tx-btn.pri{background:var(--tx-pri);border-color:var(--tx-pri);color:#fff}
.tx-grid{display:grid;gap:14px;margin-bottom:14px}
.tx-kpis{grid-template-columns:repeat(auto-fit,minmax(170px,1fr))}
.tx-2{grid-template-columns:repeat(auto-fit,minmax(320px,1fr))}
.tx-card{background:var(--tx-bg);border:1px solid var(--tx-bd);border-radius:14px;padding:16px;min-width:0}
.tx-kpi .lab{color:var(--tx-mut);font-size:.8rem}
.tx-kpi .val{font-size:1.7rem;font-weight:700;line-height:1.2;margin:4px 0}
.tx-delta{font-size:.75rem}.tx-up{color:var(--tx-ok)}.tx-down{color:var(--tx-bad)}.tx-flat{color:var(--tx-mut)}
.tx-table{width:100%;border-collapse:collapse;font-size:.85rem}
.tx-table th{text-align:right;color:var(--tx-mut);font-weight:500;padding:4px 8px;font-size:.75rem}
.tx-table th:first-child{text-align:left}
.tx-table td{padding:6px 8px;border-top:1px solid #f1f5f9;vertical-align:top}
.tx-num{text-align:right;white-space:nowrap}
.tx-lab{position:relative;max-width:260px;overflow:hidden}
.tx-lab span{position:relative;z-index:1;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.tx-bar{position:absolute;left:0;top:3px;bottom:3px;background:rgba(37,99,235,.10);border-radius:6px}
.tx-empty{color:var(--tx-mut);font-size:.85rem;padding:10px 0}
.tx-chart{position:relative;height:280px}
.tx-chart.sm{height:220px}
.tx-ins{margin:0;padding-left:18px;font-size:.9rem;line-height:1.7}
.tx-ok{color:var(--tx-ok)}.tx-bad{color:var(--tx-bad)}.tx-warn{color:var(--tx-warn)}
.tx-flash{padding:10px 14px;border-radius:10px;background:#eff6ff;border:1px solid #bfdbfe;margin-bottom:14px;font-size:.9rem}
.tx-live{display:inline-block;width:9px;height:9px;border-radius:50%;background:var(--tx-ok);margin-right:6px;animation:txp 1.6s infinite}
@keyframes txp{50%{opacity:.35}}
.tx-scroll{overflow-x:auto}
.tx-sec{font-size:1.05rem;font-weight:700;margin:26px 0 10px}
.tx-note{color:var(--tx-mut);font-size:.8rem;margin:8px 0 0}
.tx-checks{list-style:none;margin:0;padding:0;font-size:.9rem;line-height:1.9}
.tx-score{font-weight:700}
.tx-iss{color:var(--tx-mut);font-size:.78rem}
</style>

<?php if ($flash !== ''): ?><div class="tx-flash"><?= tx_h($flash) ?></div><?php endif; ?>

<div class="tx-head">
  <div>
    <h1>Traffic &amp; SEO</h1>
    <p class="tx-sub"><?= tx_n($totalRows) ?> hits tracked<?= $sinceDate ? ' since ' . tx_h(date('M j, Y', strtotime($sinceDate))) : '' ?>. Your own admin visits are not counted and visitor IP addresses are never stored.</p>
  </div>
  <form method="get" class="tx-range">
    <select name="range" onchange="document.getElementById('txCustom').style.display=(this.value==='custom')?'flex':'none';if(this.value!=='custom'){this.form.submit();}">
      <?php foreach (array('today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days', '90d' => 'Last 90 days', '12m' => 'Last 12 months', 'custom' => 'Custom range') as $rk => $rl): ?>
      <option value="<?= $rk ?>"<?= ($preset === $rk) ? ' selected' : '' ?>><?= $rl ?></option>
      <?php endforeach; ?>
    </select>
    <span id="txCustom" style="display:<?= ($preset === 'custom') ? 'flex' : 'none' ?>;gap:6px;align-items:center">
      <input type="date" name="from" value="<?= tx_h($from) ?>"><input type="date" name="to" value="<?= tx_h($to) ?>">
      <button class="tx-btn pri" type="submit">Apply</button>
    </span>
    <a class="tx-btn" href="?range=<?= urlencode($preset) ?>&amp;from=<?= urlencode($from) ?>&amp;to=<?= urlencode($to) ?>&amp;export=csv">Export CSV</a>
  </form>
</div>

<div class="tx-grid tx-kpis">
  <div class="tx-card tx-kpi"><div class="lab">Visitors</div><div class="val"><?= tx_n($k['visitors']) ?></div><?= tx_delta_html($k['visitors'], $kp['visitors']) ?></div>
  <div class="tx-card tx-kpi"><div class="lab">Page views</div><div class="val"><?= tx_n($k['pv']) ?></div><?= tx_delta_html($k['pv'], $kp['pv']) ?></div>
  <div class="tx-card tx-kpi"><div class="lab">Sessions (visits)</div><div class="val"><?= tx_n($k['sessions']) ?></div><?= tx_delta_html($k['sessions'], $kp['sessions']) ?></div>
  <div class="tx-card tx-kpi"><div class="lab">Pages per session</div><div class="val"><?= $ppsess ?></div><?= tx_delta_html($ppsess, $ppsessPrev) ?></div>
  <div class="tx-card tx-kpi"><div class="lab">Bounce rate</div><div class="val"><?= $bounceRate ?>%</div><?= tx_delta_html($bounceRate, $bounceRatePrev, true) ?></div>
  <div class="tx-card tx-kpi"><div class="lab">New visitors</div><div class="val"><?= tx_n($k['new']) ?></div><span class="tx-delta tx-flat"><?= tx_n($returning) ?> returning</span></div>
  <div class="tx-card tx-kpi"><div class="lab">New sign-ups</div><div class="val"><?= tx_n($signupTotal) ?></div><span class="tx-delta tx-flat"><?= tx_pct($signupTotal, $k['visitors']) ?>% of visitors (drivers <?= (int)$signups['drivers'] ?>, employers <?= (int)$signups['employers'] ?>)</span></div>
  <div class="tx-card tx-kpi"><div class="lab">From search engines</div><div class="val"><?= tx_n($organicVisitors) ?></div><span class="tx-delta tx-flat"><?= tx_pct($organicVisitors, $k['visitors']) ?>% of visitors</span></div>
</div>

<div class="tx-grid tx-2">
  <div class="tx-card">
    <h2>Key takeaways</h2>
    <ul class="tx-ins"><?php foreach ($insights as $i): ?><li><?= $i ?></li><?php endforeach; ?></ul>
  </div>
  <div class="tx-card">
    <h2><span class="tx-live"></span>Right now</h2>
    <p style="margin:0 0 8px"><b><?= tx_n($live5) ?></b> active in the last 5 minutes &middot; <b><?= tx_n($live30) ?></b> in the last 30 minutes</p>
    <?php if ($recent): ?>
    <div class="tx-scroll"><table class="tx-table"><thead><tr><th>Time</th><th style="text-align:left">Page</th><th style="text-align:left">Source</th><th style="text-align:left">Device</th></tr></thead><tbody>
      <?php foreach ($recent as $r): ?>
      <tr><td><?= tx_h(date('M j, g:i a', strtotime($r['visited_at']))) ?></td><td><?= tx_h($r['path']) ?></td><td><?= tx_h(ucfirst($r['source'])) ?></td><td><?= tx_h($r['device']) ?><?= $r['country'] ? ' ' . tx_h(tx_flag($r['country'])) : '' ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><div class="tx-empty">No visits recorded yet.</div><?php endif; ?>
  </div>
</div>

<div class="tx-card" style="margin-bottom:14px">
  <h2>Visitors and page views by day</h2>
  <div class="tx-chart"><canvas id="txTrend"></canvas></div>
</div>

<?php
// Driver sign-up funnel (from includes/onboarding.php events) for the selected dates.
$obRows = tx_rows($conn, "SELECT event, step, COUNT(DISTINCT visitor_id) n FROM onboarding_events WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY event, step", 'ss', array($from, $to));
$ob = array();
foreach ((array)$obRows as $r) { $ob[$r['event'] . ':' . $r['step']] = (int)$r['n']; }
$obFunnel = array(
  'Opened driver sign-up' => $ob['signup_view:0'] ?? 0,
  'Created account' => $ob['account_created:0'] ?? 0,
  'Saved step 1 (personal)' => $ob['step_saved:1'] ?? 0,
  'Saved step 2 (location & NIN)' => $ob['step_saved:2'] ?? 0,
  'Saved step 3 (documents)' => $ob['step_saved:3'] ?? 0,
  'Finished (assessment)' => $ob['completed:0'] ?? 0,
);
$obTop = max(1, reset($obFunnel));
$empFunnel = array(
  'Clicked Unlock without an account' => $ob['emp_unlock_click:0'] ?? 0,
  'Opened employer sign-up' => $ob['emp_signup_view:0'] ?? 0,
  'Created employer account' => $ob['emp_created:0'] ?? 0,
  'Contacts unlocked' => (int)tx_val($conn, "SELECT COUNT(*) FROM contact_unlocks WHERE payment_status IN ('paid','unlocked') AND DATE(created_at) BETWEEN ? AND ?", 'ss', array($from, $to)),
);
$empTop = max(1, max($empFunnel));
$obUnfinished = tx_rows($conn, "SELECT id, full_name, phone, onboarding_step, created_at FROM drivers WHERE onboarding_step > 0 ORDER BY created_at DESC LIMIT 15", '', array());
?>
<div class="tx-sec">Driver sign-up funnel</div>
<div class="tx-grid2" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px;margin-bottom:14px">
  <div class="tx-card">
    <h2>Where drivers stop</h2>
    <?php foreach ($obFunnel as $label => $n): $w = round($n / $obTop * 100); ?>
      <div style="margin:8px 0">
        <div style="display:flex;justify-content:space-between;font-size:13px"><span><?= htmlspecialchars($label) ?></span><strong><?= tx_n($n) ?></strong></div>
        <div style="height:8px;background:rgba(127,127,127,.15);border-radius:4px;overflow:hidden"><div style="height:100%;width:<?= $w ?>%;background:#4f46e5"></div></div>
      </div>
    <?php endforeach; ?>
    <p style="font-size:12px;opacity:.7;margin-top:10px">Counted from 28 Nov 2026, when step tracking started. Each person counts once per step.</p>
  </div>
  <div class="tx-card">
    <h2>Employers</h2>
    <?php foreach ($empFunnel as $label => $n): $w = round($n / $empTop * 100); ?>
      <div style="margin:8px 0">
        <div style="display:flex;justify-content:space-between;font-size:13px"><span><?= htmlspecialchars($label) ?></span><strong><?= tx_n($n) ?></strong></div>
        <div style="height:8px;background:rgba(127,127,127,.15);border-radius:4px;overflow:hidden"><div style="height:100%;width:<?= $w ?>%;background:#0e9f6e"></div></div>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="tx-card">
    <h2>Unfinished sign-ups to follow up</h2>
    <?php if (!$obUnfinished): ?><div class="tx-empty">None right now.</div><?php else: ?>
    <table style="width:100%;font-size:13px;border-collapse:collapse">
      <tr style="text-align:left;opacity:.7"><th>Driver</th><th>Phone</th><th>Stopped at</th><th>Joined</th></tr>
      <?php foreach ($obUnfinished as $u): $wa = preg_replace('/\D/', '', (string)$u['phone']); if (strpos($wa, '0') === 0) $wa = '234' . substr($wa, 1); ?>
      <tr style="border-top:1px solid rgba(127,127,127,.15)">
        <td><a href="drivers.php?view=<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['full_name']) ?></a></td>
        <td><a href="https://wa.me/<?= htmlspecialchars($wa) ?>" target="_blank" rel="noopener"><?= htmlspecialchars($u['phone']) ?></a></td>
        <td>Step <?= (int)$u['onboarding_step'] ?> of 4</td>
        <td><?= htmlspecialchars(date('j M', strtotime($u['created_at']))) ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
  </div>
</div>

<div class="tx-sec">Where visitors come from</div>
<div class="tx-grid tx-2">
  <div class="tx-card"><h2>Top sources</h2><?= tx_list($sources, 'source', 'source', 'visitors', 'Visitors', array('Sessions' => 'sessions')) ?></div>
  <div class="tx-card"><h2>Channels</h2><?php if ($mediums): ?><div class="tx-chart sm"><canvas id="txMedium"></canvas></div><?php else: ?><div class="tx-empty">No data yet for this period.</div><?php endif; ?></div>
  <div class="tx-card"><h2>Referring websites</h2><?= tx_list($referrers, 'referrer_host', 'plain', 'visitors', 'Visitors', array('Sessions' => 'sessions')) ?></div>
  <div class="tx-card"><h2>Campaigns (UTM links)</h2><?= tx_list($campaigns, 'campaign', 'plain', 'visitors', 'Visitors', array('Sessions' => 'sessions')) ?><p class="tx-note">Add <code>?utm_source=whatsapp&amp;utm_medium=social&amp;utm_campaign=launch</code> to links you share to see them here.</p></div>
</div>

<div class="tx-sec">What visitors do</div>
<div class="tx-grid tx-2">
  <div class="tx-card"><h2>Most viewed pages</h2><?= tx_list($topPages, 'path', 'plain', 'pv', 'Views', array('Visitors' => 'visitors')) ?></div>
  <div class="tx-card"><h2>Landing pages (where visits start)</h2><?= tx_list($landing, 'path', 'plain', 'sessions', 'Sessions', array('Visitors' => 'visitors')) ?></div>
  <div class="tx-card">
    <h2>Sign-up funnel (visitors who viewed each page)</h2>
    <?php $fr = array(); foreach ($fpaths as $fp => $fl) { $fr[] = array('label' => $fl, 'v' => isset($fmap[$fp]) ? $fmap[$fp] : 0); } ?>
    <?= tx_list($fr, 'label', 'plain', 'v', 'Visitors') ?>
    <p class="tx-note">New sign-ups in this period: drivers <b><?= $signups['drivers'] === null ? 'n/a' : (int)$signups['drivers'] ?></b>, employers <b><?= $signups['employers'] === null ? 'n/a' : (int)$signups['employers'] ?></b>.</p>
  </div>
  <div class="tx-card"><h2>Busiest hours of the day (Lagos time)</h2><div class="tx-chart sm"><canvas id="txHours"></canvas></div></div>
</div>

<div class="tx-sec">Who your visitors are</div>
<div class="tx-grid tx-2">
  <div class="tx-card"><h2>Devices</h2><?= tx_list($devices, 'device', 'ucfirst', 'visitors', 'Visitors') ?></div>
  <div class="tx-card"><h2>Browsers</h2><?= tx_list($browsers, 'browser', 'plain', 'visitors', 'Visitors') ?></div>
  <div class="tx-card"><h2>Operating systems</h2><?= tx_list($oses, 'os', 'plain', 'visitors', 'Visitors') ?></div>
  <div class="tx-card">
    <h2>Countries</h2>
    <?php if ($geoOn): ?><?= tx_list($countries, 'country', 'country', 'visitors', 'Visitors', array('Sessions' => 'sessions')) ?>
    <?php else: ?><div class="tx-empty">Country detection is off. Turn it on below to see where visitors are.</div><?php endif; ?>
    <form method="post" style="margin-top:10px">
      <input type="hidden" name="csrf" value="<?= tx_h($tx_csrf) ?>"><input type="hidden" name="action" value="geo">
      <label style="font-size:.85rem"><input type="checkbox" name="geo" value="1"<?= $geoOn ? ' checked' : '' ?>> Detect visitor country</label>
      <button class="tx-btn" type="submit" style="margin-left:8px">Save</button>
      <p class="tx-note">When on, a visitor's IP address is sent once per visit to the free country.is service to look up the country, and is not stored. Mention this in your privacy policy.</p>
    </form>
  </div>
</div>

<div class="tx-sec">Search engines and SEO</div>
<div class="tx-grid tx-2">
  <div class="tx-card"><h2>Search engines sending visitors</h2><?= tx_list($engines, 'source', 'ucfirst', 'visitors', 'Visitors', array('Sessions' => 'sessions')) ?></div>
  <div class="tx-card"><h2>Pages people find through search</h2><?= tx_list($organicLanding, 'path', 'plain', 'sessions', 'Sessions', array('Visitors' => 'visitors')) ?></div>
  <div class="tx-card">
    <h2>Crawlers and bots</h2>
    <?php if ($bots): ?>
    <div class="tx-scroll"><table class="tx-table"><thead><tr><th style="text-align:left">Bot</th><th>Hits</th><th>Pages</th><th>Last seen</th></tr></thead><tbody>
      <?php foreach ($bots as $b): ?>
      <tr><td><?= tx_h($b['bot_name']) ?></td><td class="tx-num"><?= tx_n($b['hits']) ?></td><td class="tx-num"><?= tx_n($b['pages']) ?></td><td class="tx-num"><?= tx_h(date('M j, g:i a', strtotime($b['last_seen']))) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><div class="tx-empty">No crawler visits recorded in this period.</div><?php endif; ?>
    <p class="tx-note">Googlebot and Bingbot visits show that search engines are reading your pages. Bots are never counted as visitors.</p>
  </div>
  <div class="tx-card">
    <h2>Keywords, impressions and search position</h2>
    <p style="font-size:.9rem;margin:0 0 10px">Google only shares search keywords, impressions and rankings through its own tools. Open them here:</p>
    <p style="margin:0"><a class="tx-btn pri" href="https://search.google.com/search-console?resource_id=https%3A%2F%2F<?= urlencode(preg_replace('~[^a-zA-Z0-9.\-]~', '', (string)$_SERVER['HTTP_HOST'])) ?>%2F" target="_blank" rel="noopener">Search Console</a>
    <a class="tx-btn" href="https://analytics.google.com/analytics/web/" target="_blank" rel="noopener">Google Analytics</a></p>
  </div>
</div>

<div class="tx-card" style="margin-top:4px">
  <h2>On-page SEO audit</h2>
  <p style="font-size:.9rem;margin:0 0 10px">Checks your public pages for titles, descriptions, headings, social tags, image alt text, mobile setup and indexing problems. It takes up to a minute.</p>
  <form method="post"><input type="hidden" name="csrf" value="<?= tx_h($tx_csrf) ?>"><input type="hidden" name="action" value="seo_audit"><button class="tx-btn pri" type="submit">Run SEO audit</button></form>
  <?php if ($seo): ?>
    <p class="tx-note">Completed <?= tx_h($seo['at']) ?>. Average page score: <b class="tx-score <?= $seo['avg'] >= 80 ? 'tx-ok' : ($seo['avg'] >= 60 ? 'tx-warn' : 'tx-bad') ?>"><?= (int)$seo['avg'] ?>/100</b></p>
    <ul class="tx-checks">
      <?php foreach ($seo['site'] as $c): ?><li><?= $c[1] ? '<span class="tx-ok">&#10004;</span>' : '<span class="tx-bad">&#10008;</span>' ?> <?= tx_h($c[0]) ?><?= $c[2] !== '' ? ' <span class="tx-iss">(' . tx_h($c[2]) . ')</span>' : '' ?></li><?php endforeach; ?>
    </ul>
    <div class="tx-scroll" style="margin-top:12px"><table class="tx-table"><thead><tr><th style="text-align:left">Page</th><th>Score</th><th>Speed</th><th style="text-align:left">Issues</th></tr></thead><tbody>
      <?php foreach ($seo['pages'] as $p): ?>
      <tr>
        <td style="max-width:240px;word-break:break-all"><?= tx_h(parse_url($p['url'], PHP_URL_PATH) ?: '/') ?></td>
        <td class="tx-num tx-score <?= $p['score'] >= 80 ? 'tx-ok' : ($p['score'] >= 60 ? 'tx-warn' : 'tx-bad') ?>"><?= (int)$p['score'] ?></td>
        <td class="tx-num"><?= (int)$p['ms'] ?> ms</td>
        <td class="tx-iss"><?= $p['issues'] ? tx_h(implode('; ', $p['issues'])) : '<span class="tx-ok">No issues found</span>' ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>

<p class="tx-note" style="margin-top:18px">Tracking is built into the site itself, so it works without cookies and is not blocked by ad blockers. Visitors who send a Do Not Track or Global Privacy Control signal are not counted. Data older than 18 months is deleted automatically.</p>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
(function () {
  if (typeof Chart === 'undefined') { return; }
  var jsonFlags = 0;
  var labels = <?= json_encode($labels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var pvs = <?= json_encode($pvs) ?>;
  var vis = <?= json_encode($vis) ?>;
  var tr = document.getElementById('txTrend');
  if (tr) {
    new Chart(tr, { type: 'line', data: { labels: labels, datasets: [
      { label: 'Visitors', data: vis, borderColor: '#2563eb', backgroundColor: 'rgba(37,99,235,.12)', fill: true, tension: .3, pointRadius: labels.length > 45 ? 0 : 3 },
      { label: 'Page views', data: pvs, borderColor: '#16a34a', backgroundColor: 'rgba(22,163,74,.0)', tension: .3, pointRadius: labels.length > 45 ? 0 : 3 }
    ] }, options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } } });
  }
  var mLabels = <?= json_encode(array_map(function ($r) { return ucfirst($r['medium']); }, $mediums), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var mData = <?= json_encode(array_map(function ($r) { return (int)$r['visitors']; }, $mediums)) ?>;
  var me = document.getElementById('txMedium');
  if (me && mData.length) {
    new Chart(me, { type: 'doughnut', data: { labels: mLabels, datasets: [{ data: mData, backgroundColor: ['#2563eb', '#16a34a', '#f59e0b', '#8b5cf6', '#ef4444', '#06b6d4', '#64748b', '#ec4899'] }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'right' } } } });
  }
  var hrs = <?= json_encode(array_values($hours)) ?>;
  var ho = document.getElementById('txHours');
  if (ho) {
    var hl = []; for (var i = 0; i < 24; i++) { hl.push((i % 12 === 0 ? 12 : i % 12) + (i < 12 ? 'am' : 'pm')); }
    new Chart(ho, { type: 'bar', data: { labels: hl, datasets: [{ label: 'Page views', data: hrs, backgroundColor: 'rgba(37,99,235,.65)', borderRadius: 4 }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } } });
  }
})();
</script>

  </main>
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
