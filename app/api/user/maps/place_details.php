<?php
/**
 * User App: Secure Google Place Details + Service Zone Check
 * Endpoint: GET /app/api/user/maps/place_details?place_id=...&sessiontoken=...
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rate_limit.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';
require_once __DIR__ . '/../../../../shared/maps_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

$auth = authenticate($pdo, 'user');
checkRateLimit($pdo, 'maps_place_details', (string)$auth['user_id'], 20, 60);

$placeId      = trim((string)($_GET['place_id'] ?? ''));
$sessionToken = trim((string)($_GET['sessiontoken'] ?? ''));

if ($placeId === '' || strlen($placeId) > 200) {
    sendResponse(false, 'Valid place_id is required.', null, 422);
}

$cfg = requireGoogleMapsApiKey();
$cacheKey = hash('sha256', "pd|$placeId");
$place = mapsCacheGet($pdo, $cacheKey);
$cached = true;

if ($place === null) {
    $cached = false;
    $params = [
        'place_id' => $placeId,
        'fields'   => 'place_id,name,formatted_address,geometry/location',
        'key'      => $cfg['api_key'],
    ];
    if ($sessionToken !== '') {
        $params['sessiontoken'] = $sessionToken;
    }

    $res = googleMapsHttpGet('https://maps.googleapis.com/maps/api/place/details/json?' . http_build_query($params));
    $status = $res['status'] ?? 'UNKNOWN_ERROR';
    if ($status !== 'OK' || empty($res['result']['geometry']['location'])) {
        sendResponse(false, 'Google Place Details error: ' . ($res['error_message'] ?? $status), ['google_status' => $status], 502);
    }

    $r = $res['result'];
    $place = [
        'place_id'          => $r['place_id'] ?? $placeId,
        'name'              => $r['name'] ?? '',
        'formatted_address' => $r['formatted_address'] ?? '',
        'lat'               => (float)$r['geometry']['location']['lat'],
        'lng'               => (float)$r['geometry']['location']['lng'],
    ];
    mapsCacheSet($pdo, $cacheKey, 'place_details', $place, (int)($cfg['cache_ttl_sec']['place_details'] ?? 86400));
}

$zone = findContainingZone($pdo, (float)$place['lat'], (float)$place['lng'], true);
$place['in_service_zone'] = $zone !== null;
$place['zone'] = $zone ? ['id' => $zone['id'], 'zone_code' => $zone['zone_code'], 'name' => $zone['name']] : null;
$place['cached'] = $cached;

sendResponse(true, 'Place details fetched successfully.', $place);
