<?php
/**
 * User App: Secure Google Places Autocomplete Proxy (Places API New)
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
$country = strtoupper((string)($cfg['country'] ?? 'IN'));
$language = $cfg['language'] ?? 'en';

$cacheKey = hash('sha256', "ac_v1|$country|$language|" . mb_strtolower($query) . "|$lat|$lng");
$cached = mapsCacheGet($pdo, $cacheKey);
if ($cached !== null) {
    sendResponse(true, 'Places fetched successfully (cached).', ['predictions' => $cached, 'cached' => true]);
}

$payload = [
    'input'               => $query,
    'languageCode'        => $language,
    'includedRegionCodes' => [$country],
];
if ($lat !== null && $lng !== null) {
    $payload['locationBias'] = [
        'circle' => [
            'center' => ['latitude' => $lat, 'longitude' => $lng],
            'radius' => 50000.0,
        ],
    ];
}
if ($sessionToken !== '') {
    $payload['sessionToken'] = $sessionToken;
}

$res = googleMapsHttpPost(
    'https://places.googleapis.com/v1/places:autocomplete',
    $payload,
    ['X-Goog-Api-Key: ' . $cfg['api_key']]
);

if (!empty($res['error'])) {
    sendResponse(false, 'Google Places error: ' . ($res['error']['message'] ?? 'Request failed'), [
        'google_status' => $res['error']['status'] ?? 'ERROR',
    ], 502);
}

$predictions = [];
foreach ($res['suggestions'] ?? [] as $s) {
    $p = $s['placePrediction'] ?? null;
    if (!is_array($p)) {
        continue;
    }
    $fullText = (string)($p['text']['text'] ?? '');
    $fmt      = $p['structuredFormat'] ?? [];
    $predictions[] = [
        'place_id'       => (string)($p['placeId'] ?? ''),
        'description'    => $fullText,
        'main_text'      => (string)($fmt['mainText']['text'] ?? $fullText),
        'secondary_text' => (string)($fmt['secondaryText']['text'] ?? ''),
    ];
}

$ttl = (int)($cfg['cache_ttl_sec']['autocomplete'] ?? 1800);
mapsCacheSet($pdo, $cacheKey, 'autocomplete', $predictions, $ttl);

sendResponse(true, 'Places fetched successfully.', ['predictions' => $predictions, 'cached' => false]);
