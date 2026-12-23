<?php
/**
 * Rider Duty On / Off API
 * Endpoint: GET  /app/api/rider/dashboard/duty (Get current duty & subscription status)
 *           POST /app/api/rider/dashboard/duty (Turn duty ON/OFF: {"is_online": true|false, "reason": "...", "lat": ..., "lng": ...})
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/subscription_helper.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';
require_once __DIR__ . '/../../../../shared/notification_helper.php';
require_once __DIR__ . '/../../../../shared/duty_limit_helper.php';

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];
$method    = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $subState = getRiderSubscriptionState($pdo, $riderId);

    $stmt = $pdo->prepare('
        SELECT u.status AS account_status, rp.is_online, rp.is_verified, rp.kyc_status,
               rp.current_lat, rp.current_lng
        FROM users u
        LEFT JOIN rider_profiles rp ON u.id = rp.user_id
        WHERE u.id = ? AND u.role = "rider"
        LIMIT 1
    ');
    $stmt->execute([$riderId]);
    $rider = $stmt->fetch();

    if (!$rider) {
        sendResponse(false, 'Rider not found.', null, 404);
    }

    $riderCity = '';
    if (!empty($rider['current_lat']) && !empty($rider['current_lng'])) {
        $z = findContainingZone($pdo, (float)$rider['current_lat'], (float)$rider['current_lng'], true);
        if ($z && !empty($z['city'])) $riderCity = (string)$z['city'];
    }
    $trialStatus = getSubscriptionTrialStatus($pdo, $riderCity);
    $hasEffectiveAccess = $subState['has_active_subscription'] || !empty($trialStatus['is_free_trial_active']);

    $isOnline = ($hasEffectiveAccess || $subState['has_ongoing_ride'])
        ? (bool)$rider['is_online']
        : false;
    $dutyLimit = syncAndGetRiderDutyLimit($pdo, $riderId, $isOnline);
    if ($dutyLimit['limit_reached']) {
        $isOnline = false;
    }

    sendResponse(true, 'Duty status fetched.', [
        'is_online'               => $isOnline,
        'duty_limit'              => $dutyLimit,
        'is_verified'             => (bool)$rider['is_verified'],
        'kyc_status'              => $rider['kyc_status'] ?? 'incomplete',
        'account_status'          => $rider['account_status'],
        'current_lat'             => $rider['current_lat'] !== null ? (float)$rider['current_lat'] : null,
        'current_lng'             => $rider['current_lng'] !== null ? (float)$rider['current_lng'] : null,
        'has_active_subscription' => $hasEffectiveAccess,
        'is_free_trial_active'    => !empty($trialStatus['is_free_trial_active']),
        'trial_status'            => $trialStatus,
        'subscription_status'     => !empty($trialStatus['is_free_trial_active']) && !$subState['has_active_subscription'] ? 'free_trial' : $subState['subscription_status'],
        'active_subscription'     => $subState['active_subscription'],
        'queued_subscriptions'    => $subState['queued_subscriptions'],
        'queued_count'            => $subState['queued_count'],
        'overall_expires_at'      => $subState['overall_expires_at'],
        'total_remaining_seconds' => $subState['total_remaining_seconds'],
        'total_remaining_days'    => $subState['total_remaining_days'],
        'expiring_soon'           => $subState['expiring_soon'],
        'has_ongoing_ride'        => $subState['has_ongoing_ride'],
        'can_accept_new_rides'    => $subState['can_accept_new_rides'],
        'last_subscription'       => $subState['last_subscription'],
    ]);
}

if ($method === 'POST') {
    $input = getJsonInput();
    if (!isset($input['is_online'])) {
        sendResponse(false, 'The is_online field (true/false) is required.', null, 422, [
            'is_online' => ['The is_online field is required.'],
        ]);
    }

    $wantOnline = filter_var($input['is_online'], FILTER_VALIDATE_BOOLEAN);
    $reason     = trim((string)($input['reason'] ?? ''));
    $lat        = isset($input['lat']) && is_numeric($input['lat']) ? (float)$input['lat'] : null;
    $lng        = isset($input['lng']) && is_numeric($input['lng']) ? (float)$input['lng'] : null;

    $stmt = $pdo->prepare('
        SELECT u.status, u.phone, rp.kyc_status, rp.is_verified, rp.is_online, rp.current_lat, rp.current_lng
        FROM users u
        LEFT JOIN rider_profiles rp ON u.id = rp.user_id
        WHERE u.id = ? AND u.role = "rider"
        LIMIT 1
    ');
    $stmt->execute([$riderId]);
    $rider = $stmt->fetch();

    if (!$rider || $rider['status'] === 'suspended' || $rider['kyc_status'] === 'blocked') {
        sendResponse(false, 'Your rider account is blocked or suspended.', null, 403);
    }

    $demoMode = isDemoModeEnabled($pdo);
    $digitsPhone = preg_replace('/\D+/', '', (string)($rider['phone'] ?? ''));
    if ($demoMode && strlen($digitsPhone) >= 10 && substr($digitsPhone, -10) === '2222222222') {
        $lat = 22.6968;
        $lng = 88.4526;
    }

    if ($wantOnline && ($rider['kyc_status'] !== 'approved' || !(int)$rider['is_verified'])) {
        sendResponse(false, 'You cannot go online until admin approves your KYC.', [
            'kyc_status' => $rider['kyc_status'] ?? 'incomplete',
        ], 403);
    }

    $subState = getRiderSubscriptionState($pdo, $riderId);
    $checkLat = $lat ?? ($rider['current_lat'] !== null ? (float)$rider['current_lat'] : null);
    $checkLng = $lng ?? ($rider['current_lng'] !== null ? (float)$rider['current_lng'] : null);
    $riderCity = '';
    if ($checkLat !== null && $checkLng !== null) {
        $z = findContainingZone($pdo, $checkLat, $checkLng, true);
        if ($z && !empty($z['city'])) $riderCity = (string)$z['city'];
    }
    $trialStatus = getSubscriptionTrialStatus($pdo, $riderCity);
    $hasEffectiveAccess = $subState['has_active_subscription'] || !empty($trialStatus['is_free_trial_active']);

    if ($wantOnline && !$hasEffectiveAccess) {
        $pdo->prepare('UPDATE rider_profiles SET is_online = 0 WHERE user_id = ?')->execute([$riderId]);
        $msg = $subState['subscription_status'] === 'expired'
            ? 'Your subscription has expired. Please recharge to go online and receive bookings.'
            : 'Active subscription required to go online and receive bookings.';
        sendResponse(false, $msg, [
            'subscription_required'   => true,
            'has_active_subscription' => false,
            'subscription_status'     => $subState['subscription_status'],
            'last_subscription'       => $subState['last_subscription'],
        ], 403);
    }

    $transition = recordDutyTransition($pdo, $riderId, $wantOnline, (bool)($rider['is_online'] ?? false));
    if (!empty($transition['blocked'])) {
        $pdo->prepare('UPDATE rider_profiles SET is_online = 0 WHERE user_id = ?')->execute([$riderId]);
        sendResponse(false, 'Daily 12-hour ODTTA safety driving limit reached. Duty resets at midnight.', [
            'duty_limit_reached' => true,
            'duty_limit'         => $transition['duty_limit'],
        ], 422);
    }

    if ($lat !== null && $lng !== null) {
        $pdo->prepare('UPDATE rider_profiles SET is_online = ?, current_lat = ?, current_lng = ? WHERE user_id = ?')
            ->execute([$wantOnline ? 1 : 0, $lat, $lng, $riderId]);
    } else {
        $pdo->prepare('UPDATE rider_profiles SET is_online = ? WHERE user_id = ?')
            ->execute([$wantOnline ? 1 : 0, $riderId]);
    }

    sendResponse(true, $wantOnline ? 'Duty turned ON. You are now ONLINE.' : 'Duty turned OFF. You are now OFFLINE.', [
        'is_online'               => $wantOnline,
        'demo_mode'               => $demoMode,
        'duty_limit'              => $transition['duty_limit'],
        'offline_reason'          => (!$wantOnline && $reason !== '') ? $reason : null,
        'has_active_subscription' => $hasEffectiveAccess,
        'is_free_trial_active'    => !empty($trialStatus['is_free_trial_active']),
        'trial_status'            => $trialStatus,
        'subscription_status'     => !empty($trialStatus['is_free_trial_active']) && !$subState['has_active_subscription'] ? 'free_trial' : $subState['subscription_status'],
        'active_subscription'     => $subState['active_subscription'],
        'queued_subscriptions'    => $subState['queued_subscriptions'],
        'queued_count'            => $subState['queued_count'],
        'overall_expires_at'      => $subState['overall_expires_at'],
        'total_remaining_seconds' => $subState['total_remaining_seconds'],
        'total_remaining_days'    => $subState['total_remaining_days'],
        'expiring_soon'           => $subState['expiring_soon'],
        'has_ongoing_ride'        => $subState['has_ongoing_ride'],
        'can_accept_new_rides'    => $hasEffectiveAccess,
    ]);
}

sendResponse(false, 'Method not allowed. Use GET or POST.', null, 405);
