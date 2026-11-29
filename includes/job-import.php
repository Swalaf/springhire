<?php
/**
 * Import driver & rider jobs from other Nigerian job sites (run by cron/import-jobs.php).
 * Approach adapted from SwiftKudi's MyJobMagFeed / ListingContactExtractor:
 *   read the site's RSS feed → keep only driver/rider titles → read each new job's page once
 *   (a few seconds apart, robots.txt-allowed pages only) → pull company, place, pay, closing date,
 *   employer contact and apply link → upsert on (source_name, source_reference).
 * Every source can be switched off in JOB_SOURCES.
 */

const JOB_IMPORT_UA = 'SpringHireJobs/1.0 (+https://springhire.ng/privacy)';

const JOB_SOURCES = [
    'MyJobMag' => [
        'enabled' => true,
        'feeds' => ['https://www.myjobmag.com/jobsxml_by_categories.xml', 'https://www.myjobmag.com/jobsxml.xml'],
        'page_host' => 'myjobmag.com',
    ],
    'Hot Nigerian Jobs' => [
        'enabled' => true,
        'feeds' => ['https://www.hotnigerianjobs.com/feed/'],
        'page_host' => 'hotnigerianjobs.com',
    ],
    // Jobberman: its robots.txt disallows /job/ pages, so it is not imported.
];

/** Driving/riding job titles only. */
function ji_is_driver_job(string $title): bool {
    $t = ' ' . strtolower($title) . ' ';
    if (preg_match('/\b(software|device|firmware|developer|engineer(ing)?|growth|revenue|business development|screwdriver|data|analyst|marketing manager)\b/', $t)
        && !preg_match('/\b(driver mechanic|mechanic driver)\b/', $t)) return false;
    return (bool)preg_match('/\b(drivers?|riders?|dispatch(er)?|chauffeurs?|haulage|tanker|trailer|truck|okada|keke|tricycle|bike ?man|delivery (man|men|agent|agents|rider|riders|personnel|officer|boy)|logistics driver|fleet driver)\b/', $t);
}

function ji_driver_type(string $text): string {
    $t = strtolower($text);
    $map = [
        'Dispatch Rider' => '/\b(dispatch|riders?|bike|okada|delivery (man|agent|rider|boy|personnel))\b/',
        'Keke Driver' => '/\b(keke|tricycle)\b/',
        'Trailer Driver' => '/\b(trailer|articulated|tanker)\b/',
        'Truck Driver' => '/\b(truck|haulage|tipper|lorry)\b/',
        'Bus Driver' => '/\b(bus|coaster|staff bus)\b/',
        'Uber Driver' => '/\b(uber|bolt|ride[- ]?hailing|taxify|e-hailing)\b/',
        'Company Driver' => '/\b(company car|company|staff|official|pool|light vehicle)\b/',
        'Executive Driver' => '/\b(executive|chauffeur|md|ceo|vip)\b/',
        'Personal Driver' => '/\b(personal|family|private|domestic|home)\b/',
        'Van Driver' => '/\bvan\b/',
        'Pickup Driver' => '/\bpick[- ]?up\b/',
    ];
    foreach ($map as $type => $re) if (preg_match($re, $t)) return $type;
    return 'Company Driver';
}

/** Find a Nigerian state from free text ("Ikeja, Lagos", "Abuja", "Port Harcourt"...). */
function ji_state(string $text): string {
    $t = strtolower($text);
    $cities = ['abuja' => 'FCT', 'f.c.t' => 'FCT', 'port harcourt' => 'Rivers', 'ibadan' => 'Oyo', 'benin city' => 'Edo', 'warri' => 'Delta', 'asaba' => 'Delta',
        'onitsha' => 'Anambra', 'awka' => 'Anambra', 'nnewi' => 'Anambra', 'abeokuta' => 'Ogun', 'sagamu' => 'Ogun', 'ota' => 'Ogun', 'uyo' => 'Akwa Ibom', 'eket' => 'Akwa Ibom',
        'calabar' => 'Cross River', 'owerri' => 'Imo', 'aba' => 'Abia', 'umuahia' => 'Abia', 'ilorin' => 'Kwara', 'jos' => 'Plateau', 'akure' => 'Ondo', 'osogbo' => 'Osun',
        'ado ekiti' => 'Ekiti', 'lokoja' => 'Kogi', 'makurdi' => 'Benue', 'minna' => 'Niger', 'yola' => 'Adamawa', 'maiduguri' => 'Borno', 'sokoto' => 'Sokoto', 'zaria' => 'Kaduna',
        'ikeja' => 'Lagos', 'lekki' => 'Lagos', 'victoria island' => 'Lagos', 'apapa' => 'Lagos', 'ikoyi' => 'Lagos', 'surulere' => 'Lagos', 'yaba' => 'Lagos', 'ajah' => 'Lagos', 'ikorodu' => 'Lagos', 'festac' => 'Lagos', 'agege' => 'Lagos'];
    foreach (NIGERIA_STATES as $s) if ($s !== 'FCT' && preg_match('/\b' . preg_quote(strtolower($s), '/') . '\b/', $t)) return $s;
    foreach ($cities as $c => $s) if (preg_match('/\b' . preg_quote($c, '/') . '\b/', $t)) return $s;
    return '';
}

