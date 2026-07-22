<?php
// SpringHire - Location API for cascading dropdowns
// Powered by Spring Dispatch

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';
$parent_id = (int)($_GET['parent_id'] ?? 0);
$country = $_GET['country'] ?? 'Nigeria';

$response = ['success' => false, 'data' => []];

if (!$conn) {
    echo json_encode($response);
    exit;
}

// Cache country ID to avoid repeated DB queries
static $cached_country_id = null;
if ($cached_country_id === null) {
    $cached_country_id = get_country_id($conn, $country);
}

switch ($action) {
    case 'states':
        $cid = $cached_country_id;
        $res = @mysqli_query($conn, "SELECT id, name FROM states WHERE country_id=$cid ORDER BY name");
        $rows = [];
        if ($res) while ($r = mysqli_fetch_assoc($res)) $rows[] = ['id' => (int)$r['id'], 'name' => $r['name']];
        $response = ['success' => true, 'data' => $rows];
        break;
    case 'lgas':
        if ($parent_id > 0) {
            $res = @mysqli_query($conn, "SELECT id, name FROM lgas WHERE state_id=$parent_id ORDER BY name");
            $rows = [];
            if ($res) while ($r = mysqli_fetch_assoc($res)) $rows[] = ['id' => (int)$r['id'], 'name' => $r['name']];
            $response = ['success' => true, 'data' => $rows];
        }
        break;
    case 'countries':
        $res = @mysqli_query($conn, "SELECT id, name, code FROM countries ORDER BY name");
        $rows = [];
        if ($res) while ($r = mysqli_fetch_assoc($res)) $rows[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'code' => $r['code']];
        $response = ['success' => true, 'data' => $rows];
        break;
}

echo json_encode($response);
exit;

function get_country_id($conn, $name) {
    $safe = mysqli_real_escape_string($conn, $name);
    $q = @mysqli_query($conn, "SELECT id FROM countries WHERE name='$safe' LIMIT 1");
    if ($q && ($r = mysqli_fetch_assoc($q))) return (int)$r['id'];
    return 0;
}
