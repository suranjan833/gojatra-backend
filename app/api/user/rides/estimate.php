<?php
/**
 * User App: Dynamic Fare Estimate API (Connected to Admin Zones, Fare Rules & Promos)
 * Endpoint: POST /app/api/user/rides/estimate
 * Body: {"pickup_lat": 22.5726, "pickup_lng": 88.3639, "drop_lat": 22.5535, "drop_lng": 88.3523, "promo_code": "FIRST75"}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rate_limit.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';
require_once __DIR__ . '/../../../../shared/city_helper.php';
require_once __DIR__ . '/../../../../shared/vehicle_helper.php';
require_once __DIR__ . '/../../../../shared/maps_helper.php';
require_once __DIR__ . '/../../../../shared/fare_helper.php';
require_once __DIR__ . '/../../../../shared/offer_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$auth = authenticate($pdo, 'user');
$userId = (int)$auth['user_id'];
checkRateLimit($pdo, 'user_ride_estimate', (string)$userId, 25, 60);

$input     = getJsonInput();
$pLat      = $input['pickup_lat'] ?? null;
$pLng      = $input['pickup_lng'] ?? null;
$dLat      = $input['drop_lat'] ?? null;
$dLng      = $input['drop_lng'] ?? null;
$promoCode = strtoupper(trim((string)($input['promo_code'] ?? $input['coupon_code'] ?? '')));

if (!is_numeric($pLat) || !is_numeric($pLng) || !is_numeric($dLat) || !is_numeric($dLng)) {
    sendResponse(false, 'Valid pickup_lat, pickup_lng, drop_lat, and drop_lng are required.', null, 422);
}

$pickupLat = (float)$pLat;
$pickupLng = (float)$pLng;
$dropLat   = (float)$dLat;
$dropLng   = (float)$dLng;

try {
    $pickupPincode = $input['pickup_pincode'] ?? $input['pincode'] ?? null;
    if (!isPincodeServiceable($pdo, $pickupPincode)) {
        sendResponse(false, 'Sorry, GoJatra service is currently disabled in this pincode.', ['service_available' => false, 'pincode_blocked' => true], 422);
    }

    $pickupZone = findContainingZone($pdo, $pickupLat, $pickupLng, true);
    if ($pickupZone === null) {
        sendResponse(false, 'Sorry, GoJatra service is not available at this pickup location yet.', ['service_available' => false], 422);
    }

    $dropZone  = findContainingZone($pdo, $dropLat, $dropLng, true);
    $tripScope = $dropZone !== null ? 'local' : 'outstation';

    $route      = getRouteDistanceAndDuration($pdo, $pickupLat, $pickupLng, $dropLat, $dropLng, 'DRIVE');
    $routeTwoWheeler = null;
    $distanceKm = (float)$route['distance_km'];
    $slotInfo   = getCurrentTimeSlot();
    $pendingDue = getUserPendingDue($pdo, $userId);

    $offerRow = null;
    if ($promoCode !== '') {
        $oStmt = $pdo->prepare('SELECT * FROM offers_promos WHERE code = ? LIMIT 1');
        $oStmt->execute([$promoCode]);
        $offerRow = $oStmt->fetch() ?: null;
    }

    $vehicles = [];
    $pickupCity = $pickupZone['city'] ?? null;
    $pickupZoneId = isset($pickupZone['id']) ? (int)$pickupZone['id'] : null;

    ensureVehicleCategoryColumns($pdo);

    $catsStmt = $pdo->query('
        SELECT *
        FROM vehicle_categories
        WHERE is_active = 1 AND is_coming_soon = 0
        ORDER BY id ASC
    ');
    $candidateSlugs = $catsStmt->fetchAll();

    foreach ($candidateSlugs as $cat) {
        $vSlug = (string)$cat['slug'];
        if (!isVehicleEnabledInCity($pdo, $pickupCity, $vSlug, $pickupZoneId)) {
            continue;
        }
        $rule = resolveFareRule($pdo, $vSlug, $pickupCity, $pickupZoneId);
        if (!$rule) {
            continue;
        }
        $rule['vehicle_name'] = $cat['name'];
        $rule['vehicle_description'] = $cat['description'] ?? '';
        $rule['icon_name'] = $cat['icon_name'] ?? 'car';
        $rule['icon_image'] = buildVehicleIconUrl($cat['icon_image'] ?? ($cat['icon_name'] ?? null));
        $rule['capacity'] = (int)($cat['capacity'] ?? 4);
        $lowerSlug = strtolower($vSlug);
        $isTwoWheeler = str_contains($lowerSlug, 'bike') || str_contains($lowerSlug, 'scooty') || str_contains($lowerSlug, 'ev') || str_contains($lowerSlug, 'electric');
        if ($isTwoWheeler) {
            if ($routeTwoWheeler === null) {
                $routeTwoWheeler = getRouteDistanceAndDuration($pdo, $pickupLat, $pickupLng, $dropLat, $dropLng, 'TWO_WHEELER');
            }
            $vehicleRoute = $routeTwoWheeler;
        } else {
            $vehicleRoute = $route;
        }
        $vehicleDistKm   = (float)($vehicleRoute['distance_km'] ?? $distanceKm);
        $vehicleTripMins = max(1, (int)($vehicleRoute['duration_minutes'] ?? ($route['duration_minutes'] ?? 5)));

        $fare = calculateDynamicFare($rule, $vehicleDistKm, $tripScope, $slotInfo);
        $discountAmt = 0.0;
        $promoStatus = null;

        if ($offerRow !== null) {
            $check = checkOfferEligibility($pdo, $offerRow, $userId, 'user', $fare['total_fare'], $rule['vehicle_type']);
            if ($check['eligible']) {
                $discountAmt = $check['discount_amount'];
                $promoStatus = 'applied';
            } else {
                $promoStatus = $check['reason'];
            }
        }

        $finalPayable = round(max(0.0, round($fare['total_fare'] - $discountAmt, 2)) + $pendingDue, 2);

        $vehicles[] = [
            'vehicle_type'          => $rule['vehicle_type'],
            'vehicle_name'          => $rule['vehicle_name'] ?? ucfirst($rule['vehicle_type']),
            'description'           => $rule['vehicle_description'] ?? '',
            'icon_name'             => $rule['icon_name'] ?? 'car',
            'icon_image'            => $rule['icon_image'] ?? null,
            'capacity'              => isset($rule['capacity']) ? (int)$rule['capacity'] : 4,
            'eta_minutes'           => null,
            'eta_is_realtime'       => false,
            'trip_duration_minutes' => $vehicleTripMins,
            'time_slot'        => $fare['time_slot'],
            'time_slot_label'  => $fare['time_slot_label'],
            'base_fare'        => $fare['base_fare'],
            'base_distance_km' => $fare['base_distance_km'],
            'extra_km'         => $fare['extra_km'],
            'per_km_rate'      => $fare['per_km_rate'],
            'distance_fare'    => $fare['distance_fare'],
            'subtotal'         => $fare['subtotal'],
            'gst_percent'      => $fare['gst_percent'],
            'gst_amount'       => $fare['gst_amount'],
            'estimated_fare'   => $fare['total_fare'],
            'discount_amount'  => $discountAmt,
            'pending_due_added'=> $pendingDue,
            'final_fare'       => $finalPayable,
            'promo_status'     => $promoStatus,
        ];
    }

    if (empty($vehicles)) {
        sendResponse(false, 'Sorry, we will be available soon in your area.', [
            'service_available' => false,
            'trip_scope'        => $tripScope,
            'pickup_zone'       => ['id' => $pickupZone['id'], 'zone_code' => $pickupZone['zone_code'], 'name' => $pickupZone['name']],
            'drop_zone'         => $dropZone ? ['id' => $dropZone['id'], 'zone_code' => $dropZone['zone_code'], 'name' => $dropZone['name']] : null,
            'route'             => $route,
            'vehicles'          => [],
        ], 422);
    }

    sendResponse(true, 'Fare estimate calculated successfully.', [
        'service_available' => true,
        'trip_scope'        => $tripScope,
        'pending_due'       => $pendingDue,
        'pickup_zone'       => ['id' => $pickupZone['id'], 'zone_code' => $pickupZone['zone_code'], 'name' => $pickupZone['name']],
        'drop_zone'         => $dropZone ? ['id' => $dropZone['id'], 'zone_code' => $dropZone['zone_code'], 'name' => $dropZone['name']] : null,
        'route'             => $route,
        'vehicles'          => $vehicles,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
