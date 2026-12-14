<?php


require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/subscription_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];

$input        = getJsonInput();
$planId       = (int)($input['plan_id'] ?? 0);
$paymentMode  = strtolower(trim((string)($input['payment_mode'] ?? 'upi')));
$fromDate    = trim((string)($input['from_date'] ?? $input['start_date'] ?? ''));
$toDate      = trim((string)($input['to_date'] ?? $input['end_date'] ?? $input['calendar_date'] ?? ''));
$startTime   = trim((string)($input['start_time'] ?? ''));
$endTime     = trim((string)($input['end_time'] ?? $input['time'] ?? ''));
$customDays  = isset($input['days']) ? (int)$input['days'] : 0;

$errors = validateDateRangeAndTime($fromDate ?: null, $toDate ?: null, $startTime ?: null, $endTime ?: null);
if ($planId <= 0) {
    $errors['plan_id'][] = 'Valid plan_id is required.';
}
if (!in_array($paymentMode, ['upi', 'wallet', 'card', 'netbanking', 'cash'], true)) {
    $errors['payment_mode'][] = 'Invalid payment_mode.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    syncExpiredSubscriptions($pdo);

    $planStmt = $pdo->prepare('SELECT * FROM subscription_plans WHERE id = ? AND status = "active" LIMIT 1');
    $planStmt->execute([$planId]);
    $plan = $planStmt->fetch();

    if (!$plan) {
        sendResponse(false, 'Active subscription plan not found.', null, 404);
    }

    $amount       = (float)$plan['amount'];
    $useFromDate  = $fromDate !== '' ? $fromDate : ($plan['from_date'] ?? null);
    $useToDate    = $toDate !== '' ? $toDate : ($plan['to_date'] ?? ($plan['calendar_date'] ?? null));
    $useStartTime = $startTime !== '' ? $startTime : ($plan['start_time'] ?? null);
    $useTime      = $endTime !== '' ? $endTime : ($plan['end_time'] ?? null);
    $durationVal  = $customDays > 0 ? $customDays : (int)$plan['duration_value'];
    $durationUnit = $customDays > 0 ? 'days' : $plan['duration_unit'];
    $durationDays = $customDays > 0 ? $customDays : (int)$plan['duration_days'];

    $startsAt  = calculateSubscriptionStart($useFromDate, $useStartTime);
    $expiresAt = calculateSubscriptionExpiry($durationVal, $durationUnit, $useToDate, $useTime);

    if (strtotime($expiresAt) <= time()) {
        sendResponse(false, 'Selected expiry date/time must be in the future.', null, 422);
    }

    $pdo->beginTransaction();

    // Deduct from wallet if paying via wallet
    if ($paymentMode === 'wallet') {
        $wStmt = $pdo->prepare('SELECT balance FROM wallets WHERE user_id = ? FOR UPDATE');
        $wStmt->execute([$riderId]);
        $wallet = $wStmt->fetch();
        $balance = (float)($wallet['balance'] ?? 0.00);

        if ($balance < $amount) {
            $pdo->rollBack();
            sendResponse(false, 'Insufficient wallet balance.', ['wallet_balance' => $balance, 'required' => $amount], 400);
        }

        $pdo->prepare('UPDATE wallets SET balance = balance - ? WHERE user_id = ?')->execute([$amount, $riderId]);
    }

    // Expire any previous active subscription before activating new one
    $activated = activateRiderSubscription(
        $pdo,
        $riderId,
        $plan,
        $startsAt,
        $expiresAt,
        $durationDays,
        $paymentMode
    );

    $pdo->commit();

    sendResponse(true, 'Subscription activated successfully.', $activated, 201);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
