<?php
/**
 * Rider App: Update Ride Status (arrived -> in_progress [OTP] -> completed / cancelled)
 * Endpoint: POST /app/api/rider/rides/update_status
 * Body: {"ride_id": 1, "status": "arrived|in_progress|completed|cancelled", "otp": "1234", "reason": "..."}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/fare_helper.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';
require_once __DIR__ . '/../../../../shared/notification_helper.php';
require_once __DIR__ . '/../../../../shared/wallet_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$auth = authenticate($pdo, 'rider');
$riderId = (int)$auth['user_id'];

$input     = getJsonInput();
$rideId    = (int)($input['ride_id'] ?? 0);
$newStatus = strtolower(trim((string)($input['status'] ?? '')));
$otp       = trim((string)($input['otp'] ?? ''));
$reason    = trim((string)($input['reason'] ?? 'Cancelled by rider'));

if ($rideId <= 0 || !in_array($newStatus, ['arrived', 'in_progress', 'completed', 'cancelled'], true)) {
    sendResponse(false, 'Valid ride_id and status (arrived, in_progress, completed, cancelled) are required.', null, 422);
}

try {
    ensureRidesSchema($pdo);
    $stmt = $pdo->prepare('SELECT * FROM rides WHERE id = ? AND rider_id = ? LIMIT 1');
    $stmt->execute([$rideId, $riderId]);
    $ride = $stmt->fetch();

    if (!$ride) {
        sendResponse(false, 'Assigned ride not found.', null, 404);
    }

    $waitingMinutes = 0;
    $waitingCharge  = 0.0;

    if ($newStatus === 'in_progress') {
        if ($otp === '' || $otp !== (string)$ride['start_otp']) {
            sendResponse(false, 'Invalid 4-digit start OTP.', null, 422);
        }
        if (!empty($ride['arrived_at']) && empty($ride['started_at'])) {
            $arrivedTs = strtotime((string)$ride['arrived_at']);
            if ($arrivedTs !== false) {
                $waitedSec = max(0, time() - $arrivedTs);
                $zone = findContainingZone($pdo, (float)$ride['pickup_lat'], (float)$ride['pickup_lng'], true);
                $rule = resolveFareRule(
                    $pdo,
                    (string)$ride['vehicle_type'],
                    $zone['city'] ?? null,
                    isset($zone['id']) ? (int)$zone['id'] : null
                );
                $freeWaitSec = max(0, (int)($rule['free_wait_minutes'] ?? 3)) * 60;
                $waitPerMin  = max(0.0, (float)($rule['waiting_charge_per_min'] ?? 0.0));
                if ($waitPerMin > 0 && $waitedSec > $freeWaitSec) {
                    $waitingMinutes = (int)ceil(($waitedSec - $freeWaitSec) / 60);
                    $waitingCharge  = round($waitingMinutes * $waitPerMin, 2);
                }
            }
        }
        $pdo->prepare('
            UPDATE rides
            SET status = "in_progress",
                started_at = NOW(),
                waiting_minutes = ?,
                waiting_charge = ?,
                estimated_fare = estimated_fare + ?
            WHERE id = ?
        ')->execute([$waitingMinutes, $waitingCharge, $waitingCharge, $rideId]);
        $waitNote = $waitingCharge > 0 ? " (incl. ₹{$waitingCharge} waiting fee for {$waitingMinutes}m)" : '';
        sendFcmPushToUser($pdo, (int)$ride['user_id'], 'user', 'Ride Started!', "OTP verified{$waitNote}. On the way to {$ride['drop_address']}.", ['ride_id' => $rideId, 'status' => 'in_progress']);
    } elseif ($newStatus === 'arrived') {
        $pdo->prepare('UPDATE rides SET status = "arrived", arrived_at = NOW() WHERE id = ?')->execute([$rideId]);
        sendFcmPushToUser($pdo, (int)$ride['user_id'], 'user', 'Captain Arrived!', "Your captain has reached pickup. Share OTP {$ride['start_otp']} to start.", ['ride_id' => $rideId, 'status' => 'arrived']);
    } elseif ($newStatus === 'completed') {
        $finalFare = (float)$ride['estimated_fare'];
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE rides SET status = "completed", final_fare = ?, completed_at = NOW() WHERE id = ?')
            ->execute([$finalFare, $rideId]);
        $pdo->prepare('UPDATE rider_profiles SET total_rides = total_rides + 1 WHERE user_id = ?')
            ->execute([$riderId]);

        $pendingDueCleared = max(0.0, (float)($ride['pending_due_added'] ?? 0));
        if ($pendingDueCleared > 0) {
            ensurePendingDueColumn($pdo);
            $pdo->prepare('UPDATE users SET pending_due = GREATEST(0.00, COALESCE(pending_due, 0) - ?) WHERE id = ?')
                ->execute([$pendingDueCleared, (int)$ride['user_id']]);
        }

        if (strtolower((string)($ride['payment_mode'] ?? 'cash')) === 'wallet' && $finalFare > 0) {
            $debitRes = debitWalletForUsage($pdo, (int)$ride['user_id'], $finalFare);
            if ($debitRes['deducted'] > 0) {
                $uTxnRef = 'URID-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
                $pdo->prepare('
                    INSERT INTO transactions (txn_reference, user_id, amount, type, category, payment_mode, status, notes)
                    VALUES (?, ?, ?, "debit", "ride_fare", "wallet", "success", ?)
                ')->execute([$uTxnRef, (int)$ride['user_id'], $debitRes['deducted'], "Ride {$ride['ride_code']} fare (incl. due ₹" . number_format($pendingDueCleared, 0) . ')']);
            }
        }

        $txnRef = 'RID-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $pdo->prepare('
            INSERT INTO transactions (txn_reference, user_id, amount, type, category, payment_mode, status, notes)
            VALUES (?, ?, ?, "credit", "ride_fare", ?, "success", ?)
        ')->execute([$txnRef, $riderId, $finalFare, $ride['payment_mode'], "Ride {$ride['ride_code']} completed"]);
        $pdo->commit();
        sendRideReceiptEmail($pdo, $ride, $finalFare);
        sendFcmPushToUser($pdo, (int)$ride['user_id'], 'user', 'Ride Completed!', "Thanks for riding with Go Jatra! Total Fare: ₹" . number_format($finalFare, 0), ['ride_id' => $rideId, 'status' => 'completed']);
    } else {
        $pdo->prepare('UPDATE rides SET status = "cancelled", cancel_reason = ?, cancelled_by = "rider", cancelled_at = NOW() WHERE id = ?')
            ->execute([$reason, $rideId]);
        sendFcmPushToUser($pdo, (int)$ride['user_id'], 'user', 'Ride Cancelled', 'Your captain had to cancel this trip. Please book again.', ['ride_id' => $rideId, 'status' => 'cancelled']);
    }

    sendResponse(true, "Ride status updated to $newStatus.", [
        'ride_id'         => $rideId,
        'status'          => $newStatus,
        'waiting_minutes' => $waitingMinutes,
        'waiting_charge'  => $waitingCharge,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
