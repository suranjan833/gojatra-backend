<?php
/**
 * Rider App: Accept Ride Request (Atomic Lock)
 * Endpoint: POST /app/api/rider/rides/accept
 * Body: {"ride_id": 1}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/vehicle_helper.php';
require_once __DIR__ . '/../../../../shared/notification_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$auth = authenticate($pdo, 'rider');
$riderId = (int)$auth['user_id'];

$input  = getJsonInput();
$rideId = (int)($input['ride_id'] ?? 0);
if ($rideId <= 0) {
    sendResponse(false, 'Valid ride_id is required.', null, 422);
}

try {
    $profStmt = $pdo->prepare('SELECT is_online, is_verified, kyc_status, vehicle_type, vehicle_model FROM rider_profiles WHERE user_id = ? LIMIT 1');
    $profStmt->execute([$riderId]);
    $prof = $profStmt->fetch();

    if (!$prof || $prof['kyc_status'] !== 'approved' || !(int)$prof['is_verified'] || !(int)$prof['is_online']) {
        sendResponse(false, 'You must be KYC-approved and ONLINE to accept rides.', null, 403);
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT * FROM rides WHERE id = ? FOR UPDATE');
    $stmt->execute([$rideId]);
    $ride = $stmt->fetch();

    if (!$ride) {
        $pdo->rollBack();
        sendResponse(false, 'Ride not found.', null, 404);
    }
    if ($ride['status'] !== 'searching') {
        $pdo->rollBack();
        sendResponse(false, 'This ride has already been taken or cancelled.', null, 409);
    }
    $eligibleTypes = getEligibleRideVehicleTypes(
        (string)($prof['vehicle_type'] ?? ''),
        $prof['vehicle_model'] ?? null
    );
    if (!in_array(strtolower(trim((string)$ride['vehicle_type'])), $eligibleTypes, true)) {
        $pdo->rollBack();
        sendResponse(false, 'Ride vehicle type does not match your profile.', null, 403);
    }

    $pdo->prepare('UPDATE rides SET rider_id = ?, status = "accepted", accepted_at = NOW() WHERE id = ?')
        ->execute([$riderId, $rideId]);

    $pdo->commit();

    sendFcmPushToUser(
        $pdo,
        (int)$ride['user_id'],
        'user',
        'Captain Assigned!',
        "Your captain is on the way for Ride #{$ride['ride_code']}. Share OTP {$ride['start_otp']} at pickup.",
        ['ride_id' => $rideId, 'status' => 'accepted']
    );

    sendResponse(true, 'Ride accepted successfully.', [
        'ride_id'        => $rideId,
        'ride_code'      => $ride['ride_code'],
        'status'         => 'accepted',
        'pickup_address' => $ride['pickup_address'],
        'drop_address'   => $ride['drop_address'],
        'estimated_fare' => (float)$ride['estimated_fare'],
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
