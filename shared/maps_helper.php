<?php
/**
 * Shared Helper for Secure Google Maps API Proxy, Caching & Polyline Decoding
 */

function getGoogleMapsConfig(): array
{
    $localFile = __DIR__ . '/../config/google_maps.php';
    if (file_exists($localFile)) {
        $cfg = require $localFile;
        if (is_array($cfg) && !empty($cfg['api_key'])) {
            return $cfg;
        }
    }
    $fallback = require __DIR__ . '/../config/google_maps.example.php';
    return is_array($fallback) ? $fallback : ['api_key' => ''];
}

function requireGoogleMapsApiKey(): array
{
    $cfg = getGoogleMapsConfig();
    if (empty($cfg['api_key'])) {
        sendResponse(
            false,
            'Google Maps API key is not configured on the server (config/google_maps.php or GOOGLE_MAPS_API_KEY).',
            null,
            503
        );
    }
    return $cfg;
}

function mapsCacheGet(PDO $pdo, string $cacheKey): ?array
{
    try {
        $stmt = $pdo->prepare('SELECT response_json FROM maps_api_cache WHERE cache_key = ? AND expires_at > NOW() LIMIT 1');
        $stmt->execute([$cacheKey]);
        $row = $stmt->fetch();
        if ($row && !empty($row['response_json'])) {
            $decoded = json_decode($row['response_json'], true);
            return is_array($decoded) ? $decoded : null;
        }
    } catch (PDOException $e) {
        return null;
    }
    return null;
}

function mapsCacheSet(PDO $pdo, string $cacheKey, string $type, array $payload, int $ttlSec): void
{
    try {
        $expiresAt = date('Y-m-d H:i:s', time() + max(60, $ttlSec));
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $pdo->prepare('
            INSERT INTO maps_api_cache (cache_key, endpoint_type, response_json, expires_at)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE response_json = VALUES(response_json), expires_at = VALUES(expires_at)
        ')->execute([$cacheKey, $type, $json, $expiresAt]);
    } catch (PDOException $e) {
        // Cache failure should not break map response
    }
}

function googleMapsHttpGet(string $url, array $headers = []): array
{
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
    ];
    if (!empty($headers)) {
        $opts[CURLOPT_HTTPHEADER] = $headers;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false || $code >= 500) {
        return ['status' => 'HTTP_ERROR', 'error_message' => $err ?: "HTTP $code", '_http_code' => $code];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return ['status' => 'INVALID_JSON', '_http_code' => $code];
    }
    $decoded['_http_code'] = $code;
    return $decoded;
}

function googleMapsHttpPost(string $url, array $payload, array $headers = []): array
{
    $ch = curl_init($url);
    $allHeaders = array_merge(['Content-Type: application/json'], $headers);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER     => $allHeaders,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false || $code >= 500) {
        return ['status' => 'HTTP_ERROR', 'error_message' => $err ?: "HTTP $code", '_http_code' => $code];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return ['status' => 'INVALID_JSON', '_http_code' => $code];
    }
    $decoded['_http_code'] = $code;
    return $decoded;
}

function computeGoogleRoute(
    array $cfg,
    float $pLat,
    float $pLng,
    float $dLat,
    float $dLng,
    string $travelMode = 'DRIVE'
): array {
    $mode = strtoupper(trim($travelMode));
    if (!in_array($mode, ['DRIVE', 'TWO_WHEELER'], true)) {
        $mode = 'DRIVE';
    }
    $payload = [
        'origin'            => ['location' => ['latLng' => ['latitude' => $pLat, 'longitude' => $pLng]]],
        'destination'       => ['location' => ['latLng' => ['latitude' => $dLat, 'longitude' => $dLng]]],
        'travelMode'        => $mode,
        'routingPreference' => 'TRAFFIC_AWARE',
    ];

    $res = googleMapsHttpPost(
        'https://routes.googleapis.com/directions/v2:computeRoutes',
        $payload,
        [
            'X-Goog-Api-Key: ' . $cfg['api_key'],
            'X-Goog-FieldMask: routes.duration,routes.distanceMeters,routes.polyline.encodedPolyline',
        ]
    );

    if (!empty($res['error']) || empty($res['routes'][0])) {
        $errMsg = $res['error']['message'] ?? $res['error_message'] ?? 'No route found.';
        return ['ok' => false, 'error' => $errMsg, 'status' => $res['error']['status'] ?? ($res['status'] ?? 'ROUTE_ERROR')];
    }

    $r       = $res['routes'][0];
    $distM   = (int)($r['distanceMeters'] ?? 0);
    $durStr  = (string)($r['duration'] ?? '0s');
    $durSec  = (int)rtrim($durStr, 's');
    $encoded = (string)($r['polyline']['encodedPolyline'] ?? '');

    $distKm = round($distM / 1000, 2);
    $durMin = max(1, (int)ceil($durSec / 60));

    return [
        'ok'               => true,
        'distance_meters'  => $distM,
        'distance_km'      => $distKm,
        'distance_text'    => $distKm . ' km',
        'duration_seconds' => $durSec,
        'duration_minutes' => $durMin,
        'duration_text'    => $durMin . ' mins',
        'start_address'    => '',
        'end_address'      => '',
        'polyline'         => $encoded,
        'points'           => $encoded !== '' ? decodeGooglePolyline($encoded) : [],
    ];
}

function decodeGooglePolyline(string $encoded): array
{
    $points = [];
    $index = 0;
    $len = strlen($encoded);
    $lat = 0;
    $lng = 0;

    while ($index < $len) {
        $b = 0;
        $shift = 0;
        $result = 0;
        do {
            $b = ord($encoded[$index++]) - 63;
            $result |= ($b & 0x1f) << $shift;
            $shift += 5;
        } while ($b >= 0x20 && $index < $len);
        $dlat = ($result & 1) ? ~($result >> 1) : ($result >> 1);
        $lat += $dlat;

        $shift = 0;
        $result = 0;
        do {
            if ($index >= $len) {
                break 2;
            }
            $b = ord($encoded[$index++]) - 63;
            $result |= ($b & 0x1f) << $shift;
            $shift += 5;
        } while ($b >= 0x20);
        $dlng = ($result & 1) ? ~($result >> 1) : ($result >> 1);
        $lng += $dlng;

        $points[] = ['lat' => round($lat * 1e-5, 6), 'lng' => round($lng * 1e-5, 6)];
    }

    return $points;
}
