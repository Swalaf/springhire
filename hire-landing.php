<?php
/**
 * Landing pages for searches like "dispatch riders in Lagos".
 * nginx sends /hire/{slug} here; the page is Find Drivers with the matching filters,
 * its own title, heading and intro text.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/seo-landing.php';

$landing = sh_landing_from_slug((string)($_GET['slug'] ?? ''));
if (!$landing) {
    http_response_code(404);
    $page_title = 'Page not found';
    require_once __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container" style="max-width:560px;text-align:center"><h2>Page not found</h2>'
       . '<p style="color:var(--gray-500)">That page does not exist.</p><a href="/find-drivers" class="btn btn-primary">Find Drivers</a></div></section>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$landing += sh_landing_copy($landing['type'], $landing['state']);
$_GET['type'] = $landing['type'];
$_GET['state'] = $landing['state'];
require __DIR__ . '/find-drivers.php';
