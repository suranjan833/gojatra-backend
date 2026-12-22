<?php
/**
 * User App: Secure Google Place Details + Service Zone Check (Places API New)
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
$cacheKey = hash('sha256', "pd_v1|$placeId");
$place = mapsCacheGet($pdo, $cacheKey);
$cached = true;

if ($place === null) {
    $cached = false;
    $url = 'https://places.googleapis.com/v1/places/' . rawurlencode($placeId);
    if ($sessionToken !== '') {
        $url .= '?sessionToken=' . urlencode($sessionToken);
    }

    $res = googleMapsHttpGet($url, [
        'X-Goog-Api-Key: ' . $cfg['api_key'],
        'X-Goog-FieldMask: id,displayName,formattedAddress,location',
    ]);

    if (!empty($res['error']) || empty($res['location'])) {
        $errMsg = $res['error']['message'] ?? $res['error_message'] ?? ($res['status'] ?? 'Place not found');
        sendResponse(false, 'Google Place Details error: ' . $errMsg, [
            'google_status' => $res['error']['status'] ?? ($res['status'] ?? 'ERROR'),
        ], 502);
    }

    $place = [
        'place_id'          => (string)($res['id'] ?? $placeId),
        'name'              => (string)($res['displayName']['text'] ?? ''),
        'formatted_address' => (string)($res['formattedAddress'] ?? ''),
        'lat'               => (float)$res['location']['latitude'],
        'lng'               => (float)$res['location']['longitude'],
    ];
    mapsCacheSet($pdo, $cacheKey, 'place_details', $place, (int)($cfg['cache_ttl_sec']['place_details'] ?? 2592000));
}

$zone = findContainingZone($pdo, (float)$place['lat'], (float)$place['lng'], true);
$place['in_service_zone'] = $zone !== null;
$place['zone'] = $zone ? ['id' => $zone['id'], 'zone_code' => $zone['zone_code'], 'name' => $zone['name']] : null;
$place['cached'] = $cached;

sendResponse(true, 'Place details fetched successfully.', $place);
