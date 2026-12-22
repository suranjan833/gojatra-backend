<?php
/**
 * Admin Fetch Subscriptions API
 * Endpoint: GET /admin/api/subscriptions/list
 * Optional query params: ?id=1, ?search=, ?vehicle_type=bike, ?status=active|inactive, ?from_date=YYYY-MM-DD, ?to_date=YYYY-MM-DD, ?start_time=HH:MM, ?end_time=HH:MM
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/subscription_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'admin');

try {
    ensureSubscriptionSchema($pdo);
    syncExpiredSubscriptions($pdo);

    $where  = [];
    $params = [];

    if (!empty($_GET['id'])) {
        $where[]  = 'sp.id = ?';
        $params[] = (int)$_GET['id'];
    }
    if (!empty($_GET['vehicle_type'])) {
        $where[]  = 'sp.vehicle_type = ?';
        $params[] = trim($_GET['vehicle_type']);
    }
    if (!empty($_GET['status']) && in_array($_GET['status'], ['active', 'inactive'], true)) {
        $where[]  = 'sp.status = ?';
        $params[] = $_GET['status'];
    }
    if (!empty($_GET['from_date'])) {
        $where[]  = 'sp.from_date >= ?';
        $params[] = trim($_GET['from_date']);
    }
    if (!empty($_GET['to_date'])) {
        $where[]  = 'sp.to_date <= ?';
        $params[] = trim($_GET['to_date']);
    }
    if (!empty($_GET['start_time'])) {
        $st       = trim($_GET['start_time']);
        $where[]  = 'sp.start_time = ?';
        $params[] = strlen($st) === 5 ? $st . ':00' : $st;
    }
    if (!empty($_GET['end_time'])) {
        $et       = trim($_GET['end_time']);
        $where[]  = 'sp.end_time = ?';
        $params[] = strlen($et) === 5 ? $et . ':00' : $et;
    }
    if (!empty($_GET['search'])) {
        $search   = '%' . trim($_GET['search']) . '%';
        $where[]  = '(sp.plan_code LIKE ? OR sp.vehicle_type LIKE ? OR vc.name LIKE ?)';
        $params[] = $search;
        $params[] = $search;
        $params[] = $search;
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $stmt = $pdo->prepare("
        SELECT
            sp.*,
            vc.name AS vehicle_name,
            COUNT(DISTINCT rs.id) AS subscribers_count
        FROM subscription_plans sp
        LEFT JOIN vehicle_categories vc ON sp.vehicle_type = vc.slug
        LEFT JOIN rider_subscriptions rs ON sp.id = rs.plan_id AND rs.status = 'active'
        $whereSql
        GROUP BY sp.id, vc.name
        ORDER BY sp.id DESC
    ");
    $stmt->execute($params);
    $plans = array_map('formatPlanRow', $stmt->fetchAll());

    // Summary counts for top badges (e.g., 4 Active Plans, 5 Vehicle Types)
    $activeCount = (int)$pdo->query('SELECT COUNT(*) FROM subscription_plans WHERE status = "active"')->fetchColumn();
    $totalCount  = (int)$pdo->query('SELECT COUNT(*) FROM subscription_plans')->fetchColumn();
    $vehCount    = (int)$pdo->query('SELECT COUNT(*) FROM vehicle_categories WHERE is_active = 1')->fetchColumn();

    $trialRows = $pdo->query('SELECT * FROM subscription_trial_settings ORDER BY city ASC')->fetchAll();
    $trialSettings = array_map('formatTrialRow', $trialRows);

    sendResponse(true, 'Subscription plans fetched successfully.', [
        'summary' => [
            'active_plans'        => $activeCount,
            'total_plans'         => $totalCount,
            'vehicle_types_count' => $vehCount,
        ],
        'plans'          => $plans,
        'trial_settings' => $trialSettings,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
