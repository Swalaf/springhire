<?php
/**
 * SpringHire first-party visit tracker.
 * - Raw IP addresses are never stored (only a keyed one-way hash).
 * - Any failure is swallowed so it can never break a page.
 */

function sh_track_install($conn) {
    $conn->query("CREATE TABLE IF NOT EXISTS site_visits (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        visited_at DATETIME NOT NULL,
        visit_date DATE NOT NULL,
        visitor_hash CHAR(32) NOT NULL,
        path VARCHAR(255) NOT NULL,
        is_entry TINYINT(1) NOT NULL DEFAULT 0,
        source VARCHAR(80) NOT NULL DEFAULT 'direct',
        medium VARCHAR(30) NOT NULL DEFAULT 'direct',
        campaign VARCHAR(100) NULL,
        referrer_host VARCHAR(150) NULL,
        referrer_url VARCHAR(255) NULL,
        device VARCHAR(10) NOT NULL DEFAULT 'desktop',
        browser VARCHAR(30) NULL,
        os VARCHAR(30) NULL,
        country CHAR(2) NULL,
        lang VARCHAR(5) NULL,
        is_bot TINYINT(1) NOT NULL DEFAULT 0,
        bot_name VARCHAR(40) NULL,
        PRIMARY KEY (id),
        KEY idx_date (visit_date, is_bot),
        KEY idx_vis (visitor_hash, visit_date),
        KEY idx_path (path(120)),
        KEY idx_src (source, medium),
        KEY idx_time (visited_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS site_traffic_settings (
        k VARCHAR(40) NOT NULL,
        v VARCHAR(255) NOT NULL DEFAULT '',
        PRIMARY KEY (k)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS site_geo_cache (
        visitor_hash CHAR(32) NOT NULL,
        country CHAR(2) NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (visitor_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function sh_prepare($conn, $sql) {
    $st = false;
    try { $st = $conn->prepare($sql); } catch (Throwable $e) { $st = false; }
    if (!$st && (int)$conn->errno === 1146) {
        sh_track_install($conn);
        $st = $conn->prepare($sql);
    }
    return $st;
}

function sh_get_setting($conn, $key, $default = '') {
    try {
        $st = $conn->prepare("SELECT v FROM site_traffic_settings WHERE k = ? LIMIT 1");
        if (!$st) { return $default; }
        $st->bind_param('s', $key);
        $st->execute();
        $st->bind_result($v);
        $found = $st->fetch();
        $st->close();
        return $found ? $v : $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function sh_set_setting($conn, $key, $val) {
    $st = $conn->prepare("REPLACE INTO site_traffic_settings (k, v) VALUES (?, ?)");
    $st->bind_param('ss', $key, $val);
    $st->execute();
    $st->close();
}

function sh_ua_info($ua) {
    $l = strtolower($ua);
    $info = array('bot' => null, 'device' => 'desktop', 'browser' => 'Other', 'os' => 'Other');
    if ($l === '') { $info['bot'] = 'Unknown (no user agent)'; return $info; }
    $known = array(
        'Googlebot'      => 'googlebot|google-inspectiontool|apis-google|adsbot-google|mediapartners-google|googleother|storebot-google|feedfetcher-google',
        'Bingbot'        => 'bingbot|bingpreview|msnbot|adidxbot',
        'Yandex'         => 'yandex',
        'Baidu'          => 'baiduspider',
        'DuckDuckBot'    => 'duckduckbot',
        'Applebot'       => 'applebot',
        'Facebook'       => 'facebookexternalhit|facebot',
        'WhatsApp'       => 'whatsapp',
        'Telegram'       => 'telegrambot',
        'Twitter/X'      => 'twitterbot',
        'LinkedIn'       => 'linkedinbot',
        'Slack'          => 'slackbot|slack-imgproxy',
        'Ahrefs'         => 'ahrefsbot|ahrefssiteaudit',
        'Semrush'        => 'semrushbot',
        'MJ12'           => 'mj12bot',
        'PetalBot'       => 'petalbot',
        'Bytespider'     => 'bytespider',
        'GPTBot'         => 'gptbot|chatgpt-user|oai-searchbot',
        'ClaudeBot'      => 'claudebot|claude-web|anthropic-ai',
        'CCBot'          => 'ccbot',
        'Uptime monitor' => 'uptimerobot|pingdom|statuscake|site24x7|betteruptime',
        'Lighthouse'     => 'chrome-lighthouse|pagespeed|gtmetrix'
    );
    foreach ($known as $name => $re) {
        if (preg_match('~' . $re . '~', $l)) { $info['bot'] = $name; break; }
    }
    if ($info['bot'] === null && preg_match('~bot\b|bot/|crawl|spider|slurp|scrape|headless|python-requests|python-urllib|curl/|wget|httpclient|go-http-client|libwww|java/|node-fetch|axios/|monitor|checker|scanner~', $l)) {
        $info['bot'] = 'Other bot';
    }
    if (preg_match('~ipad|tablet|kindle|silk/|playbook~', $l) || (strpos($l, 'android') !== false && strpos($l, 'mobile') === false)) {
        $info['device'] = 'tablet';
    } elseif (preg_match('~mobi|iphone|ipod|android|blackberry|opera mini|iemobile~', $l)) {
        $info['device'] = 'mobile';
    }
    if (preg_match('~edg/|edge/|edga/|edgios/~', $l)) { $info['browser'] = 'Edge'; }
    elseif (preg_match('~opr/|opera~', $l)) { $info['browser'] = 'Opera'; }
    elseif (strpos($l, 'samsungbrowser') !== false) { $info['browser'] = 'Samsung Internet'; }
    elseif (strpos($l, 'ucbrowser') !== false) { $info['browser'] = 'UC Browser'; }
    elseif (preg_match('~fban|fbav~', $l)) { $info['browser'] = 'Facebook app'; }
    elseif (strpos($l, 'instagram') !== false) { $info['browser'] = 'Instagram app'; }
    elseif (preg_match('~firefox|fxios~', $l)) { $info['browser'] = 'Firefox'; }
    elseif (preg_match('~chrome|crios~', $l)) { $info['browser'] = 'Chrome'; }
    elseif (strpos($l, 'safari') !== false) { $info['browser'] = 'Safari'; }
    if (preg_match('~iphone|ipad|ipod~', $l)) { $info['os'] = 'iOS'; }
    elseif (strpos($l, 'android') !== false) { $info['os'] = 'Android'; }
    elseif (strpos($l, 'windows') !== false) { $info['os'] = 'Windows'; }
    elseif (preg_match('~mac os x|macintosh~', $l)) { $info['os'] = 'macOS'; }
    elseif (strpos($l, 'cros') !== false) { $info['os'] = 'ChromeOS'; }
    elseif (strpos($l, 'linux') !== false) { $info['os'] = 'Linux'; }
    return $info;
}

function sh_host_is($host, $domain) {
    return $host === $domain || substr($host, -(strlen($domain) + 1)) === '.' . $domain;
}

function sh_classify($refHost, $own, $get) {
    $src = strtolower(trim((string)(isset($get['utm_source']) ? $get['utm_source'] : '')));
    $med = strtolower(trim((string)(isset($get['utm_medium']) ? $get['utm_medium'] : '')));
    $camp = trim((string)(isset($get['utm_campaign']) ? $get['utm_campaign'] : ''));
    $campaign = ($camp !== '') ? substr($camp, 0, 100) : null;
    if ($src !== '') {
        if ($med === '') { $med = 'campaign'; }
        return array(substr($src, 0, 80), substr($med, 0, 30), $campaign);
    }
    if (!empty($get['gclid'])) { return array('google', 'paid', $campaign); }
    if (!empty($get['fbclid'])) { return array('facebook', 'social', $campaign); }
    if ($refHost === '') { return array('direct', 'direct', $campaign); }
    if (strpos($refHost, 'android-app:') === 0) {
        $pkg = substr($refHost, 12);
        if (strpos($pkg, 'googlequicksearchbox') !== false) { return array('google', 'organic', $campaign); }
        if (strpos($pkg, 'facebook') !== false) { return array('facebook', 'social', $campaign); }
        if (strpos($pkg, 'whatsapp') !== false) { return array('whatsapp', 'social', $campaign); }
        if (strpos($pkg, 'instagram') !== false) { return array('instagram', 'social', $campaign); }
        if (strpos($pkg, 'twitter') !== false) { return array('twitter', 'social', $campaign); }
        if (strpos($pkg, 'telegram') !== false) { return array('telegram', 'social', $campaign); }
        return array('android app', 'referral', $campaign);
    }
    $h = preg_replace('~^(www|m|l|lm|mobile|out|away)\.~', '', $refHost);
    if ($h === $own) { return array('(internal)', 'internal', $campaign); }
    $search = array(
        'google'     => '~(^|\.)google\.[a-z.]{2,6}$~',
        'bing'       => '~(^|\.)bing\.com$~',
        'yahoo'      => '~(^|\.)yahoo\.[a-z.]{2,6}$~',
        'duckduckgo' => '~(^|\.)duckduckgo\.com$~',
        'yandex'     => '~(^|\.)yandex\.[a-z.]{2,6}$~',
        'baidu'      => '~(^|\.)baidu\.com$~',
        'ecosia'     => '~(^|\.)ecosia\.org$~',
        'brave'      => '~(^|\.)search\.brave\.com$~'
    );
    foreach ($search as $name => $re) {
        if (preg_match($re, $h)) { return array($name, 'organic', $campaign); }
    }
    $social = array(
        'facebook' => array('facebook.com', 'fb.com', 'fb.me', 'm.facebook.com', 'lm.facebook.com'),
        'instagram' => array('instagram.com'),
        'twitter' => array('twitter.com', 't.co', 'x.com'),
        'linkedin' => array('linkedin.com', 'lnkd.in'),
        'whatsapp' => array('whatsapp.com', 'wa.me'),
        'tiktok' => array('tiktok.com'),
        'youtube' => array('youtube.com', 'youtu.be'),
        'telegram' => array('telegram.org', 't.me'),
        'pinterest' => array('pinterest.com'),
        'reddit' => array('reddit.com'),
        'snapchat' => array('snapchat.com'),
        'threads' => array('threads.net')
    );
    foreach ($social as $name => $domains) {
        foreach ($domains as $d) {
            if (sh_host_is($h, $d)) { return array($name, 'social', $campaign); }
        }
    }
    foreach (array('mail.google.com', 'outlook.live.com', 'outlook.office.com', 'mail.yahoo.com') as $d) {
        if (sh_host_is($h, $d)) { return array($h, 'email', $campaign); }
    }
    return array(substr($h, 0, 80), 'referral', $campaign);
}

function sh_geo($conn, $vh, $ip, $nowS) {
    try {
        $cut = date('Y-m-d H:i:s', strtotime($nowS . ' -30 days'));
        $st = $conn->prepare("SELECT country FROM site_geo_cache WHERE visitor_hash = ? AND updated_at >= ? LIMIT 1");
        if ($st) {
            $st->bind_param('ss', $vh, $cut);
            $st->execute();
            $st->bind_result($cached);
            $hit = $st->fetch();
            $st->close();
            if ($hit) { return ($cached && $cached !== 'XX') ? $cached : null; }
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) { return null; }
        $cc = 'XX';
        if (function_exists('curl_init')) {
            $ch = curl_init('https://api.country.is/' . rawurlencode($ip));
            curl_setopt_array($ch, array(
                CURLOPT_RETURNTRANSFER => 1,
                CURLOPT_TIMEOUT_MS => 1500,
                CURLOPT_CONNECTTIMEOUT_MS => 800,
                CURLOPT_USERAGENT => 'SpringHire-Traffic/1.0'
            ));
            $raw = curl_exec($ch);
            curl_close($ch);
            $j = $raw ? json_decode($raw, true) : null;
            if (is_array($j) && !empty($j['country']) && preg_match('~^[A-Z]{2}$~', $j['country'])) { $cc = $j['country']; }
        }
        $st = $conn->prepare("REPLACE INTO site_geo_cache (visitor_hash, country, updated_at) VALUES (?, ?, ?)");
        if ($st) {
            $st->bind_param('sss', $vh, $cc, $nowS);
            $st->execute();
            $st->close();
        }
        return ($cc !== 'XX') ? $cc : null;
    } catch (Throwable $e) {
        return null;
    }
}

function sh_track_visit() {
    try {
        global $conn;
        if (!isset($conn) || !($conn instanceof mysqli)) { return; }
        if (PHP_SAPI === 'cli') { return; }
        if ((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET') !== 'GET') { return; }
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) { return; }
        if ((isset($_SERVER['HTTP_DNT']) ? $_SERVER['HTTP_DNT'] : '') === '1') { return; }
        if ((isset($_SERVER['HTTP_SEC_GPC']) ? $_SERVER['HTTP_SEC_GPC'] : '') === '1') { return; }
        $purpose = strtolower((isset($_SERVER['HTTP_SEC_PURPOSE']) ? $_SERVER['HTTP_SEC_PURPOSE'] : '') . ' ' . (isset($_SERVER['HTTP_PURPOSE']) ? $_SERVER['HTTP_PURPOSE'] : ''));
        if (strpos($purpose, 'prefetch') !== false || strpos($purpose, 'preview') !== false) { return; }
        if (function_exists('http_response_code') && (int)http_response_code() >= 300) { return; }
        if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['admin_logged'])) { return; }

        $ua = substr((string)(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : ''), 0, 300);
        if (stripos($ua, 'SpringHire-SEO-Audit') !== false) { return; }

        $uri = (string)(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/');
        $path = (string)parse_url($uri, PHP_URL_PATH);
        $path = preg_replace('~\.php$~i', '', $path);
        $path = '/' . trim($path, '/');
        $path = preg_replace('~[\x00-\x1f\x7f]~', '', $path);
        if ($path === '/index') { $path = '/'; }
        if (strlen($path) > 255) { $path = substr($path, 0, 255); }
        if (preg_match('~^/(admin|api|includes|uploads|cache|cgi-bin|\.well-known)(/|$)~i', $path)) { return; }
        if (preg_match('~^/(paystack-callback|paystack-webhook|verify-email|save-driver|favicon\.ico|robots\.txt|sitemap\.xml)$~i', $path)) { return; }

        $ip = (string)(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');
        $acceptLang = (string)(isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? $_SERVER['HTTP_ACCEPT_LANGUAGE'] : '');
        $lang = strtolower(substr(preg_replace('~[^a-zA-Z]~', '', $acceptLang), 0, 2));
        $secret = defined('DB_PASS') ? (string)DB_PASS : 'springhire';
        $vh = substr(hash_hmac('sha256', $ip . '|' . $ua . '|' . $acceptLang, $secret), 0, 32);

        $ui = sh_ua_info($ua);
        $hostHdr = (string)(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '');
        $own = strtolower(preg_replace('~^www\.~', '', preg_replace('~:\d+$~', '', $hostHdr)));
        $ref = (string)(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '');
        $refHost = '';
        $refUrl = null;
        if ($ref !== '') {
            $p = @parse_url($ref);
            if (is_array($p)) {
                $refHost = strtolower((string)(isset($p['host']) ? $p['host'] : ''));
                if ((isset($p['scheme']) ? $p['scheme'] : '') === 'android-app') { $refHost = 'android-app:' . $refHost; }
            }
            $refUrl = substr(preg_replace('~[?#].*$~', '', $ref), 0, 255);
        }
        $cls = sh_classify($refHost, $own, $_GET);
        $source = $cls[0];
        $medium = $cls[1];
        $campaign = $cls[2];

        $tz = new DateTimeZone('Africa/Lagos');
        $now = new DateTime('now', $tz);
        $nowS = $now->format('Y-m-d H:i:s');
        $dateS = $now->format('Y-m-d');
        $since = $now->modify('-30 minutes')->format('Y-m-d H:i:s');

        $isEntry = 1;
        $st = sh_prepare($conn, "SELECT 1 FROM site_visits WHERE visitor_hash = ? AND visited_at >= ? LIMIT 1");
        if ($st) {
            $st->bind_param('ss', $vh, $since);
            $st->execute();
            $st->store_result();
            if ($st->num_rows > 0) { $isEntry = 0; }
            $st->close();
        }

        $country = null;
        if ($isEntry && !$ui['bot'] && sh_get_setting($conn, 'geo', '0') === '1') {
            $country = sh_geo($conn, $vh, $ip, $nowS);
        }

        $isBot = $ui['bot'] ? 1 : 0;
        $botName = $ui['bot'] ? substr($ui['bot'], 0, 40) : null;
        $device = $ui['device'];
        $browser = $ui['browser'];
        $os = $ui['os'];
        $refHostS = ($refHost !== '') ? substr($refHost, 0, 150) : null;

        $ins = sh_prepare($conn, "INSERT INTO site_visits (visited_at, visit_date, visitor_hash, path, is_entry, source, medium, campaign, referrer_host, referrer_url, device, browser, os, country, lang, is_bot, bot_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($ins) {
            $ins->bind_param('ssssissssssssssis', $nowS, $dateS, $vh, $path, $isEntry, $source, $medium, $campaign, $refHostS, $refUrl, $device, $browser, $os, $country, $lang, $isBot, $botName);
            $ins->execute();
            $ins->close();
        }

        if (mt_rand(1, 300) === 1) {
            $cut = date('Y-m-d', strtotime('-540 days'));
            $conn->query("DELETE FROM site_visits WHERE visit_date < '" . $cut . "'");
            $conn->query("DELETE FROM site_geo_cache WHERE updated_at < DATE_SUB(NOW(), INTERVAL 60 DAY)");
        }
    } catch (Throwable $e) {
        // tracking must never break the page
    }
}

if (!defined('SH_TRACK_NO_RUN')) {
    sh_track_visit();
}
