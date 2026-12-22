<?php
/**
 * User App: Secure Google Directions API + Route Polyline & Zone Verification
 * Endpoint: POST /app/api/user/maps/directions
 * Body: {"pickup_lat": 22.5726, "pickup_lng": 88.3639, "drop_lat": 22.5535, "drop_lng": 88.3523}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rate_limit.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';
require_once __DIR__ . '/../../../../shared/maps_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$auth = authenticate($pdo, 'user');
checkRateLimit($pdo, 'maps_directions', (string)$auth['user_id'], 15, 60);

$input = getJsonInput();
$pLat = $input['pickup_lat'] ?? null;
$pLng = $input['pickup_lng'] ?? null;
$dLat = $input['drop_lat'] ?? null;
$dLng = $input['drop_lng'] ?? null;

if (!is_numeric($pLat) || !is_numeric($pLng) || !is_numeric($dLat) || !is_numeric($dLng)) {
    sendResponse(false, 'Valid pickup_lat, pickup_lng, drop_lat, and drop_lng are required.', null, 422);
}

$pickupLat = (float)$pLat;
$pickupLng = (float)$pLng;
$dropLat   = (float)$dLat;
$dropLng   = (float)$dLng;

$pickupZone = findContainingZone($pdo, $pickupLat, $pickupLng, true);
if ($pickupZone === null) {
    sendResponse(false, 'Sorry, GoJatra service is not available at this pickup location yet.', ['pickup_in_zone' => false], 422);
}

$dropZone  = findContainingZone($pdo, $dropLat, $dropLng, true);
$tripScope = $dropZone !== null ? 'local' : 'outstation';

$cfg = requireGoogleMapsApiKey();
$cacheKey = hash('sha256', sprintf('dir|%.4f,%.4f|%.4f,%.4f', $pickupLat, $pickupLng, $dropLat, $dropLng));
$route = mapsCacheGet($pdo, $cacheKey);
$cached = true;

if ($route === null) {
    $cached = false;
    $routeRes = computeGoogleRoute($cfg, $pickupLat, $pickupLng, $dropLat, $dropLng);
    if (empty($routeRes['ok'])) {
        sendResponse(false, 'Google Directions error: ' . ($routeRes['error'] ?? 'Route failed'), [
            'google_status' => $routeRes['status'] ?? 'ROUTE_ERROR',
        ], 502);
    }
    unset($routeRes['ok']);
    $route = $routeRes;
    mapsCacheSet($pdo, $cacheKey, 'directions', $route, (int)($cfg['cache_ttl_sec']['directions'] ?? 1800));
}

$route['trip_scope']  = $tripScope;
$route['pickup_zone'] = ['id' => $pickupZone['id'], 'zone_code' => $pickupZone['zone_code'], 'name' => $pickupZone['name']];
$route['drop_zone']   = $dropZone ? ['id' => $dropZone['id'], 'zone_code' => $dropZone['zone_code'], 'name' => $dropZone['name']] : null;
$route['cached']      = $cached;

sendResponse(true, 'Route calculated successfully.', $route);
