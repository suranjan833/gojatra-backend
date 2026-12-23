<?php


require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rider_helper.php';
require_once __DIR__ . '/../../../../shared/subscription_helper.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];
$method    = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    $input = getJsonInput();
    if (!isset($input['is_online'])) {
        sendResponse(false, 'The is_online field (true/false) is required.', null, 422);
    }

    $wantOnline = filter_var($input['is_online'], FILTER_VALIDATE_BOOLEAN);

    $stmt = $pdo->prepare('
        SELECT u.status, rp.kyc_status, rp.is_verified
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

    if ($wantOnline && ($rider['kyc_status'] !== 'approved' || !(int)$rider['is_verified'])) {
        sendResponse(false, 'You cannot go online until admin approves your KYC.', [
            'kyc_status' => $rider['kyc_status'] ?? 'incomplete',
        ], 403);
    }

    $subState = getRiderSubscriptionState($pdo, $riderId);
    if ($wantOnline && !$subState['has_active_subscription']) {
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

    $pdo->prepare('UPDATE rider_profiles SET is_online = ? WHERE user_id = ?')
        ->execute([$wantOnline ? 1 : 0, $riderId]);

    sendResponse(true, $wantOnline ? 'You are now ONLINE.' : 'You are now OFFLINE.', [
        'is_online'               => $wantOnline,
        'has_active_subscription' => $subState['has_active_subscription'],
    ]);
}

if ($method === 'GET') {
    $stmt = $pdo->prepare('
        SELECT u.id, u.name, u.email, u.phone, u.status, u.profile_photo, u.emergency_contact,
               COALESCE(w.balance, 0.00) AS wallet_balance,
               rp.dob, rp.vehicle_type, rp.vehicle_number, rp.vehicle_model, rp.vehicle_color,
               rp.selfie_path, rp.is_online, rp.is_verified, rp.kyc_status,
               rp.current_lat, rp.current_lng,
               rp.rejection_reason, rp.block_reason, rp.rating, rp.acceptance_rate, rp.total_rides
        FROM users u
        LEFT JOIN wallets w ON u.id = w.user_id
        LEFT JOIN rider_profiles rp ON u.id = rp.user_id
        WHERE u.id = ? AND u.role = "rider"
        LIMIT 1
    ');
    $stmt->execute([$riderId]);
    $rider = $stmt->fetch();

    if (!$rider) {
        sendResponse(false, 'Rider not found.', null, 404);
    }

    // Today's completed trips & earnings from rides table
    $statStmt = $pdo->prepare('
        SELECT
            COUNT(*) AS today_trips,
            COALESCE(SUM(COALESCE(final_fare, estimated_fare)), 0.00) AS today_earnings
        FROM rides
        WHERE rider_id = ? AND status = "completed" AND DATE(completed_at) = CURDATE()
    ');
    $statStmt->execute([$riderId]);
    $todayStats = $statStmt->fetch();

    $riderCity = '';
    if (!empty($rider['current_lat']) && !empty($rider['current_lng'])) {
        $z = findContainingZone($pdo, (float)$rider['current_lat'], (float)$rider['current_lng'], true);
        if ($z && !empty($z['city'])) $riderCity = (string)$z['city'];
    }
    $progress = getRiderProgress($pdo, $riderId);
    $subState = getRiderSubscriptionState($pdo, $riderId, $riderCity);
    $activeSub = $subState['active_subscription'];
    $isOnline = ($subState['has_active_subscription'] || $subState['has_ongoing_ride'])
        ? (bool)$rider['is_online']
        : false;

    sendResponse(true, 'Rider dashboard loaded.', [
        'profile' => [
            'id'                => (int)$rider['id'],
            'name'              => $rider['name'],
            'email'             => $rider['email'],
            'phone'             => $rider['phone'],
            'account_status'    => $rider['status'],
            'kyc_status'        => $rider['kyc_status'] ?? 'incomplete',
            'is_verified'       => (bool)$rider['is_verified'],
            'is_online'         => $isOnline,
            'selfie_path'       => $rider['selfie_path'],
            'emergency_contact' => $rider['emergency_contact'],
            'rejection_reason'  => $rider['rejection_reason'],
            'block_reason'      => $rider['block_reason'],
            'vehicle' => [
                'type'   => $rider['vehicle_type'],
                'number' => $rider['vehicle_number'],
                'model'  => $rider['vehicle_model'],
                'color'  => $rider['vehicle_color'],
            ],
        ],
        'stats' => [
            'today_earnings'  => (float)($todayStats['today_earnings'] ?? 0.00),
            'today_trips'     => (int)($todayStats['today_trips'] ?? 0),
            'total_trips'     => (int)($rider['total_rides'] ?? 0),
            'wallet_balance'  => (float)$rider['wallet_balance'],
            'rating'          => (float)($rider['rating'] ?? 5.00),
            'acceptance_rate' => (float)($rider['acceptance_rate'] ?? 100.00),
        ],
        'kyc_progress'            => $progress,
        'has_active_subscription' => $subState['has_active_subscription'],
        'is_free_trial_active'    => !empty($subState['is_free_trial_active']),
        'trial_status'            => $subState['trial_status'] ?? null,
        'subscription_status'     => $subState['subscription_status'],
        'active_subscription'     => $activeSub,
        'queued_subscriptions'    => $subState['queued_subscriptions'],
        'queued_count'            => $subState['queued_count'],
        'overall_expires_at'      => $subState['overall_expires_at'],
        'total_remaining_seconds' => $subState['total_remaining_seconds'],
        'total_remaining_days'    => $subState['total_remaining_days'],
        'expiring_soon'           => $subState['expiring_soon'],
        'expiry_warning_seconds'  => $subState['expiry_warning_seconds'],
        'has_ongoing_ride'        => $subState['has_ongoing_ride'],
        'can_accept_new_rides'    => $subState['can_accept_new_rides'],
        'last_subscription'       => $subState['last_subscription'],
    ]);
}

sendResponse(false, 'Method not allowed. Use GET or POST.', null, 405);
