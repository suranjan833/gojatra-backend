<?php
/**
 * User App: Secure Google Places Autocomplete Proxy
 * Endpoint: GET /app/api/user/maps/places_autocomplete?input=salt+lake&lat=22.57&lng=88.36&sessiontoken=uuid
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rate_limit.php';
require_once __DIR__ . '/../../../../shared/maps_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

$auth = authenticate($pdo, 'user');
$userId = (int)$auth['user_id'];
checkRateLimit($pdo, 'maps_autocomplete', (string)$userId, 30, 60);

$query        = trim((string)($_GET['input'] ?? ''));
$lat          = isset($_GET['lat']) && is_numeric($_GET['lat']) ? round((float)$_GET['lat'], 3) : null;
$lng          = isset($_GET['lng']) && is_numeric($_GET['lng']) ? round((float)$_GET['lng'], 3) : null;
$sessionToken = trim((string)($_GET['sessiontoken'] ?? ''));

if (mb_strlen($query) < 3 || mb_strlen($query) > 120) {
    sendResponse(false, 'Search input must be between 3 and 120 characters.', null, 422);
}

$cfg = requireGoogleMapsApiKey();
$country = $cfg['country'] ?? 'in';
$language = $cfg['language'] ?? 'en';

$cacheKey = hash('sha256', "ac|$country|$language|" . mb_strtolower($query) . "|$lat|$lng");
$cached = mapsCacheGet($pdo, $cacheKey);
if ($cached !== null) {
    sendResponse(true, 'Places fetched successfully (cached).', ['predictions' => $cached, 'cached' => true]);
}

$params = [
    'input'      => $query,
    'key'        => $cfg['api_key'],
    'language'   => $language,
    'components' => "country:$country",
];
if ($lat !== null && $lng !== null) {
    $params['location'] = "$lat,$lng";
    $params['radius']   = 50000;
}
if ($sessionToken !== '') {
    $params['sessiontoken'] = $sessionToken;
}

$res = googleMapsHttpGet('https://maps.googleapis.com/maps/api/place/autocomplete/json?' . http_build_query($params));
$status = $res['status'] ?? 'UNKNOWN_ERROR';

if (!in_array($status, ['OK', 'ZERO_RESULTS'], true)) {
    sendResponse(false, 'Google Places error: ' . ($res['error_message'] ?? $status), ['google_status' => $status], 502);
}

$predictions = [];
foreach ($res['predictions'] ?? [] as $p) {
    $fmt = $p['structured_formatting'] ?? [];
    $predictions[] = [
        'place_id'       => $p['place_id'] ?? '',
        'description'    => $p['description'] ?? '',
        'main_text'      => $fmt['main_text'] ?? ($p['description'] ?? ''),
        'secondary_text' => $fmt['secondary_text'] ?? '',
    ];
}

$ttl = (int)($cfg['cache_ttl_sec']['autocomplete'] ?? 300);
mapsCacheSet($pdo, $cacheKey, 'autocomplete', $predictions, $ttl);

sendResponse(true, 'Places fetched successfully.', ['predictions' => $predictions, 'cached' => false]);
