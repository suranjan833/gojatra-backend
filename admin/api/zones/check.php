<?php
/**
 * Admin Check Point in Service Zone API
 * Endpoint: GET / POST /admin/api/zones/check
 * Params: lat, lng
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/zone_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use GET or POST.', null, 405);
}

authenticate($pdo, 'admin');

$input = $_SERVER['REQUEST_METHOD'] === 'POST' ? getJsonInput() : $_GET;
$lat = $input['lat'] ?? null;
$lng = $input['lng'] ?? null;

if (!is_numeric($lat) || !is_numeric($lng)) {
    sendResponse(false, 'Valid numeric lat and lng are required.', null, 422);
}

try {
    $zone = findContainingZone($pdo, (float)$lat, (float)$lng, true);
    sendResponse(true, $zone ? 'Location is inside an active service zone.' : 'Location is outside active service zones.', [
        'lat'               => (float)$lat,
        'lng'               => (float)$lng,
        'service_available' => $zone !== null,
        'zone'              => $zone ? ['id' => $zone['id'], 'zone_code' => $zone['zone_code'], 'name' => $zone['name']] : null,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
