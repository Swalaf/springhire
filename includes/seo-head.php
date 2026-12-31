<?php
/**
 * Adds canonical + social-preview (Open Graph / Twitter) tags to every page that
 * already has a <title>. Existing tags are never duplicated. Fails safe.
 */
function sh_seo_head_filter($html) {
    try {
        if (stripos($html, '</head>') === false || stripos($html, '</title>') === false) { return $html; }
        if (stripos($html, 'rel="canonical"') !== false || stripos($html, "rel='canonical'") !== false) { return $html; }
        $host = preg_replace('~[^a-zA-Z0-9.\-]~', '', (string)(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : ''));
        $host = preg_replace('~^www\.~i', '', $host);
        if ($host === '') { return $html; }
        $path = (string)parse_url((string)(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/'), PHP_URL_PATH);
        $path = preg_replace('~\.php$~i', '', $path);
        $path = '/' . trim($path, '/');
        if ($path === '/index') { $path = '/'; }
        $url = 'https://' . $host . $path;
        $title = '';
        $desc = '';
        if (preg_match('~<title[^>]*>(.*?)</title>~is', $html, $m)) { $title = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8')); }
        if (preg_match('~<meta\s+name=["\']description["\']\s+content=["\']([^"\']*)["\']~i', $html, $m2)) { $desc = trim(html_entity_decode($m2[1], ENT_QUOTES, 'UTF-8')); }
        $e = function ($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); };
        $tags = "\n" . '<link rel="canonical" href="' . $e($url) . '">'
            . "\n" . '<meta property="og:type" content="website">'
            . "\n" . '<meta property="og:site_name" content="SpringHire">'
            . "\n" . '<meta property="og:locale" content="en_NG">'
            . "\n" . '<meta property="og:url" content="' . $e($url) . '">'
            . "\n" . '<meta property="og:title" content="' . $e($title) . '">'
            . ($desc !== '' ? "\n" . '<meta property="og:description" content="' . $e($desc) . '">' : '')
            . "\n" . '<meta property="og:image" content="https://' . $host . '/images/og-image.jpg">'
            . "\n" . '<meta property="og:image:width" content="1200">'
            . "\n" . '<meta property="og:image:height" content="630">'
            . "\n" . '<meta name="twitter:card" content="summary_large_image">'
            . "\n" . '<meta name="twitter:image" content="https://' . $host . '/images/og-image.jpg">'
            . "\n" . '<meta name="twitter:title" content="' . $e($title) . '">'
            . ($desc !== '' ? "\n" . '<meta name="twitter:description" content="' . $e($desc) . '">' : '');
        $pos = stripos($html, '</title>');
        if ($pos === false) { return $html; }
        return substr_replace($html, $tags, $pos + 8, 0);
    } catch (Throwable $e) {
        return $html;
    }
}