/** Pay like "N120,000 - N200,000 monthly" → [min, max, period]. */
function ji_pay(string $text): array {
    if (!preg_match('/(?:₦|N|NGN)\s?([\d,]{4,})(?:\s*(?:-|–|to)\s*(?:₦|N|NGN)?\s?([\d,]{4,}))?\s*(?:\(?\s*(?:net|gross)\s*\)?\s*)?(per\s+)?(month|monthly|week|weekly|day|daily)?/i', $text, $m)) return [null, null, 'month'];
    $a = (int)str_replace(',', '', $m[1]); $b = isset($m[2]) && $m[2] !== '' ? (int)str_replace(',', '', $m[2]) : null;
    if ($a < 5000 || $a > 5000000) return [null, null, 'month'];
    $p = strtolower($m[4] ?? '');
    $period = str_starts_with($p, 'week') ? 'week' : (str_starts_with($p, 'day') || $p === 'daily' ? 'day' : 'month');
    return [$a, ($b && $b >= $a) ? $b : null, $period];
}

/** Employer email / phone / WhatsApp from the "how to apply" text (job-site addresses removed). */
function ji_contacts(string $text, string $siteHost): array {
    $out = ['email' => '', 'phone' => '', 'whatsapp' => ''];
    if (preg_match_all('/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/', $text, $m)) {
        foreach ($m[0] as $e) { if (stripos($e, $siteHost) === false && !preg_match('/\.(png|jpg|gif)$/i', $e)) { $out['email'] = strtolower(rtrim($e, '.')); break; } }
    }
    if (preg_match('/(?:\+?234|0)[789][01]\d[\s-]?\d{3}[\s-]?\d{4}/', $text, $m)) {
        $out['phone'] = preg_replace('/[\s-]/', '', $m[0]);
        if (preg_match('/whats\s?app/i', $text)) $out['whatsapp'] = $out['phone'];
    }
    return $out;
}

function ji_plain(string $html, int $max = 0): string {
    $html = preg_replace('#<(script|style)[^>]*>.*?</\1>#is', ' ', $html);
    $html = preg_replace('#<(br|/p|/li|/h\d|/div)[^>]*>#i', "\n", $html);
    $t = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = preg_replace("/[ \t\x{00A0}]+/u", ' ', $t);
    $t = trim(preg_replace("/\n\s*\n+/", "\n", $t));
    if ($max && mb_strlen($t) > $max) $t = rtrim(mb_substr($t, 0, $max), " ,.;\n") . '…';
    return $t;
}

function ji_http(string $url, int $timeout = 25): ?string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => $timeout,
        CURLOPT_USERAGENT => JOB_IMPORT_UA, CURLOPT_ENCODING => '', CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        CURLOPT_NOPROGRESS => false, CURLOPT_PROGRESSFUNCTION => fn($c, $dt, $d) => $d > 5 * 1024 * 1024 ? 1 : 0]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ($body !== false && $code === 200) ? $body : null;
}

/** JobPosting JSON-LD facts from a job page. */
function ji_jsonld(string $html): array {
    if (!preg_match_all('#<script[^>]+application/ld\+json[^>]*>(.*?)</script>#is', $html, $blocks)) return [];
    foreach ($blocks[1] as $json) {
        $data = json_decode(html_entity_decode(trim($json)), true);
        $nodes = isset($data['@type']) ? [$data] : (array)($data['@graph'] ?? $data ?? []);
        foreach ($nodes as $n) {
            if (!is_array($n) || ($n['@type'] ?? null) !== 'JobPosting') continue;
            $place = $n['jobLocation'][0]['address'] ?? $n['jobLocation']['address'] ?? [];
            $sal = $n['baseSalary']['value'] ?? [];
            return [
                'title' => trim((string)($n['title'] ?? '')),
                'company' => trim((string)($n['hiringOrganization']['name'] ?? '')),
                'place' => trim(implode(', ', array_filter([(string)($place['addressLocality'] ?? ''), (string)($place['addressRegion'] ?? '')]))),
                'description' => (string)($n['description'] ?? ''),
                'valid_through' => (string)($n['validThrough'] ?? ''),
                'pay_min' => is_array($sal) ? (int)($sal['minValue'] ?? $sal['value'] ?? 0) : 0,
                'pay_max' => is_array($sal) ? (int)($sal['maxValue'] ?? 0) : 0,
                'employment' => strtolower(is_array($n['employmentType'] ?? null) ? ($n['employmentType'][0] ?? '') : (string)($n['employmentType'] ?? '')),
            ];
        }
    }
    return [];
}

