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

    $where  = ['sp.status = "active"'];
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

    // Fetch rider's active subscription if any
    $activeStmt = $pdo->prepare('
        SELECT rs.*, sp.plan_code
        FROM rider_subscriptions rs
        LEFT JOIN subscription_plans sp ON rs.plan_id = sp.id
        WHERE rs.rider_id = ? AND rs.status = "active" AND rs.expires_at > NOW()
        ORDER BY rs.id DESC LIMIT 1
    ');
    $activeStmt->execute([$riderId]);
    $active = $activeStmt->fetch() ?: null;

    if ($active) {
        $active['id'] = (int)$active['id'];
        $active['plan_id'] = (int)$active['plan_id'];
        $active['amount_paid'] = (float)$active['amount_paid'];
        $remSec = max(0, strtotime($active['expires_at']) - time());
        $active['remaining_seconds'] = $remSec;
        $active['remaining_days']    = (int)ceil($remSec / 86400);
    }

    sendResponse(true, 'Subscription plans fetched successfully.', [
        'rider_vehicle_type'  => $riderVehicle ?: null,
        'active_subscription' => $active,
        'plans'               => $plans,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
