<?php
/**
 * User App: List User's Active (Ongoing) & Completed Rides
 * Endpoint: GET /app/api/user/rides/list
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/fare_helper.php';
require_once __DIR__ . '/../../../../shared/rider_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

$auth   = authenticate($pdo, 'user');
$userId = (int)$auth['user_id'];

try {
    ensureRidesSchema($pdo);
    ensureRiderUpiQrColumns($pdo);

    $stmt = $pdo->prepare('
        SELECT r.*,
               ru.name AS rider_name,
               ru.phone AS rider_phone,
               rp.vehicle_number,
               rp.vehicle_model,
               rp.rating AS rider_rating,
               rp.upi_id AS rider_upi_id,
               rp.upi_qr_path AS rider_upi_qr_path
        FROM rides r
        LEFT JOIN users ru ON r.rider_id = ru.id
        LEFT JOIN rider_profiles rp ON r.rider_id = rp.user_id
        WHERE r.user_id = ?
        ORDER BY r.id DESC
        LIMIT 50
    ');
    $stmt->execute([$userId]);

    $active    = [];
    $completed = [];
    $cancelled = [];

    foreach ($stmt->fetchAll() as $row) {
        $status = strtolower((string)($row['status'] ?? 'searching'));
        $item = [
            'ride_id'          => (int)$row['id'],
            'ride_code'        => (string)($row['ride_code'] ?: ('GJ-' . $row['id'])),
            'status'           => $status,
            'vehicle_type'     => (string)($row['vehicle_type'] ?? 'bike'),
            'pickup_address'   => (string)($row['pickup_address'] ?? ''),
            'pickup_lat'       => (float)($row['pickup_lat'] ?? 0),
            'pickup_lng'       => (float)($row['pickup_lng'] ?? 0),
            'drop_address'     => (string)($row['drop_address'] ?? ''),
            'drop_lat'         => (float)($row['drop_lat'] ?? 0),
            'drop_lng'         => (float)($row['drop_lng'] ?? 0),
            'distance_km'      => (float)($row['distance_km'] ?? 0),
            'duration_minutes' => (int)($row['duration_minutes'] ?? 0),
            'base_fare'        => (float)($row['base_fare'] ?? 0),
            'distance_fare'    => (float)($row['distance_fare'] ?? 0),
            'gst_amount'       => (float)($row['gst_amount'] ?? 0),
            'estimated_fare'   => (float)($row['estimated_fare'] ?? 0),
            'final_fare'       => $row['final_fare'] !== null ? (float)$row['final_fare'] : null,
            'payment_mode'     => (string)($row['payment_mode'] ?? 'cash'),
            'start_otp'        => (string)($row['start_otp'] ?? ''),
            'driver_name'      => (string)($row['rider_name'] ?? 'Assigning Captain'),
            'driver_phone'     => (string)($row['rider_phone'] ?? ''),
            'vehicle_number'   => (string)($row['vehicle_number'] ?? ''),
            'vehicle_model'    => (string)($row['vehicle_model'] ?? ''),
            'driver_rating'    => $row['rider_rating'] !== null ? (float)$row['rider_rating'] : 5.0,
            'upi_id'           => (string)($row['rider_upi_id'] ?? ''),
            'upi_qr_url'       => buildRiderAssetUrl($row['rider_upi_qr_path'] ?? null),
            'created_at'       => $row['created_at'] ?? null,
        ];

        if (in_array($status, ['searching', 'accepted', 'arrived', 'in_progress'], true)) {
            $active[] = $item;
        } elseif ($status === 'completed') {
            $completed[] = $item;
        } else {
            $cancelled[] = $item;
        }
    }

    sendResponse(true, 'Rides fetched successfully.', [
        'active_rides'    => $active,
        'completed_rides' => $completed,
        'cancelled_rides' => $cancelled,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