/** Read one job page: facts, "how to apply" text, contacts, apply link. */
function ji_page(string $url, string $siteHost): ?array {
    sleep(3); // one page at a time, a few seconds apart; each job page is read once
    $html = ji_http($url);
    if ($html === null) return null;
    $facts = ji_jsonld($html);
    $text = ji_plain($html);
    $apply = '';
    foreach (['Method of Application', 'How to Apply'] as $h) {
        $p = stripos($text, $h);
        if ($p !== false) { $apply = mb_substr($text, $p + strlen($h), 900); break; }
    }
    $apply = preg_split('/Share this job|Build your CV|Report job|Career News|Similar Jobs|Subscribe/i', $apply)[0];
    // Keep mailto/tel targets that only appear in links.
    if (preg_match_all('#href="(?:mailto|tel):([^"?]+)#i', $html, $m)) $apply .= ' ' . implode(' ', $m[1]);
    $applyUrl = '';
    if (preg_match_all('#<a[^>]+href="(https?://[^"]+)"[^>]*>([^<]{0,80})</a>#i', $html, $m, PREG_SET_ORDER)) {
        foreach ($m as $a) {
            if (preg_match('/apply|click here/i', $a[2]) && stripos($a[1], $siteHost) === false) { $applyUrl = html_entity_decode($a[1]); break; }
        }
    }
    return ['facts' => $facts, 'text' => $text, 'apply_text' => trim($apply), 'contacts' => ji_contacts($apply, $siteHost), 'apply_url' => $applyUrl];
}

