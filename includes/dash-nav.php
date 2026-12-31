<?php
/**
 * Dashboard layout for logged-in drivers and employers: sidebar on desktop, bottom tab bar
 * on phones, and the notification count.
 *
 *   dash_open('driver', 'home', $name, $photo);  ... page cards ...  dash_close();
 */

if (file_exists(__DIR__ . '/jobs.php')) require_once __DIR__ . '/jobs.php';

function dash_avatar(string $name, string $photo = '', string $size = ''): string {
    $cls = 'dash-avatar' . ($size ? ' ' . $size : '');
    if ($photo !== '' && file_exists(__DIR__ . '/../uploads/' . $photo)) {
        return '<img class="' . $cls . '" src="uploads/' . htmlspecialchars($photo, ENT_QUOTES) . '" alt="">';
    }
    $initial = strtoupper(mb_substr(trim($name) ?: '?', 0, 1));
    return '<div class="' . $cls . '">' . htmlspecialchars($initial) . '</div>';
}

function dash_links(string $role): array {
    $jobs = file_exists(__DIR__ . '/../jobs.php');
    if ($role === 'driver') {
        $id = (int)($_SESSION['driver_id'] ?? 0);
        return array_values(array_filter([
            ['home', 'Home', 'fa-house', 'driver-dashboard.php', true],
            $jobs ? ['jobs', 'Jobs', 'fa-briefcase', 'jobs.php', true] : null,
            ['alerts', 'Alerts', 'fa-bell', 'notifications.php', true],
            ['profile', 'My Profile', 'fa-user-pen', 'driver-edit-profile.php', true],
            ['docs', 'Documents', 'fa-id-card', 'driver-verification.php', !$jobs],
            ['public', 'Public Profile', 'fa-eye', 'driver-profile.php?id=' . $id, false],
            ['plus', 'Verified+', 'fa-certificate', 'driver-subscription.php', false],
            ['payments', 'Payments', 'fa-receipt', 'driver-payments.php', false],
            ['logout', 'Log out', 'fa-right-from-bracket', 'driver-logout.php', false],
        ]));
    }
    return array_values(array_filter([
        ['home', 'Home', 'fa-house', 'employer-dashboard.php', true],
        ['find', 'Find Drivers', 'fa-magnifying-glass', 'find-drivers.php', true],
        $jobs ? ['post', 'Post a Job', 'fa-briefcase', 'employer-post-job.php', false] : null,
        ['alerts', 'Alerts', 'fa-bell', 'notifications.php', true],
        ['saved', 'Saved & Compare', 'fa-bookmark', 'compare.php', false],
        ['history', 'Hiring History', 'fa-clock-rotate-left', 'employer-history.php', false],
        ['profile', 'Company Profile', 'fa-building', 'employer-profile.php', true],
        ['payments', 'Plans & Payments', 'fa-credit-card', 'employer-payment.php', false],
        ['logout', 'Log out', 'fa-right-from-bracket', 'employer-logout.php', false],
    ]));
}

function dash_open(string $role, string $active, string $name, string $photo = '', string $sub = ''): void {
    global $conn;
    $uid = (int)($role === 'driver' ? ($_SESSION['driver_id'] ?? 0) : ($_SESSION['employer_id'] ?? 0));
    $unread = function_exists('get_unread_notification_count') ? get_unread_notification_count($conn, $uid, $role) : 0;
    $GLOBALS['__dash'] = ['role' => $role, 'active' => $active, 'unread' => $unread];
    $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };

    echo '<div class="container"><div class="dash"><aside class="dash-side" aria-label="Dashboard menu">';
    echo '<div class="who">' . dash_avatar($name, $photo) . '<div><b>' . $e($name) . '</b><small>' . $e($sub ?: ucfirst($role)) . '</small></div></div>';
    foreach (dash_links($role) as [$key, $label, $icon, $href]) {
        $count = ($key === 'alerts' && $unread) ? '<span class="count">' . $unread . '</span>' : '';
        echo '<a class="dash-link' . ($key === $active ? ' active' : '') . '" href="' . $e($href) . '"><i class="fa-solid ' . $icon . '"></i>' . $e($label) . $count . '</a>';
    }
    echo '</aside><div class="dash-main">';
}

function dash_close(): void {
    $d = $GLOBALS['__dash'] ?? ['role' => 'driver', 'active' => '', 'unread' => 0];
    $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    echo '</div></div></div>';
    echo '<nav class="dash-tabbar" aria-label="Dashboard">';
    foreach (dash_links($d['role']) as [$key, $label, $icon, $href, $tab]) {
        if (!$tab) continue;
        $short = ['My Profile' => 'Profile', 'Company Profile' => 'Profile', 'Find Drivers' => 'Find'][$label] ?? $label;
        $count = ($key === 'alerts' && $d['unread']) ? '<span class="count">' . (int)$d['unread'] . '</span>' : '';
        echo '<a class="' . ($key === $d['active'] ? 'active' : '') . '" href="' . $e($href) . '"><i class="fa-solid ' . $icon . '"></i>' . $e($short) . $count . '</a>';
    }
    echo '</nav><script>document.body.classList.add("has-tabbar");</script>';
}
