<?php


require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/subscription_helper.php';
require_once __DIR__ . '/../../../../shared/cashfree_helper.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];

$input   = getJsonInput();
$orderId = trim((string)($input['order_id'] ?? ''));

if ($orderId === '') {
    sendResponse(false, 'order_id is required.', null, 422, ['order_id' => ['order_id is required.']]);
}

try {
    ensureCashfreeOrdersTable($pdo);

    $orderStmt = $pdo->prepare('
        SELECT * FROM cashfree_subscription_orders
        WHERE order_id = ? AND rider_id = ?
        LIMIT 1
    ');
    $orderStmt->execute([$orderId, $riderId]);
    $order = $orderStmt->fetch();

    if (!$order) {
        sendResponse(false, 'Subscription payment order not found.', null, 404);
    }

    // Idempotent check if already verified & activated
    if ($order['status'] === 'paid') {
        $subState = getRiderSubscriptionState($pdo, $riderId);
        sendResponse(true, 'Subscription already verified and active.', [
            'order_id'            => $orderId,
            'is_subscribed'       => $subState['has_active_subscription'],
            'active_subscription' => $subState['active_subscription'],
        ]);
    }

    $cfOrderRes = cashfreeApiRequest('GET', '/orders/' . urlencode($orderId));
    if (!$cfOrderRes['ok'] || !is_array($cfOrderRes['data'])) {
        sendResponse(false, $cfOrderRes['error'] ?: 'Unable to verify payment with Cashfree.', null, 502);
    }

    $cfData = $cfOrderRes['data'];
    $orderStatus = strtoupper((string)($cfData['order_status'] ?? ''));

    // Also inspect /payments for exact cf_payment_id and payment_group
    $cfPaymentId = null;
    $paymentGroup = null;
    $paymentsRes = cashfreeApiRequest('GET', '/orders/' . urlencode($orderId) . '/payments');
    if ($paymentsRes['ok'] && is_array($paymentsRes['data'])) {
        foreach ($paymentsRes['data'] as $payment) {
            if (strtoupper((string)($payment['payment_status'] ?? '')) === 'SUCCESS') {
                $cfPaymentId = (string)($payment['cf_payment_id'] ?? '');
                $paymentGroup = (string)($payment['payment_group'] ?? '');
                $orderStatus = 'PAID';
                break;
            }
        }
    }

    if ($orderStatus !== 'PAID') {
        if (in_array($orderStatus, ['EXPIRED', 'TERMINATED', 'FAILED', 'CANCELLED'], true)) {
            $pdo->prepare('UPDATE cashfree_subscription_orders SET status = "failed" WHERE id = ?')
                ->execute([(int)$order['id']]);
        }
        sendResponse(false, "Payment not completed. Cashfree order status: $orderStatus", [
            'order_id'     => $orderId,
            'order_status' => $orderStatus,
        ], 400);
    }

    $planStmt = $pdo->prepare('SELECT * FROM subscription_plans WHERE id = ? LIMIT 1');
    $planStmt->execute([(int)$order['plan_id']]);
    $plan = $planStmt->fetch();
    if (!$plan) {
        sendResponse(false, 'Subscription plan no longer exists.', null, 404);
    }

    $paymentMode = mapCashfreePaymentMode($paymentGroup);
    $txnRef = $cfPaymentId ?: $orderId;

    $pdo->beginTransaction();

    // Lock order row to prevent race-condition double activation
    $lockStmt = $pdo->prepare('SELECT status FROM cashfree_subscription_orders WHERE id = ? FOR UPDATE');
    $lockStmt->execute([(int)$order['id']]);
    $locked = $lockStmt->fetch();
    if ($locked && $locked['status'] === 'paid') {
        $pdo->commit();
        $subState = getRiderSubscriptionState($pdo, $riderId);
        sendResponse(true, 'Subscription already verified and active.', [
            'order_id'            => $orderId,
            'is_subscribed'       => $subState['has_active_subscription'],
            'active_subscription' => $subState['active_subscription'],
        ]);
    }

    $riderCity = '';
    try {
        $locStmt = $pdo->prepare('SELECT current_lat, current_lng FROM rider_profiles WHERE user_id = ? LIMIT 1');
        $locStmt->execute([$riderId]);
        $loc = $locStmt->fetch();
        if ($loc && !empty($loc['current_lat']) && !empty($loc['current_lng'])) {
            $z = findContainingZone($pdo, (float)$loc['current_lat'], (float)$loc['current_lng'], true);
            if ($z && !empty($z['city'])) {
                $riderCity = (string)$z['city'];
            }
        }
    } catch (Throwable $ignored) {
    }

    $window = computeRiderSubscriptionWindow(
        $pdo,
        $riderId,
        (int)$plan['duration_value'],
        (string)$plan['duration_unit'],
        null,
        null,
        $riderCity
    );
    $startsAt  = $window['starts_at'];
    $expiresAt = $window['expires_at'];
    $isQueued  = $window['is_queued'];

    $activated = activateRiderSubscription(
        $pdo,
        $riderId,
        $plan,
        $startsAt,
        $expiresAt,
        (int)$order['duration_days'],
        $paymentMode,
        $txnRef,
        "Cashfree subscription {$plan['plan_code']} (Order: $orderId)"
    );

    $pdo->prepare('
        UPDATE cashfree_subscription_orders
        SET status = "paid", cf_payment_id = ?, payment_mode = ?, starts_at = ?, expires_at = ?
        WHERE id = ?
    ')->execute([$cfPaymentId, $paymentMode, $startsAt, $expiresAt, (int)$order['id']]);

    $pdo->commit();

    $subState = getRiderSubscriptionState($pdo, $riderId, $riderCity);
    $msg = $isQueued
        ? 'Payment verified & pass queued onto your active subscription!'
        : 'Payment verified & subscription activated successfully.';

    sendResponse(true, $msg, [
        'order_id'                => $orderId,
        'cf_payment_id'           => $cfPaymentId,
        'is_subscribed'           => true,
        'is_free_trial_active'    => !empty($subState['is_free_trial_active']),
        'trial_status'            => $subState['trial_status'] ?? null,
        'is_queued'               => $isQueued,
        'purchased_subscription'  => $activated,
        'active_subscription'     => $subState['active_subscription'],
        'queued_subscriptions'    => $subState['queued_subscriptions'],
        'queued_count'            => $subState['queued_count'],
        'max_queued_passes'       => $subState['max_queued_passes'] ?? MAX_QUEUED_SUBSCRIPTIONS,
        'can_queue_more'          => $subState['can_queue_more'] ?? true,
        'overall_expires_at'      => $subState['overall_expires_at'],
        'total_remaining_seconds' => $subState['total_remaining_seconds'],
        'total_remaining_days'    => $subState['total_remaining_days'],
        'expiring_soon'           => $subState['expiring_soon'],
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
