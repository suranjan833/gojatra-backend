<?php
/**
 * User App: Live Ride Status API
 * Endpoint: GET /app/api/user/rides/status?ride_id=1 (or omits ride_id for latest active ride)
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rider_helper.php';
require_once __DIR__ . '/../../../../shared/fare_helper.php';
require_once __DIR__ . '/../../../../shared/review_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

$auth = authenticate($pdo, 'user');
$userId = (int)$auth['user_id'];
$rideId = !empty($_GET['ride_id']) ? (int)$_GET['ride_id'] : 0;

try {
    ensureRidesSchema($pdo);
    ensureRiderUpiQrColumns($pdo);
    ensureReviewSchema($pdo);
    $sql = '
        SELECT r.*,
               ru.name AS rider_name, ru.phone AS rider_phone,
               rp.vehicle_number, rp.vehicle_model, rp.vehicle_color,
               rp.rating AS rider_rating, rp.total_rides AS rider_total_rides,
               rp.current_lat AS rider_lat, rp.current_lng AS rider_lng, rp.selfie_path AS rider_photo,
               rp.upi_id AS rider_upi_id, rp.upi_qr_path AS rider_upi_qr_path,
               rr_u.rating AS given_user_rating, rr_u.review AS given_user_review, rr_u.tags AS given_user_tags
        FROM rides r
        LEFT JOIN users ru ON r.rider_id = ru.id
        LEFT JOIN rider_profiles rp ON r.rider_id = rp.user_id
        LEFT JOIN ride_reviews rr_u ON rr_u.ride_id = r.id AND rr_u.reviewer_role = "user"
        WHERE r.user_id = ?
    ';
    $params = [$userId];
    if ($rideId > 0) {
        $sql .= ' AND r.id = ? LIMIT 1';
        $params[] = $rideId;
    } else {
        $sql .= ' ORDER BY r.id DESC LIMIT 1';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $ride = $stmt->fetch();

    if (!$ride) {
        sendResponse(false, 'Ride not found.', null, 404);
    }

    sendResponse(true, 'Ride status fetched.', [
        'ride_id'          => (int)$ride['id'],
        'ride_code'        => $ride['ride_code'],
        'status'           => $ride['status'],
        'trip_scope'       => $ride['trip_scope'],
        'vehicle_type'     => $ride['vehicle_type'],
        'pickup_address'   => $ride['pickup_address'],
        'pickup_lat'       => (float)$ride['pickup_lat'],
        'pickup_lng'       => (float)$ride['pickup_lng'],
        'drop_address'     => $ride['drop_address'],
        'drop_lat'         => (float)$ride['drop_lat'],
        'drop_lng'         => (float)$ride['drop_lng'],
        'distance_km'      => (float)$ride['distance_km'],
        'duration_minutes' => (int)$ride['duration_minutes'],
        'estimated_fare'   => (float)$ride['estimated_fare'],
        'final_fare'       => $ride['final_fare'] !== null ? (float)$ride['final_fare'] : null,
        'payment_mode'     => $ride['payment_mode'],
        'start_otp'        => $ride['start_otp'],
        'user_rating'      => $ride['given_user_rating'] !== null ? (float)$ride['given_user_rating'] : null,
        'user_review'      => (string)($ride['given_user_review'] ?? ''),
        'user_review_tags' => (string)($ride['given_user_tags'] ?? ''),
        'captain'          => $ride['rider_id'] ? [
            'id'             => (int)$ride['rider_id'],
            'name'           => $ride['rider_name'],
            'phone'          => $ride['rider_phone'],
            'vehicle_number' => $ride['vehicle_number'],
            'vehicle_model'  => $ride['vehicle_model'],
            'vehicle_color'  => $ride['vehicle_color'],
            'rating'         => $ride['rider_rating'] !== null ? (float)$ride['rider_rating'] : 5.0,
            'total_rides'    => (int)($ride['rider_total_rides'] ?? 0),
            'current_lat'    => $ride['rider_lat'] !== null ? (float)$ride['rider_lat'] : null,
            'current_lng'    => $ride['rider_lng'] !== null ? (float)$ride['rider_lng'] : null,
            'photo'          => buildRiderAssetUrl($ride['rider_photo'] ?? null),
            'upi_id'         => $ride['rider_upi_id'] ?? '',
            'upi_qr_url'     => buildRiderAssetUrl($ride['rider_upi_qr_path'] ?? null),
        ] : null,
        'created_at'       => $ride['created_at'],
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
