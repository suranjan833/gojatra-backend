<?php
/**
 * Shared Helper for Dynamic Admin Fare Calculation & Route Distance
 */

function getCurrentTimeSlot(): array
{
    $hour = (int)date('G');
    if ($hour >= 6 && $hour < 12) {
        return ['slot' => 'morning', 'label' => 'Morning Rate'];
    }
    if ($hour >= 12 && $hour < 17) {
        return ['slot' => 'afternoon', 'label' => 'Afternoon / Off-Peak Rate'];
    }
    if ($hour >= 17 && $hour < 22) {
        return ['slot' => 'evening', 'label' => 'Evening Rate'];
    }
    return ['slot' => 'night', 'label' => 'Night Rate'];
}

function haversineDistanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $earthKm = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return round(2 * $earthKm * asin(min(1.0, sqrt($a))), 2);
}

function getRouteDistanceAndDuration(
    PDO $pdo,
    float $pLat,
    float $pLng,
    float $dLat,
    float $dLng
): array {
    $cfg = function_exists('getGoogleMapsConfig') ? getGoogleMapsConfig() : ['api_key' => ''];
    if (!empty($cfg['api_key']) && function_exists('googleMapsHttpGet')) {
        $cacheKey = hash('sha256', sprintf('dir|%.4f,%.4f|%.4f,%.4f', $pLat, $pLng, $dLat, $dLng));
        $cached = mapsCacheGet($pdo, $cacheKey);
        if ($cached !== null) {
            $cached['source'] = 'google_directions_cached';
            return $cached;
        }
        $url = 'https://maps.googleapis.com/maps/api/directions/json?' . http_build_query([
            'origin'      => "$pLat,$pLng",
            'destination' => "$dLat,$dLng",
            'mode'        => 'driving',
            'key'         => $cfg['api_key'],
        ]);
        $res = googleMapsHttpGet($url);
        if (($res['status'] ?? '') === 'OK' && !empty($res['routes'][0]['legs'][0])) {
            $leg = $res['routes'][0]['legs'][0];
            $encoded = (string)($res['routes'][0]['overview_polyline']['points'] ?? '');
            $distM = (int)($leg['distance']['value'] ?? 0);
            $durSec = (int)($leg['duration']['value'] ?? 0);
            $route = [
                'distance_km'      => round($distM / 1000, 2),
                'duration_minutes' => max(1, (int)ceil($durSec / 60)),
                'distance_text'    => $leg['distance']['text'] ?? '',
                'duration_text'    => $leg['duration']['text'] ?? '',
                'polyline'         => $encoded,
                'points'           => $encoded !== '' ? decodeGooglePolyline($encoded) : [],
                'source'           => 'google_directions',
            ];
            mapsCacheSet($pdo, $cacheKey, 'directions', $route, (int)($cfg['cache_ttl_sec']['directions'] ?? 300));
            return $route;
        }
    }

    $straightKm = haversineDistanceKm($pLat, $pLng, $dLat, $dLng);
    $roadKm = max(0.5, round($straightKm * 1.25, 2));
    $durationMin = max(2, (int)ceil(($roadKm / 25.0) * 60));
    return [
        'distance_km'      => $roadKm,
        'duration_minutes' => $durationMin,
        'distance_text'    => "$roadKm km",
        'duration_text'    => "$durationMin mins",
        'polyline'         => '',
        'points'           => [
            ['lat' => $pLat, 'lng' => $pLng],
            ['lat' => $dLat, 'lng' => $dLng],
        ],
        'source'           => 'haversine_fallback',
    ];
}

function calculateDynamicFare(
    array $rule,
    float $distanceKm,
    string $tripScope = 'local',
    ?array $slotInfo = null
): array {
    $slotInfo = $slotInfo ?? getCurrentTimeSlot();
    $slot = $slotInfo['slot'];

    $baseFare = (float)$rule['base_fare'];
    $baseKm   = (float)$rule['base_distance_km'];
    $rateCol  = match ($slot) {
        'morning'   => 'morning_rate_per_km',
        'afternoon' => 'afternoon_rate_per_km',
        'evening'   => 'evening_rate_per_km',
        default     => 'night_rate_per_km',
    };
    $perKmRate = (float)$rule[$rateCol];

    if ($tripScope === 'outstation' && !empty($rule['outstation_rate_per_km'])) {
        $perKmRate = max($perKmRate, (float)$rule['outstation_rate_per_km']);
    }

    $extraKm      = max(0.0, round($distanceKm - $baseKm, 2));
    $distanceFare = round($extraKm * $perKmRate, 2);
    $subtotal     = max((float)($rule['minimum_fare'] ?? $baseFare), round($baseFare + $distanceFare, 2));
    $gstPercent   = (float)($rule['gst_percent'] ?? 5.00);
    $gstAmount    = round(($subtotal * $gstPercent) / 100, 2);
    $totalFare    = round($subtotal + $gstAmount, 2);

    return [
        'time_slot'        => $slot,
        'time_slot_label'  => $slotInfo['label'],
        'base_fare'        => $baseFare,
        'base_distance_km' => $baseKm,
        'extra_km'         => $extraKm,
        'per_km_rate'      => $perKmRate,
        'distance_fare'    => $distanceFare,
        'subtotal'         => $subtotal,
        'gst_percent'      => $gstPercent,
        'gst_amount'       => $gstAmount,
        'total_fare'       => $totalFare,
    ];
}

function formatFareRuleRow(array $row): array
{
    return [
        'id'                     => isset($row['id']) ? (int)$row['id'] : null,
        'vehicle_category_id'    => isset($row['vehicle_category_id']) ? (int)$row['vehicle_category_id'] : null,
        'vehicle_type'           => $row['vehicle_type'],
        'vehicle_name'           => $row['vehicle_name'] ?? ucfirst((string)$row['vehicle_type']),
        'base_fare'              => (float)$row['base_fare'],
        'base_distance_km'       => (float)$row['base_distance_km'],
        'morning_rate_per_km'    => (float)$row['morning_rate_per_km'],
        'afternoon_rate_per_km'  => (float)$row['afternoon_rate_per_km'],
        'evening_rate_per_km'    => (float)$row['evening_rate_per_km'],
        'night_rate_per_km'      => (float)$row['night_rate_per_km'],
        'outstation_rate_per_km' => $row['outstation_rate_per_km'] !== null ? (float)$row['outstation_rate_per_km'] : null,
        'gst_percent'            => (float)$row['gst_percent'],
        'minimum_fare'           => (float)$row['minimum_fare'],
        'is_active'              => (bool)$row['is_active'],
    ];
}
