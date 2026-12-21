<?php
/**
 * User App: Cancel Ride API
 * Endpoint: POST /app/api/user/rides/cancel
 * Body: {"ride_id": 1, "reason": "Changed my mind"}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';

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
    $stmt = $pdo->prepare('SELECT id, status FROM rides WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$rideId, $userId]);
    $ride = $stmt->fetch();

    if (!$ride) {
        sendResponse(false, 'Ride not found.', null, 404);
    }
    if (!in_array($ride['status'], ['searching', 'accepted', 'arrived'], true)) {
        sendResponse(false, 'Ride cannot be cancelled at status: ' . $ride['status'], null, 422);
    }

    $pdo->prepare('
        UPDATE rides
        SET status = "cancelled", cancel_reason = ?, cancelled_by = "user", cancelled_at = NOW()
        WHERE id = ?
    ')->execute([$reason, $rideId]);

    sendResponse(true, 'Ride cancelled successfully.', [
        'ride_id'       => $rideId,
        'status'        => 'cancelled',
        'cancel_reason' => $reason,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
