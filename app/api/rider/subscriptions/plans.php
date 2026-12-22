<?php
/**
 * Rider Fetch Available Subscription Plans API
 * Endpoint: GET /app/api/rider/subscriptions/plans
 * Optional query param: ?vehicle_type=all (defaults to rider's registered vehicle_type)
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/subscription_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];

try {
    syncExpiredSubscriptions($pdo);

    $profStmt = $pdo->prepare('SELECT vehicle_type FROM rider_profiles WHERE user_id = ? LIMIT 1');
    $profStmt->execute([$riderId]);
    $profile = $profStmt->fetch();
    $riderVehicle = $profile['vehicle_type'] ?? '';

    $filterVehicle = trim((string)($_GET['vehicle_type'] ?? $riderVehicle));

    $where  = ['sp.status = "active"', '(vc.id IS NULL OR (vc.is_active = 1 AND vc.is_coming_soon = 0))'];
    $params = [];

    if ($filterVehicle !== '' && $filterVehicle !== 'all') {
        $where[]  = 'sp.vehicle_type = ?';
        $params[] = $filterVehicle;
    }

    $whereSql = 'WHERE ' . implode(' AND ', $where);
    $stmt = $pdo->prepare("
        SELECT sp.*, vc.name AS vehicle_name
        FROM subscription_plans sp
        LEFT JOIN vehicle_categories vc ON sp.vehicle_type = vc.slug
        $whereSql
        ORDER BY sp.amount ASC, sp.id DESC
    ");
    $stmt->execute($params);
    $plans = array_map('formatPlanRow', $stmt->fetchAll());

    $subState = getRiderSubscriptionState($pdo, $riderId);

    sendResponse(true, 'Subscription plans fetched successfully.', [
        'rider_vehicle_type'      => $riderVehicle ?: null,
        'active_subscription'     => $subState['active_subscription'],
        'queued_subscriptions'    => $subState['queued_subscriptions'],
        'queued_count'            => $subState['queued_count'],
        'overall_expires_at'      => $subState['overall_expires_at'],
        'total_remaining_seconds' => $subState['total_remaining_seconds'],
        'total_remaining_days'    => $subState['total_remaining_days'],
        'expiring_soon'           => $subState['expiring_soon'],
        'plans'                   => $plans,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
