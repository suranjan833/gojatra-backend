<?php
/**
 * Rider Fetch Available Subscription Plans API
 * Endpoint: GET /app/api/rider/subscriptions/plans
 * Optional query param: ?vehicle_type=all (defaults to rider's registered vehicle_type)
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/subscription_helper.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];

try {
    ensureSubscriptionSchema($pdo);
    syncExpiredSubscriptions($pdo);

    $profStmt = $pdo->prepare('SELECT vehicle_type, current_lat, current_lng FROM rider_profiles WHERE user_id = ? LIMIT 1');
    $profStmt->execute([$riderId]);
    $profile = $profStmt->fetch();
    $riderVehicle = $profile['vehicle_type'] ?? '';

    $city = trim((string)($_GET['city'] ?? ''));
    if ($city === '' && !empty($profile['current_lat']) && !empty($profile['current_lng'])) {
        $zone = findContainingZone($pdo, (float)$profile['current_lat'], (float)$profile['current_lng'], true);
        if ($zone && !empty($zone['city'])) {
            $city = (string)$zone['city'];
        }
    }

    $filterVehicle = trim((string)($_GET['vehicle_type'] ?? $riderVehicle));

    $where  = ['sp.status = "active"', '(vc.id IS NULL OR (vc.is_active = 1 AND vc.is_coming_soon = 0))'];
    $params = [];

    if ($filterVehicle !== '' && $filterVehicle !== 'all') {
        $where[]  = 'sp.vehicle_type = ?';
        $params[] = $filterVehicle;
    }
    if ($city !== '') {
        $where[]  = "(LOWER(sp.city) = LOWER(?) OR sp.city = '')";
        $params[] = $city;
    } else {
        $where[] = "sp.city = ''";
    }

    $whereSql = 'WHERE ' . implode(' AND ', $where);
    $stmt = $pdo->prepare("
        SELECT sp.*, vc.name AS vehicle_name
        FROM subscription_plans sp
        LEFT JOIN vehicle_categories vc ON sp.vehicle_type = vc.slug
        $whereSql
        ORDER BY (sp.city != '') DESC, sp.amount ASC, sp.id DESC
    ");
    $stmt->execute($params);
    $plans = array_map('formatPlanRow', $stmt->fetchAll());

    $subState = getRiderSubscriptionState($pdo, $riderId, $city);
    $trialStatus = $subState['trial_status'] ?? getSubscriptionTrialStatus($pdo, $city);

    sendResponse(true, 'Subscription plans fetched successfully.', [
        'city'                    => $city ?: 'Default',
        'is_free_trial_active'    => !empty($subState['is_free_trial_active']),
        'trial_status'            => $trialStatus,
        'rider_vehicle_type'      => $riderVehicle ?: null,
        'subscription_status'     => $subState['subscription_status'],
        'active_subscription'     => $subState['active_subscription'],
        'queued_subscriptions'    => $subState['queued_subscriptions'],
        'queued_count'            => $subState['queued_count'],
        'max_queued_passes'       => $subState['max_queued_passes'] ?? MAX_QUEUED_SUBSCRIPTIONS,
        'can_queue_more'          => $subState['can_queue_more'] ?? true,
        'overall_expires_at'      => $subState['overall_expires_at'],
        'total_remaining_seconds' => $subState['total_remaining_seconds'],
        'total_remaining_days'    => $subState['total_remaining_days'],
        'expiring_soon'           => $subState['expiring_soon'],
        'plans'                   => $plans,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
