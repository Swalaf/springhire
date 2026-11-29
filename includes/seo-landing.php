<?php
/**
 * Search-friendly landing pages: /hire/{type}, /hire/drivers-in-{state}, /hire/{type}-in-{state}
 * e.g. /hire/dispatch-riders-in-lagos  ->  Find Drivers filtered to Dispatch Rider + Lagos.
 * Used by hire-landing.php (the page), sitemap.php and the footer links.
 */

/** States people search for by a city name rather than the state name. */
const SH_STATE_DISPLAY = ['FCT' => 'Abuja', 'Rivers' => 'Port Harcourt', 'Oyo' => 'Ibadan', 'Edo' => 'Benin City'];

/** States and driver types that get their own combined pages in the sitemap and footer. */
const SH_TOP_STATES = ['Lagos', 'FCT', 'Rivers', 'Oyo', 'Kano', 'Edo', 'Delta', 'Enugu', 'Ogun', 'Kaduna', 'Akwa Ibom', 'Anambra'];
const SH_TOP_TYPES = ['Dispatch Rider', 'Executive Driver', 'Personal Driver', 'Company Driver', 'Truck Driver', 'Uber Driver'];

function sh_slugify(string $s): string {
    return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-');
}

function sh_state_name(string $state): string {
    return SH_STATE_DISPLAY[$state] ?? $state;
}

/** "Dispatch Rider" -> "Dispatch Riders" */
function sh_type_plural(string $type): string {
    return preg_match('/s$/i', $type) ? $type : $type . 's';
}

function sh_landing_slug(string $type = '', string $state = ''): string {
    $t = $type !== '' ? sh_slugify(sh_type_plural($type)) : 'drivers';
    return $state !== '' ? $t . '-in-' . sh_slugify(sh_state_name($state)) : $t;
}

function sh_landing_url(string $type = '', string $state = ''): string {
    return '/hire/' . sh_landing_slug($type, $state);
}

/** Turn a slug back into [type, state]. Returns null for unknown slugs. */
function sh_landing_from_slug(string $slug): ?array {
    $slug = strtolower(trim($slug, '/'));
    if (!preg_match('/^[a-z0-9-]{3,80}$/', $slug)) return null;
    foreach (array_merge([''], DRIVER_TYPES) as $type) {
        foreach (array_merge([''], NIGERIA_STATES) as $state) {
            if ($type === '' && $state === '') continue;
            if (sh_landing_slug($type, $state) === $slug) return ['type' => $type, 'state' => $state];
        }
    }
    return null;
}

/** Title, description, heading and intro text for a landing page. */
function sh_landing_copy(string $type, string $state): array {
    $who = $type !== '' ? sh_type_plural($type) : 'Drivers';
    $where = $state !== '' ? sh_state_name($state) : 'Nigeria';
    $whoLower = strtolower($who);
    $title = "Hire Verified $who in $where";
    $desc = "Find and hire verified $whoLower in $where. Every driver's documents are checked and scored with SpringTrust. Free to browse, contact on WhatsApp.";
    $intro = "Looking for reliable $whoLower in $where? SpringHire lists drivers and riders whose documents (NIN, licence and photo) are checked by our team "
           . "and who have taken the SpringTrust&trade; assessment for honesty, reliability and professionalism. Browse for free, save a shortlist, "
           . "and unlock a driver's phone number to talk to them on WhatsApp. Your first unlock is free.";
    return ['title' => $title, 'desc' => $desc, 'h1' => $title, 'intro' => $intro];
}

/** All landing URLs worth listing in the sitemap. */
function sh_landing_all(): array {
    $urls = [];
    foreach (DRIVER_TYPES as $t) $urls[] = sh_landing_url($t);
    foreach (NIGERIA_STATES as $s) $urls[] = sh_landing_url('', $s);
    foreach (SH_TOP_TYPES as $t) foreach (SH_TOP_STATES as $s) $urls[] = sh_landing_url($t, $s);
    return array_values(array_unique($urls));
}
