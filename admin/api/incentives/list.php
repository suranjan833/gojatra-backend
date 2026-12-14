<?php
/**
 * Admin Fetch Rider Incentives / Quests API
 * Endpoint: GET /admin/api/incentives/list
 * Optional query params: ?id=1, ?status=active|inactive, ?period_type=today|week|month, ?vehicle_type=, ?search=
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/incentives_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'admin');

try {
    ensureIncentivesTables($pdo);

    $where  = [];
    $params = [];

    if (!empty($_GET['id'])) {
        $where[]  = 'ri.id = ?';
        $params[] = (int)$_GET['id'];
    }
    if (!empty($_GET['status']) && in_array($_GET['status'], ['active', 'inactive'], true)) {
        $where[]  = 'ri.status = ?';
        $params[] = $_GET['status'];
    }
    if (!empty($_GET['period_type']) && in_array($_GET['period_type'], ['today', 'week', 'month'], true)) {
        $where[]  = 'ri.period_type = ?';
        $params[] = $_GET['period_type'];
    }
    if (!empty($_GET['vehicle_type'])) {
        $where[]  = 'COALESCE(NULLIF(ri.vehicle_type, ""), "all") = ?';
        $params[] = trim((string)$_GET['vehicle_type']);
    }
    if (!empty($_GET['search'])) {
        $search   = '%' . trim((string)$_GET['search']) . '%';
        $where[]  = '(ri.title LIKE ? OR ri.description LIKE ? OR ri.incentive_code LIKE ?)';
        $params[] = $search;
        $params[] = $search;
        $params[] = $search;
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $stmt = $pdo->prepare("
        SELECT
            ri.*,
            COUNT(ric.id) AS claims_count,
            COALESCE(SUM(ric.bonus_amount), 0.00) AS total_credited
        FROM rider_incentives ri
        LEFT JOIN rider_incentive_claims ric ON ri.id = ric.incentive_id
        $whereSql
        GROUP BY ri.id
        ORDER BY ri.id DESC
    ");
    $stmt->execute($params);
    $incentives = array_map('formatIncentiveRow', $stmt->fetchAll());

    $activeCount = (int)$pdo->query('SELECT COUNT(*) FROM rider_incentives WHERE status = "active"')->fetchColumn();
    $totalCount  = (int)$pdo->query('SELECT COUNT(*) FROM rider_incentives')->fetchColumn();

    sendResponse(true, 'Incentives fetched successfully.', [
        'summary' => [
            'active_incentives' => $activeCount,
            'total_incentives'  => $totalCount,
        ],
        'incentives' => $incentives,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
