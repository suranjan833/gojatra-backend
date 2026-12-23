<?php
/**
 * User App: Cancel Ride API with 3-Minute Wait Cancellation Charge & Pending Due Logic
 * Endpoint: POST /app/api/user/rides/cancel
 * Body: {"ride_id": 1, "reason": "Changed my mind"}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';
require_once __DIR__ . '/../../../../shared/fare_helper.php';
require_once __DIR__ . '/../../../../shared/vehicle_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$auth = authenticate($pdo, 'user');
$userId = (int)$auth['user_id'];

$input  = getJsonInput();
$rideId = (int)($input['ride_id'] ?? 0);
$reason = trim((string)($input['reason'] ?? 'Cancelled by user'));

if ($rideId <= 0) {
    sendResponse(false, 'Valid ride_id is required.', null, 422);
}

try {
    ensurePendingDueColumn($pdo);

    $stmt = $pdo->prepare('
        SELECT id, ride_code, user_id, rider_id, vehicle_type, pickup_lat, pickup_lng, status, arrived_at
        FROM rides
        WHERE id = ? AND user_id = ?
        LIMIT 1
    ');
    $stmt->execute([$rideId, $userId]);
    $ride = $stmt->fetch();

    if (!$ride) {
        sendResponse(false, 'Ride not found.', null, 404);
    }
    if (!in_array($ride['status'], ['searching', 'accepted', 'arrived'], true)) {
        sendResponse(false, 'Ride cannot be cancelled at status: ' . $ride['status'], null, 422);
    }

    $cancellationCharge = 0.0;
    $waitedSeconds = 0;

    if ($ride['status'] === 'arrived' && !empty($ride['arrived_at'])) {
        $arrivedTs = strtotime((string)$ride['arrived_at']);
        if ($arrivedTs !== false) {
            $waitedSeconds = max(0, time() - $arrivedTs);
        }

        // Charge applies after captain reaches pickup and waits >= configured free_wait_minutes
        $zone = findContainingZone($pdo, (float)$ride['pickup_lat'], (float)$ride['pickup_lng'], true);
        $rule = resolveFareRule($pdo, (string)$ride['vehicle_type'], $zone['city'] ?? null, isset($zone['id']) ? (int)$zone['id'] : null);
        $freeWaitSeconds = max(0, (int)($rule['free_wait_minutes'] ?? 3)) * 60;
        if ($waitedSeconds >= $freeWaitSeconds) {
            $configuredFee = $rule ? (float)($rule['cancellation_fee'] ?? 0.0) : 0.0;
            $cancellationCharge = $configuredFee > 0
                ? $configuredFee
                : (isBikeSlug((string)$ride['vehicle_type']) ? 15.00 : 50.00);
        }
    }

    $pdo->beginTransaction();

    $pdo->prepare('
        UPDATE rides
        SET status = "cancelled", cancel_reason = ?, cancelled_by = "user", cancelled_at = NOW()
        WHERE id = ?
    ')->execute([$reason, $rideId]);

    $driverCredited = false;
    if ($cancellationCharge > 0) {
        $pdo->prepare('UPDATE users SET pending_due = pending_due + ? WHERE id = ?')
            ->execute([$cancellationCharge, $userId]);

        $riderId = (int)($ride['rider_id'] ?? 0);
        if ($riderId > 0) {
            $pdo->prepare('
                INSERT INTO wallets (user_id, balance)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE balance = balance + VALUES(balance)
            ')->execute([$riderId, $cancellationCharge]);

            $txnRef = 'CNC-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            $pdo->prepare('
                INSERT INTO transactions (txn_reference, user_id, amount, type, category, payment_mode, status, notes)
                VALUES (?, ?, ?, "credit", "cancellation_compensation", "wallet", "success", ?)
            ')->execute([
                $txnRef,
                $riderId,
                $cancellationCharge,
                "3-min wait cancellation fee for ride {$ride['ride_code']}",
            ]);
            $driverCredited = true;
        }
    }

    $pdo->commit();

    $totalPendingDue = getUserPendingDue($pdo, $userId);
    $message = $cancellationCharge > 0
        ? "Ride cancelled. A ₹{$cancellationCharge} cancellation fee was added as Pending Due and credited to the captain."
        : 'Ride cancelled successfully.';

    sendResponse(true, $message, [
        'ride_id'             => $rideId,
        'status'              => 'cancelled',
        'cancel_reason'       => $reason,
        'waited_seconds'      => $waitedSeconds,
        'cancellation_charge' => $cancellationCharge,
        'pending_due'         => $totalPendingDue,
        'driver_credited'     => $driverCredited,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
