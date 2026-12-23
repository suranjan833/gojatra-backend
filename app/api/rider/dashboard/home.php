<?php


require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rider_helper.php';
require_once __DIR__ . '/../../../../shared/subscription_helper.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';
require_once __DIR__ . '/../../../../shared/review_helper.php';
require_once __DIR__ . '/../../../../shared/wallet_helper.php';
require_once __DIR__ . '/../../../../shared/notification_helper.php';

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

    $demoMode = isDemoModeEnabled($pdo);
    $digitsPhone = preg_replace('/\D+/', '', (string)($rider['phone'] ?? ''));
    if ($demoMode && strlen($digitsPhone) >= 10 && substr($digitsPhone, -10) === '2222222222') {
        $rider['current_lat'] = 22.6968;
        $rider['current_lng'] = 88.4526;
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

    $activeRide = null;
    try {
        ensureReviewSchema($pdo);
        $arStmt = $pdo->prepare('
            SELECT r.*, u.name AS customer_name, u.phone AS customer_phone, COALESCE(u.rating, 5.00) AS customer_rating
            FROM rides r
            LEFT JOIN users u ON r.user_id = u.id
            WHERE r.rider_id = ? AND r.status IN ("accepted", "arrived", "in_progress")
            ORDER BY r.id DESC
            LIMIT 1
        ');
        $arStmt->execute([$riderId]);
        $arRow = $arStmt->fetch();
        if ($arRow) {
            $activeRide = [
                'id'                    => (int)$arRow['id'],
                'ride_id'               => (int)$arRow['id'],
                'ride_code'             => (string)$arRow['ride_code'],
                'status'                => (string)$arRow['status'],
                'vehicle_type'          => (string)$arRow['vehicle_type'],
                'service_type'          => ucwords(str_replace('_', ' ', (string)$arRow['vehicle_type'])),
                'passenger_name'        => (string)($arRow['customer_name'] ?? 'Passenger'),
                'passenger_phone'       => (string)($arRow['customer_phone'] ?? ''),
                'passenger_rating'      => (float)($arRow['customer_rating'] ?? 5.0),
                'pickup_address'        => (string)($arRow['pickup_address'] ?? ''),
                'pickup_lat'            => $arRow['pickup_lat'] !== null ? (float)$arRow['pickup_lat'] : null,
                'pickup_lng'            => $arRow['pickup_lng'] !== null ? (float)$arRow['pickup_lng'] : null,
                'dropoff_address'       => (string)($arRow['drop_address'] ?? ''),
                'drop_lat'              => $arRow['drop_lat'] !== null ? (float)$arRow['drop_lat'] : null,
                'drop_lng'              => $arRow['drop_lng'] !== null ? (float)$arRow['drop_lng'] : null,
                'trip_distance_km'      => (float)($arRow['distance_km'] ?? 0),
                'trip_duration_minutes' => (int)($arRow['duration_minutes'] ?? 0),
                'fare'                  => (float)($arRow['estimated_fare'] ?? 0),
                'payment_mode'          => (string)($arRow['payment_mode'] ?? 'cash'),
                'payment_method'        => strtoupper((string)($arRow['payment_mode'] ?? 'Cash')),
            ];
        }
    } catch (Throwable $ignored) {
    }

    $walletBd = getWalletBreakdown($pdo, $riderId, 'rider');

    $trips = [];
    $cancellationRate = 0.0;
    try {
        ensureReviewSchema($pdo);
        $trStmt = $pdo->prepare('
            SELECT r.*, u.name AS customer_name, COALESCE(u.rating, 5.00) AS customer_rating,
                   vc.name AS vehicle_name,
                   rev.user_rating_for_rider AS trip_rating
            FROM rides r
            LEFT JOIN users u ON r.user_id = u.id
            LEFT JOIN vehicle_categories vc ON r.vehicle_type = vc.slug
            LEFT JOIN ride_reviews rev ON rev.ride_id = r.id
            WHERE r.rider_id = ? AND r.status IN ("completed", "cancelled")
            ORDER BY r.id DESC
            LIMIT 50
        ');
        $trStmt->execute([$riderId]);
        $riderCancelCount = 0;
        $totalHistoryCount = 0;
        foreach ($trStmt->fetchAll() as $tr) {
            $totalHistoryCount++;
            $rawStatus = strtolower((string)($tr['status'] ?? 'completed'));
            $cancelledBy = strtolower((string)($tr['cancelled_by'] ?? ''));
            if ($rawStatus === 'cancelled') {
                $mappedStatus = ($cancelledBy === 'rider') ? 'cancelled_by_captain' : 'cancelled_by_passenger';
                if ($cancelledBy === 'rider') {
                    $riderCancelCount++;
                }
            } else {
                $mappedStatus = 'completed';
            }
            $fareAmt = (float)($tr['final_fare'] ?? $tr['estimated_fare'] ?? 0);
            $trips[] = [
                'id'                => (string)($tr['ride_code'] ?: ('#' . $tr['id'])),
                'passenger_name'    => (string)($tr['customer_name'] ?? 'Passenger'),
                'service_type'      => (string)($tr['vehicle_name'] ?: ucwords(str_replace('_', ' ', (string)($tr['vehicle_type'] ?? 'Go Bike')))),
                'pickup_address'    => (string)($tr['pickup_address'] ?? ''),
                'drop_address'      => (string)($tr['drop_address'] ?? ''),
                'trip_distance_km'  => (float)($tr['distance_km'] ?? 0),
                'trip_duration_min' => (int)($tr['duration_minutes'] ?? 0),
                'total_fare'        => $mappedStatus === 'completed' ? $fareAmt : 0.0,
                'captain_payout'    => $mappedStatus === 'completed' ? $fareAmt : 0.0,
                'platform_fee'      => 0.0,
                'incentive_bonus'   => 0.0,
                'tip_amount'        => 0.0,
                'payment_mode'      => (string)($tr['payment_mode'] ?? 'cash'),
                'status'            => $mappedStatus,
                'timestamp'         => (string)($tr['completed_at'] ?: $tr['cancelled_at'] ?: $tr['created_at'] ?: date('c')),
                'passenger_rating'  => (float)($tr['trip_rating'] ?? $tr['customer_rating'] ?? 5.0),
            ];
        }
        if ($totalHistoryCount > 0) {
            $cancellationRate = round(($riderCancelCount / $totalHistoryCount) * 100, 1);
        }
    } catch (Throwable $ignored) {
    }

    $demandInfo = [
        'zone_name'           => $riderCity !== '' ? $riderCity : 'Your Area',
        'searching_count'     => 0,
        'nearest_pickup'      => null,
        'nearest_distance_km' => null,
        'surge_label'         => 'Steady',
        'subtitle'            => 'Stay online to receive nearby ride requests',
    ];
    try {
        $dRows = $pdo->query("SELECT pickup_address, pickup_lat, pickup_lng FROM rides WHERE status = 'searching' ORDER BY id DESC LIMIT 30")->fetchAll();
        $searchingCount = count($dRows);
        $demandInfo['searching_count'] = $searchingCount;
        if ($searchingCount > 0) {
            $rLat = $rider['current_lat'] !== null ? (float)$rider['current_lat'] : null;
            $rLng = $rider['current_lng'] !== null ? (float)$rider['current_lng'] : null;
            $nearestDist = null;
            $nearestAddr = (string)($dRows[0]['pickup_address'] ?? '');
            if ($rLat !== null && $rLng !== null) {
                foreach ($dRows as $dr) {
                    if ($dr['pickup_lat'] === null || $dr['pickup_lng'] === null) continue;
                    $dKm = haversineDistanceKm($rLat, $rLng, (float)$dr['pickup_lat'], (float)$dr['pickup_lng']);
                    if ($nearestDist === null || $dKm < $nearestDist) {
                        $nearestDist = round($dKm, 1);
                        $nearestAddr = (string)($dr['pickup_address'] ?? '');
                    }
                }
            }
            $demandInfo['nearest_pickup'] = $nearestAddr;
            $demandInfo['nearest_distance_km'] = $nearestDist;
            $demandInfo['surge_label'] = $searchingCount >= 3 ? 'High Demand' : "$searchingCount Live";
            $demandInfo['subtitle'] = $nearestDist !== null
                ? "$searchingCount active request(s) • {$nearestDist} km away"
                : "$searchingCount active request(s) nearby";
        }
    } catch (Throwable $ignored) {
    }

    $walletBd = getWalletBreakdown($pdo, $riderId, 'rider');

    $trips = [];
    $cancellationRate = 0.0;
    try {
        ensureReviewSchema($pdo);
        $trStmt = $pdo->prepare('
            SELECT r.*, u.name AS customer_name, COALESCE(u.rating, 5.00) AS customer_rating,
                   vc.name AS vehicle_name,
                   rev.user_rating_for_rider AS trip_rating
            FROM rides r
            LEFT JOIN users u ON r.user_id = u.id
            LEFT JOIN vehicle_categories vc ON r.vehicle_type = vc.slug
            LEFT JOIN ride_reviews rev ON rev.ride_id = r.id
            WHERE r.rider_id = ? AND r.status IN ("completed", "cancelled")
            ORDER BY r.id DESC
            LIMIT 50
        ');
        $trStmt->execute([$riderId]);
        $riderCancelCount = 0;
        $totalHistoryCount = 0;
        foreach ($trStmt->fetchAll() as $tr) {
            $totalHistoryCount++;
            $rawStatus = strtolower((string)($tr['status'] ?? 'completed'));
            $cancelledBy = strtolower((string)($tr['cancelled_by'] ?? ''));
            if ($rawStatus === 'cancelled') {
                $mappedStatus = ($cancelledBy === 'rider') ? 'cancelled_by_captain' : 'cancelled_by_passenger';
                if ($cancelledBy === 'rider') {
                    $riderCancelCount++;
                }
            } else {
                $mappedStatus = 'completed';
            }
            $fareAmt = (float)($tr['final_fare'] ?? $tr['estimated_fare'] ?? 0);
            $trips[] = [
                'id'                => (string)($tr['ride_code'] ?: ('#' . $tr['id'])),
                'passenger_name'    => (string)($tr['customer_name'] ?? 'Passenger'),
                'service_type'      => (string)($tr['vehicle_name'] ?: ucwords(str_replace('_', ' ', (string)($tr['vehicle_type'] ?? 'Go Bike')))),
                'pickup_address'    => (string)($tr['pickup_address'] ?? ''),
                'drop_address'      => (string)($tr['drop_address'] ?? ''),
                'trip_distance_km'  => (float)($tr['distance_km'] ?? 0),
                'trip_duration_min' => (int)($tr['duration_minutes'] ?? 0),
                'total_fare'        => $mappedStatus === 'completed' ? $fareAmt : 0.0,
                'captain_payout'    => $mappedStatus === 'completed' ? $fareAmt : 0.0,
                'platform_fee'      => 0.0,
                'incentive_bonus'   => 0.0,
                'tip_amount'        => 0.0,
                'payment_mode'      => (string)($tr['payment_mode'] ?? 'cash'),
                'status'            => $mappedStatus,
                'timestamp'         => (string)($tr['completed_at'] ?: $tr['cancelled_at'] ?: $tr['created_at'] ?: date('c')),
                'passenger_rating'  => (float)($tr['trip_rating'] ?? $tr['customer_rating'] ?? 5.0),
            ];
        }
        if ($totalHistoryCount > 0) {
            $cancellationRate = round(($riderCancelCount / $totalHistoryCount) * 100, 1);
        }
    } catch (Throwable $ignored) {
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
            'today_earnings'       => (float)($todayStats['today_earnings'] ?? 0.00),
            'today_trips'          => (int)($todayStats['today_trips'] ?? 0),
            'total_trips'          => (int)($rider['total_rides'] ?? 0),
            'wallet_balance'       => $walletBd['balance'],
            'self_added_balance'   => $walletBd['self_added_balance'],
            'withdrawable_balance' => $walletBd['withdrawable_balance'],
            'rating'               => (float)($rider['rating'] ?? 5.00),
            'acceptance_rate'      => (float)($rider['acceptance_rate'] ?? 100.00),
            'cancellation_rate'    => $cancellationRate,
        ],
        'trips'                   => $trips,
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
        'active_ride'             => $activeRide,
        'demand_info'             => $demandInfo,
        'can_accept_new_rides'    => $subState['can_accept_new_rides'],
        'last_subscription'       => $subState['last_subscription'],
        'demo_mode'               => $demoMode,
    ]);
}

sendResponse(false, 'Method not allowed. Use GET or POST.', null, 405);