/** Import one source. Returns run counters. */
function ji_import_source($conn, string $name, array $src, int $maxPages = 25): array {
    $run = ['fetched' => 0, 'added' => 0, 'updated' => 0, 'skipped' => 0, 'error' => ''];
    $seen = [];
    foreach ($src['feeds'] as $feedUrl) {
        $xmlText = ji_http($feedUrl, 30);
        if ($xmlText === null || stripos($xmlText, '<!DOCTYPE') !== false || stripos($xmlText, '<!ENTITY') !== false) { $run['error'] = 'Could not read ' . $feedUrl; continue; }
        $xml = @simplexml_load_string($xmlText, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        if (!$xml || !isset($xml->channel->item)) { $run['error'] = 'Unexpected feed format: ' . $feedUrl; continue; }
        foreach ($xml->channel->item as $it) {
            $title = trim(html_entity_decode((string)$it->title, ENT_QUOTES, 'UTF-8'));
            $link = trim((string)$it->link);
            if ($title === '' || $link === '' || !ji_is_driver_job($title)) continue;
            $ref = preg_match('/[?&]id=(\d+)/', $link, $m) ? $m[1] : (preg_match('#/(\d{4,})/#', $link, $m) ? $m[1] : substr(sha1($link), 0, 20));
            if (isset($seen[$ref])) continue;
            $seen[$ref] = true;
            $run['fetched']++;

            $st = mysqli_prepare($conn, 'SELECT id FROM jobs WHERE source_name=? AND source_reference=? LIMIT 1');
            mysqli_stmt_bind_param($st, 'ss', $name, $ref); mysqli_stmt_execute($st);
            $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($st)); mysqli_stmt_close($st);
            if ($exists) { $run['skipped']++; continue; }
            if ($maxPages-- <= 0) { $run['skipped']++; continue; } // picked up next run

            $page = ji_page($link, $src['page_host']);
            if (!$page) { $run['skipped']++; continue; }
            $f = $page['facts'];

            // Feed fields first, page facts second.
            // The job page's own JobPosting data names the employer reliably; the feed's company field does not.
            $company = ($f['company'] ?? '') ?: trim((string)($it->company ?? ''));
            if ($company === '' && preg_match('/\s(?:at|-)\s+(.+)$/u', $title, $m)) $company = trim($m[1]);
            $position = trim((string)($it->position ?? '')) ?: preg_replace('/\s(?:at|-)\s+.+$/u', '', $title);
            $place = trim((string)($it->location ?? '')) ?: ($f['place'] ?? '');
            // Place: feed field, page JobPosting data, or the page's "Location:" line.
            if ($place === '' && preg_match_all('/\bLocations?\s*:?\s*([^\n]{2,80})/i', $page['text'], $mm)) {
                foreach ($mm[1] as $cand) {
                    $cand = trim(preg_replace('/\s*(Employment Type|Job Type|Salary|Deadline).*$/i', '', $cand));
                    if (ji_state($cand) !== '') { $place = $cand; break; } // ignore menu labels like "Jobs by Location"
                }
            }
            $state = ji_state($place . ' ' . $title);
            $city = '';
            if ($place !== '') { $first = trim(explode(',', $place)[0]); if (strcasecmp($first, $state) !== 0 && mb_strlen($first) < 40) $city = $first; }
            $desc = ji_plain($f['description'] ?? '', 900) ?: ji_plain((string)$it->description, 900);
            [$pmin, $pmax, $period] = ji_pay($page['text']);
            if (!empty($f['pay_min'])) { $pmin = $f['pay_min']; $pmax = $f['pay_max'] ?: $pmax; }
            $emp = str_contains($f['employment'] ?? '', 'part') ? 'Part-time' : (str_contains($f['employment'] ?? '', 'contract') || str_contains($f['employment'] ?? '', 'temp') ? 'Contract' : 'Full-time');
            $published = date('Y-m-d H:i:s', strtotime((string)$it->pubDate) ?: time());
            $expires = !empty($f['valid_through']) && strtotime($f['valid_through']) > time() ? date('Y-m-d H:i:s', strtotime($f['valid_through'])) : date('Y-m-d H:i:s', strtotime($published . ' +' . JOB_IMPORTED_MAX_DAYS . ' days'));
            $finger = hash('sha256', strtolower(trim($position)) . '|' . strtolower(trim($company)));
            $c = $page['contacts'];

            // Same job already imported from another site in the last 30 days.
            $st = mysqli_prepare($conn, 'SELECT id FROM jobs WHERE fingerprint=? AND published_at > NOW() - INTERVAL 30 DAY LIMIT 1');
            mysqli_stmt_bind_param($st, 's', $finger); mysqli_stmt_execute($st);
            $dupe = mysqli_fetch_assoc(mysqli_stmt_get_result($st)); mysqli_stmt_close($st);
            if ($dupe) { $run['skipped']++; continue; }

            $type = ji_driver_type($position);
            if ($type === 'Company Driver' && !preg_match('/\b(company|staff|official|pool|light vehicle)\b/i', $position)) $type = ji_driver_type($position . ' ' . mb_substr($desc, 0, 300));
            $requirements = '';
            $st = mysqli_prepare($conn, "INSERT INTO jobs (origin, title, company, driver_type, state, city, employment_type, pay_min, pay_max, pay_period, description, requirements,
                contact_email, contact_phone, contact_whatsapp, apply_url, source_name, source_url, source_reference, fingerprint, status, published_at, expires_at, checked_at)
                VALUES ('imported',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'active',?,?,NOW())");
            $applyUrl = $page['apply_url'] ?: $link;
            mysqli_stmt_bind_param($st, 'ssssssiisssssssssssss', $position, $company, $type, $state, $city, $emp, $pmin, $pmax, $period, $desc, $requirements,
                $c['email'], $c['phone'], $c['whatsapp'], $applyUrl, $name, $link, $ref, $finger, $published, $expires);
            if (mysqli_stmt_execute($st)) $run['added']++; else $run['skipped']++;
            mysqli_stmt_close($st);
        }
    }
    return $run;
}

/** Mark imported jobs whose original page is gone as expired (a few per run). */
function ji_recheck($conn, int $limit = 15): int {
    $n = 0;
    $r = @mysqli_query($conn, "SELECT id, source_url FROM jobs WHERE origin='imported' AND status='active' AND published_at < NOW() - INTERVAL 5 DAY
        AND (checked_at IS NULL OR checked_at < NOW() - INTERVAL 2 DAY) ORDER BY checked_at LIMIT " . (int)$limit);
    if (!$r) return 0;
    while ($j = mysqli_fetch_assoc($r)) {
        $ch = curl_init($j['source_url']);
        curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => JOB_IMPORT_UA]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $gone = in_array($code, [404, 410], true);
        @mysqli_query($conn, "UPDATE jobs SET checked_at=NOW()" . ($gone ? ", status='expired'" : '') . " WHERE id=" . (int)$j['id']);
        if ($gone) $n++;
        sleep(1);
    }
    return $n;
}
