<?php
/**
 * Rider Live Dashboard & Duty Toggle API
 * Endpoint: GET  /app/api/rider/dashboard/home (Fetch live status, earnings, trips, KYC)
 *           POST /app/api/rider/dashboard/home (Toggle duty: {"is_online": true|false})
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rider_helper.php';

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

    $pdo->prepare('UPDATE rider_profiles SET is_online = ? WHERE user_id = ?')
        ->execute([$wantOnline ? 1 : 0, $riderId]);

    sendResponse(true, $wantOnline ? 'You are now ONLINE.' : 'You are now OFFLINE.', [
        'is_online' => $wantOnline,
    ]);
}

if ($method === 'GET') {
    $stmt = $pdo->prepare('
        SELECT u.id, u.name, u.email, u.phone, u.status, u.profile_photo, u.emergency_contact,
               COALESCE(w.balance, 0.00) AS wallet_balance,
               rp.dob, rp.vehicle_type, rp.vehicle_number, rp.vehicle_model, rp.vehicle_color,
               rp.selfie_path, rp.is_online, rp.is_verified, rp.kyc_status,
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

    $progress = getRiderProgress($pdo, $riderId);

    // Fetch active rider subscription (if table exists)
    $activeSub = null;
    try {
        $pdo->exec('UPDATE rider_subscriptions SET status = "expired" WHERE status = "active" AND expires_at <= NOW()');
        $subStmt = $pdo->prepare('
            SELECT rs.id, rs.subscription_code, rs.plan_id, sp.plan_code, rs.vehicle_type,
                   rs.amount_paid, rs.starts_at, rs.expires_at, rs.status
            FROM rider_subscriptions rs
            LEFT JOIN subscription_plans sp ON rs.plan_id = sp.id
            WHERE rs.rider_id = ? AND rs.status = "active" AND rs.expires_at > NOW()
            ORDER BY rs.id DESC LIMIT 1
        ');
        $subStmt->execute([$riderId]);
        $activeSub = $subStmt->fetch() ?: null;
        if ($activeSub) {
            $activeSub['id'] = (int)$activeSub['id'];
            $activeSub['plan_id'] = (int)$activeSub['plan_id'];
            $activeSub['amount_paid'] = (float)$activeSub['amount_paid'];
            $activeSub['remaining_seconds'] = max(0, strtotime($activeSub['expires_at']) - time());
        }
    } catch (PDOException $e) {
        $activeSub = null;
    }

    sendResponse(true, 'Rider dashboard loaded.', [
        'profile' => [
            'id'                => (int)$rider['id'],
            'name'              => $rider['name'],
            'email'             => $rider['email'],
            'phone'             => $rider['phone'],
            'account_status'    => $rider['status'],
            'kyc_status'        => $rider['kyc_status'] ?? 'incomplete',
            'is_verified'       => (bool)$rider['is_verified'],
            'is_online'         => (bool)$rider['is_online'],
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
        'kyc_progress'        => $progress,
        'active_subscription' => $activeSub,
    ]);
}

sendResponse(false, 'Method not allowed. Use GET or POST.', null, 405);
