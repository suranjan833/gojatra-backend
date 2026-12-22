<?php
/**
 * User App: Dynamic Rate Chart API (City + Zone + Category)
 * Endpoint: GET /app/api/user/fares/rate_chart
 * Optional: ?city=Nadia&zone_id=0 or ?lat=22.57&lng=88.36
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';
require_once __DIR__ . '/../../../../shared/vehicle_helper.php';
require_once __DIR__ . '/../../../../shared/fare_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

try {
    ensureFareSchema($pdo);

    $city   = trim((string)($_GET['city'] ?? ''));
    $zoneId = isset($_GET['zone_id']) && is_numeric($_GET['zone_id']) ? (int)$_GET['zone_id'] : null;
    $zoneName = null;

    if (isset($_GET['lat'], $_GET['lng']) && is_numeric($_GET['lat']) && is_numeric($_GET['lng'])) {
        $zone = findContainingZone($pdo, (float)$_GET['lat'], (float)$_GET['lng'], true);
        if ($zone) {
            if ($city === '' && !empty($zone['city'])) {
                $city = (string)$zone['city'];
            }
            if ($zoneId === null) {
                $zoneId = (int)$zone['id'];
            }
            $zoneName = (string)$zone['name'];
        }
    }

    if ($city === '') {
        $city = 'Kolkata';
    }

    $slotInfo = getCurrentTimeSlot();
    $rateCol = match ($slotInfo['slot']) {
        'morning'   => 'morning_rate_per_km',
        'afternoon' => 'afternoon_rate_per_km',
        'evening'   => 'evening_rate_per_km',
        default     => 'night_rate_per_km',
    };

    $categories = fetchVehicleCategories($pdo, false, ['exclude_coming_soon' => 1]);
    $chart = [];

    foreach ($categories as $cat) {
        $slug = (string)($cat['slug'] ?? '');
        if ($slug === '' || !isVehicleEnabledInCity($pdo, $city, $slug, $zoneId)) {
            continue;
        }
        $rule = resolveFareRule($pdo, $slug, $city, $zoneId);
        if (!$rule) {
            continue;
        }

        $chart[] = [
            'vehicle_type'           => $slug,
            'vehicle_name'           => $cat['name'],
            'capacity'               => (int)$cat['capacity'],
            'city'                   => $rule['city'] !== '' ? $rule['city'] : $city,
            'zone_id'                => (int)$rule['zone_id'],
            'current_slot'           => $slotInfo['label'],
            'base_fare'              => (float)$rule['base_fare'],
            'base_distance_km'       => (float)$rule['base_distance_km'],
            'per_km_rate'            => (float)$rule[$rateCol],
            'morning_rate_per_km'    => (float)$rule['morning_rate_per_km'],
            'afternoon_rate_per_km'  => (float)$rule['afternoon_rate_per_km'],
            'evening_rate_per_km'    => (float)$rule['evening_rate_per_km'],
            'night_rate_per_km'      => (float)$rule['night_rate_per_km'],
            'outstation_rate_per_km' => $rule['outstation_rate_per_km'] !== null ? (float)$rule['outstation_rate_per_km'] : null,
            'waiting_charge_per_min' => (float)($rule['waiting_charge_per_min'] ?? 0.0),
            'free_wait_minutes'      => (int)($rule['free_wait_minutes'] ?? 3),
            'max_surge_cap'          => (float)($rule['max_surge_cap'] ?? 2.0),
            'cancellation_fee'       => (float)($rule['cancellation_fee'] ?? 0.0),
            'minimum_fare'           => (float)$rule['minimum_fare'],
            'gst_percent'            => (float)$rule['gst_percent'],
        ];
    }

    sendResponse(true, 'Rate chart fetched successfully.', [
        'city'              => $city,
        'zone_id'           => $zoneId,
        'zone_name'         => $zoneName,
        'current_time_slot' => $slotInfo,
        'rate_chart'        => $chart,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
