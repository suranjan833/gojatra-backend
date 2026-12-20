<?php
/**
 * Admin Manage Rider Subscription API (Activate manually or Cancel/Expire active subscription)
 * Endpoint: POST /admin/api/subscriptions/manage_subscriber
 * Body: {"rider_id": 2, "action": "activate|cancel", "plan_id": 1, "payment_mode": "cash", "reason": "..."}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/subscription_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

$input       = getJsonInput();
$riderId     = (int)($input['rider_id'] ?? 0);
$action      = strtolower(trim((string)($input['action'] ?? '')));
$planId      = (int)($input['plan_id'] ?? 0);
$paymentMode = strtolower(trim((string)($input['payment_mode'] ?? 'cash')));
$reason      = trim((string)($input['reason'] ?? ''));

$errors = [];
if ($riderId <= 0) {
    $errors['rider_id'][] = 'Valid rider_id is required.';
}
if (!in_array($action, ['activate', 'cancel'], true)) {
    $errors['action'][] = 'Action must be activate or cancel.';
}
if ($action === 'activate' && $planId <= 0) {
    $errors['plan_id'][] = 'plan_id is required when activating a subscription.';
}
if (!in_array($paymentMode, ['upi', 'wallet', 'card', 'netbanking', 'cash'], true)) {
    $errors['payment_mode'][] = 'Invalid payment_mode.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    $uStmt = $pdo->prepare('SELECT id, name FROM users WHERE id = ? AND role = "rider" LIMIT 1');
    $uStmt->execute([$riderId]);
    if (!$uStmt->fetch()) {
        sendResponse(false, 'Rider not found.', null, 404);
    }

    if ($action === 'cancel') {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE rider_subscriptions SET status = "cancelled" WHERE rider_id = ? AND status = "active"')
            ->execute([$riderId]);
        $pdo->prepare('UPDATE rider_profiles SET is_online = 0 WHERE user_id = ?')->execute([$riderId]);
        $pdo->commit();

        sendResponse(true, 'Rider subscription cancelled and duty set offline.', [
            'rider_id'                => $riderId,
            'has_active_subscription' => false,
            'reason'                  => $reason !== '' ? $reason : null,
        ]);
    }

    $planStmt = $pdo->prepare('SELECT * FROM subscription_plans WHERE id = ? LIMIT 1');
    $planStmt->execute([$planId]);
    $plan = $planStmt->fetch();
    if (!$plan) {
        sendResponse(false, 'Subscription plan not found.', null, 404);
    }

    $window    = computeRiderSubscriptionWindow($pdo, $riderId, (int)$plan['duration_value'], (string)$plan['duration_unit']);
    $startsAt  = $window['starts_at'];
    $expiresAt = $window['expires_at'];

    $pdo->beginTransaction();
    $activated = activateRiderSubscription(
        $pdo,
        $riderId,
        $plan,
        $startsAt,
        $expiresAt,
        (int)$plan['duration_days'],
        $paymentMode,
        null,
        "Admin #$adminId activated subscription {$plan['plan_code']}"
    );
    $pdo->commit();

    $subState = getRiderSubscriptionState($pdo, $riderId);

    sendResponse(true, 'Subscription activated for rider by admin.', [
        'rider_id'                => $riderId,
        'is_queued'               => $window['is_queued'],
        'purchased_subscription'  => $activated,
        'active_subscription'     => $subState['active_subscription'],
        'queued_subscriptions'    => $subState['queued_subscriptions'],
        'overall_expires_at'      => $subState['overall_expires_at'],
    ], 201);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
