<?php
/**
 * Rider Duty On / Off API
 * Endpoint: GET  /app/api/rider/dashboard/duty (Get current duty status)
 *           POST /app/api/rider/dashboard/duty (Turn duty ON/OFF: {"is_online": true|false, "reason": "...", "lat": ..., "lng": ...})
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];
$method    = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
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

    sendResponse(true, 'Duty status fetched.', [
        'is_online'      => (bool)$rider['is_online'],
        'is_verified'    => (bool)$rider['is_verified'],
        'kyc_status'     => $rider['kyc_status'] ?? 'incomplete',
        'account_status' => $rider['account_status'],
        'current_lat'    => $rider['current_lat'] !== null ? (float)$rider['current_lat'] : null,
        'current_lng'    => $rider['current_lng'] !== null ? (float)$rider['current_lng'] : null,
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

    // Check if rider has an active subscription (if rider_subscriptions table exists)
    $hasActiveSub = false;
    try {
        $pdo->exec('UPDATE rider_subscriptions SET status = "expired" WHERE status = "active" AND expires_at <= NOW()');
        $subCheck = $pdo->prepare('SELECT id FROM rider_subscriptions WHERE rider_id = ? AND status = "active" AND expires_at > NOW() LIMIT 1');
        $subCheck->execute([$riderId]);
        $hasActiveSub = (bool)$subCheck->fetch();
    } catch (PDOException $e) {
        $hasActiveSub = false;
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
        'offline_reason'          => (!$wantOnline && $reason !== '') ? $reason : null,
        'has_active_subscription' => $hasActiveSub,
    ]);
}

sendResponse(false, 'Method not allowed. Use GET or POST.', null, 405);
