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

$input      = getJsonInput();
$planId     = (int)($input['plan_id'] ?? 0);
$customDays = isset($input['days']) ? (int)$input['days'] : 0;

$errors = [];
if ($planId <= 0) {
    $errors['plan_id'][] = 'Valid plan_id is required.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    syncExpiredSubscriptions($pdo);

    $userStmt = $pdo->prepare('SELECT id, name, phone, email, status FROM users WHERE id = ? AND role = "rider" LIMIT 1');
    $userStmt->execute([$riderId]);
    $rider = $userStmt->fetch();
    if (!$rider) {
        sendResponse(false, 'Rider not found.', null, 404);
    }
    if ($rider['status'] === 'suspended') {
        sendResponse(false, 'Your rider account has been suspended.', null, 403);
    }

    $planStmt = $pdo->prepare('
        SELECT sp.*, vc.name AS vehicle_name
        FROM subscription_plans sp
        LEFT JOIN vehicle_categories vc ON sp.vehicle_type = vc.slug
        WHERE sp.id = ? AND sp.status = "active"
        LIMIT 1
    ');
    $planStmt->execute([$planId]);
    $plan = $planStmt->fetch();

    if (!$plan) {
        sendResponse(false, 'Active subscription plan not found.', null, 404);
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

    $currentSubState = getRiderSubscriptionState($pdo, $riderId, $riderCity);
    if ((int)($currentSubState['queued_count'] ?? 0) >= MAX_QUEUED_SUBSCRIPTIONS) {
        sendResponse(false, 'Maximum 3 extra passes can be queued at a time.', [
            'queued_count'      => (int)$currentSubState['queued_count'],
            'max_queued_passes' => MAX_QUEUED_SUBSCRIPTIONS,
        ], 422);
    }

    $amount       = (float)$plan['amount'];
    $durationVal  = $customDays > 0 ? $customDays : (int)$plan['duration_value'];
    $durationUnit = $customDays > 0 ? 'days' : (string)$plan['duration_unit'];
    $durationDays = $customDays > 0 ? $customDays : (int)$plan['duration_days'];

    $window    = computeRiderSubscriptionWindow($pdo, $riderId, $durationVal, $durationUnit, null, null, $riderCity);
    $startsAt  = $window['starts_at'];
    $expiresAt = $window['expires_at'];
    $isQueued  = $window['is_queued'];

    if (strtotime($expiresAt) <= time()) {
        sendResponse(false, 'Selected expiry date/time must be in the future.', null, 422);
    }

    $cfg = getCashfreeConfig();
    if (!isCashfreeConfigured($cfg)) {
        sendResponse(false, 'Cashfree credentials are not configured on server (config/cashfree.php).', [
            'cashfree_configured' => false,
        ], 503);
    }

    ensureCashfreeOrdersTable($pdo);

    $orderId = 'CF_SUB_' . $riderId . '_' . time() . '_' . strtoupper(bin2hex(random_bytes(3)));
    $cleanPhone = preg_replace('/\D+/', '', (string)($rider['phone'] ?? ''));
    if (strlen($cleanPhone) > 10) {
        $cleanPhone = substr($cleanPhone, -10);
    }
    if (strlen($cleanPhone) < 10) {
        $cleanPhone = '9999999999';
    }

    $cfRes = cashfreeApiRequest('POST', '/orders', [
        'order_id'       => $orderId,
        'order_amount'   => round($amount, 2),
        'order_currency' => 'INR',
        'customer_details' => [
            'customer_id'    => 'RIDER_' . $riderId,
            'customer_name'  => trim((string)($rider['name'] ?? 'GoJatra Captain')) ?: 'GoJatra Captain',
            'customer_phone' => $cleanPhone,
            'customer_email' => !empty($rider['email']) ? $rider['email'] : "rider{$riderId}@gojatra.in",
        ],
        'order_meta' => [
            'payment_methods' => 'upi,cc,dc,nb',
        ],
        'order_note' => "GoJatra Rider Subscription ({$plan['plan_code']})",
    ]);

    if (!$cfRes['ok'] || empty($cfRes['data']['payment_session_id'])) {
        sendResponse(false, $cfRes['error'] ?: 'Failed to initialize Cashfree payment order.', [
            'cashfree_status' => $cfRes['status'],
            'cashfree_error'  => $cfRes['data'],
        ], $cfRes['status'] >= 400 ? $cfRes['status'] : 502);
    }

    $cfOrder = $cfRes['data'];
    $paymentSessionId = (string)$cfOrder['payment_session_id'];
    $cfOrderId = (string)($cfOrder['cf_order_id'] ?? '');

    $pdo->prepare('
        INSERT INTO cashfree_subscription_orders
        (order_id, rider_id, plan_id, vehicle_type, amount, duration_days, starts_at, expires_at, payment_session_id, cf_order_id, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "created")
    ')->execute([
        $orderId,
        $riderId,
        $planId,
        $plan['vehicle_type'],
        $amount,
        $durationDays,
        $startsAt,
        $expiresAt,
        $paymentSessionId,
        $cfOrderId,
    ]);

    sendResponse(true, 'Cashfree payment order created.', [
        'order_id'            => $orderId,
        'cf_order_id'         => $cfOrderId,
        'payment_session_id'  => $paymentSessionId,
        'environment'         => strtoupper($cfg['env']), // SANDBOX or PRODUCTION
        'amount'              => $amount,
        'currency'            => 'INR',
        'duration_days'       => $durationDays,
        'starts_at'           => $startsAt,
        'expires_at'          => $expiresAt,
        'is_queued'           => $isQueued,
        'cashfree_configured' => true,
        'plan'                => formatPlanRow($plan),
    ], 201);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
