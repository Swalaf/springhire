<?php
/** sitemap.xml (nginx serves /sitemap.xml from here): public pages and search landing pages. */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/seo-landing.php';
header('Content-Type: application/xml; charset=utf-8');
$base = 'https://springhire.ng';
$today = date('Y-m-d');
$pages = [
    ['/', '1.0', 'daily'],
    ['/find-drivers', '0.9', 'daily'],
    ['/register', '0.9', 'weekly'],
    ['/employer-register', '0.8', 'weekly'],
    ['/contact', '0.4', 'monthly'],
    ['/privacy', '0.2', 'yearly'],
];
foreach (sh_landing_all() as $u) $pages[] = [$u, '0.7', 'daily'];
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($pages as [$path, $prio, $freq]) {
    echo '  <url><loc>' . htmlspecialchars($base . $path, ENT_XML1) . '</loc><lastmod>' . $today . '</lastmod><changefreq>' . $freq . '</changefreq><priority>' . $prio . '</priority></url>' . "\n";
}
echo '</urlset>' . "\n";
