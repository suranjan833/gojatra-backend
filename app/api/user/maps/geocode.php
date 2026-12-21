<?php
/**
 * User App: Secure Google Geocode / Reverse Geocode + Service Zone Check
 * Endpoint: GET /app/api/user/maps/geocode?lat=22.5726&lng=88.3639 (or ?address=...)
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rate_limit.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';
require_once __DIR__ . '/../../../../shared/maps_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

$auth = authenticate($pdo, 'user');
checkRateLimit($pdo, 'maps_geocode', (string)$auth['user_id'], 25, 60);

$lat     = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float)$_GET['lat'] : null;
$lng     = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float)$_GET['lng'] : null;
$address = trim((string)($_GET['address'] ?? ''));

if (($lat === null || $lng === null) && $address === '') {
    sendResponse(false, 'Provide either lat & lng OR address.', null, 422);
}

$cfg = requireGoogleMapsApiKey();
if ($lat !== null && $lng !== null) {
    $cacheKey = hash('sha256', 'geo|' . round($lat, 4) . '|' . round($lng, 4));
    $queryParams = ['latlng' => "$lat,$lng", 'key' => $cfg['api_key'], 'language' => $cfg['language'] ?? 'en'];
} else {
    $cacheKey = hash('sha256', 'geo_addr|' . mb_strtolower($address));
    $queryParams = ['address' => $address, 'key' => $cfg['api_key'], 'components' => 'country:' . ($cfg['country'] ?? 'in')];
}

$geo = mapsCacheGet($pdo, $cacheKey);
$cached = true;

if ($geo === null) {
    $cached = false;
    $res = googleMapsHttpGet('https://maps.googleapis.com/maps/api/geocode/json?' . http_build_query($queryParams));
    $status = $res['status'] ?? 'UNKNOWN_ERROR';
    if ($status !== 'OK' || empty($res['results'][0])) {
        sendResponse(false, 'Google Geocode error: ' . ($res['error_message'] ?? $status), ['google_status' => $status], 502);
    }

    $first = $res['results'][0];
    $geo = [
        'formatted_address' => $first['formatted_address'] ?? '',
        'place_id'          => $first['place_id'] ?? '',
        'lat'               => (float)($first['geometry']['location']['lat'] ?? $lat),
        'lng'               => (float)($first['geometry']['location']['lng'] ?? $lng),
    ];
    mapsCacheSet($pdo, $cacheKey, 'geocode', $geo, (int)($cfg['cache_ttl_sec']['geocode'] ?? 86400));
}

$checkLat = $lat ?? (float)$geo['lat'];
$checkLng = $lng ?? (float)$geo['lng'];
$zone = findContainingZone($pdo, $checkLat, $checkLng, true);

$geo['in_service_zone'] = $zone !== null;
$geo['zone'] = $zone ? ['id' => $zone['id'], 'zone_code' => $zone['zone_code'], 'name' => $zone['name']] : null;
$geo['cached'] = $cached;

sendResponse(true, 'Geocode resolved successfully.', $geo);
