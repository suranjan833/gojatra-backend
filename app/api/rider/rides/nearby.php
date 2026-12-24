<?php
/**
 * Rider App: Fetch Nearby Searching Rides Matching Rider Vehicle
 * Endpoint: GET /app/api/rider/rides/nearby
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/fare_helper.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';
require_once __DIR__ . '/../../../../shared/vehicle_helper.php';
require_once __DIR__ . '/../../../../shared/review_helper.php';
require_once __DIR__ . '/../../../../shared/notification_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

$auth = authenticate($pdo, 'rider');
$riderId = (int)$auth['user_id'];

try {
    ensureReviewSchema($pdo);
    $profStmt = $pdo->prepare('
        SELECT u.phone, rp.vehicle_type, rp.vehicle_model, rp.is_online, rp.is_verified, rp.kyc_status, rp.current_lat, rp.current_lng
        FROM rider_profiles rp
        JOIN users u ON rp.user_id = u.id
        WHERE rp.user_id = ? LIMIT 1
    ');
    $profStmt->execute([$riderId]);
    $prof = $profStmt->fetch();

    if (!$prof || $prof['kyc_status'] !== 'approved' || !(int)$prof['is_verified']) {
        sendResponse(false, 'KYC approval required to view ride requests.', null, 403);
    }
    if (!(int)$prof['is_online']) {
        sendResponse(true, 'Rider is offline.', ['is_online' => false, 'rides' => []]);
    }

    $demoMode = isDemoModeEnabled($pdo);
    $digitsPhone = preg_replace('/\D+/', '', (string)($prof['phone'] ?? ''));
    if ($demoMode && strlen($digitsPhone) >= 10 && substr($digitsPhone, -10) === '2222222222') {
        $rLat = 22.6968;
        $rLng = 88.4526;
    } else {
        $rLat = $prof['current_lat'] !== null ? (float)$prof['current_lat'] : null;
        $rLng = $prof['current_lng'] !== null ? (float)$prof['current_lng'] : null;
    }

    $eligibleTypes = getEligibleRideVehicleTypes(
        (string)($prof['vehicle_type'] ?? ''),
        $prof['vehicle_model'] ?? null
    );
    if (empty($eligibleTypes)) {
        sendResponse(true, 'Nearby ride requests fetched.', ['is_online' => true, 'rides' => []]);
    }
    $placeholders = implode(',', array_fill(0, count($eligibleTypes), '?'));
    $stmt = $pdo->prepare("
        SELECT r.*, u.name AS customer_name, u.phone AS customer_phone, COALESCE(u.rating, 5.00) AS customer_rating
        FROM rides r
        JOIN users u ON r.user_id = u.id
        WHERE r.status = 'searching' AND LOWER(r.vehicle_type) IN ($placeholders)
        ORDER BY r.id DESC
        LIMIT 25
    ");
    $stmt->execute($eligibleTypes);

    $rides = [];
    foreach ($stmt->fetchAll() as $row) {
        $pLat = (float)$row['pickup_lat'];
        $pLng = (float)$row['pickup_lng'];
        $zone = findContainingZone($pdo, $pLat, $pLng, true);
        $dispatch = getCityDispatchSettings($pdo, $zone['city'] ?? null);
        $effectiveRadiusKm = $demoMode
            ? max(300.0, (float)$dispatch['pickup_radius_km'])
            : (float)$dispatch['pickup_radius_km'];

        $pickupKm = ($rLat !== null && $rLng !== null)
            ? haversineDistanceKm($rLat, $rLng, $pLat, $pLng)
            : null;
        if ($pickupKm !== null && $pickupKm > $effectiveRadiusKm) {
            continue;
        }
        $rides[] = [
            'id'                    => (int)$row['id'],
            'ride_id'               => (int)$row['id'],
            'ride_code'             => $row['ride_code'],
            'trip_scope'            => $row['trip_scope'],
            'vehicle_type'          => $row['vehicle_type'],
            'service_type'          => ucwords(str_replace('_', ' ', (string)$row['vehicle_type'])),
            'customer_name'         => $row['customer_name'],
            'passenger_name'        => $row['customer_name'],
            'customer_phone'        => $row['customer_phone'],
            'passenger_phone'       => $row['customer_phone'],
            'passenger_rating'      => (float)($row['customer_rating'] ?? 5.0),
            'pickup_address'        => $row['pickup_address'],
            'pickup_lat'            => $pLat,
            'pickup_lng'            => $pLng,
            'drop_address'          => $row['drop_address'],
            'dropoff_address'       => $row['drop_address'],
            'drop_lat'              => (float)$row['drop_lat'],
            'drop_lng'              => (float)$row['drop_lng'],
            'distance_km'           => (float)$row['distance_km'],
            'trip_distance_km'      => (float)$row['distance_km'],
            'duration_minutes'      => (int)$row['duration_minutes'],
            'trip_duration_minutes' => (int)$row['duration_minutes'],
            'estimated_fare'        => (float)$row['estimated_fare'],
            'fare'                  => (float)$row['estimated_fare'],
            'payment_mode'          => $row['payment_mode'],
            'payment_method'        => strtoupper((string)($row['payment_mode'] ?? 'Cash')),
            'pickup_away_km'        => $pickupKm,
            'pickup_distance_km'    => $pickupKm ?? 0.5,
            'pickup_eta_minutes'    => $pickupKm !== null ? max(2, (int)ceil($pickupKm * 3)) : 3,
            'timeout_seconds'       => $dispatch['request_timeout_sec'],
            'pickup_radius_km'      => $effectiveRadiusKm,
            'demo_mode'             => $demoMode,
            'created_at'            => $row['created_at'],
        ];
    }

    sendResponse(true, 'Nearby ride requests fetched.', ['is_online' => true, 'rides' => $rides]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
