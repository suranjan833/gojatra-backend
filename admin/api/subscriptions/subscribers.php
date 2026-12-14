<?php
/**
 * Admin Fetch Riders Who Took Subscriptions API
 * Endpoint: GET /admin/api/subscriptions/subscribers
 * Optional query params: ?rider_id=2, ?plan_id=1, ?vehicle_type=bike, ?status=active|expired|cancelled, ?search=, ?page=1&limit=20
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/subscription_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'admin');

try {
    syncExpiredSubscriptions($pdo);

    $where  = [];
    $params = [];

    if (!empty($_GET['rider_id'])) {
        $where[]  = 'rs.rider_id = ?';
        $params[] = (int)$_GET['rider_id'];
    }
    if (!empty($_GET['plan_id'])) {
        $where[]  = 'rs.plan_id = ?';
        $params[] = (int)$_GET['plan_id'];
    }
    if (!empty($_GET['vehicle_type'])) {
        $where[]  = 'rs.vehicle_type = ?';
        $params[] = trim($_GET['vehicle_type']);
    }
    if (!empty($_GET['status']) && in_array($_GET['status'], ['active', 'expired', 'cancelled'], true)) {
        $where[]  = 'rs.status = ?';
        $params[] = $_GET['status'];
    }
    if (!empty($_GET['search'])) {
        $search   = '%' . trim($_GET['search']) . '%';
        $where[]  = '(u.name LIKE ? OR u.phone LIKE ? OR rs.subscription_code LIKE ? OR sp.plan_code LIKE ?)';
        $params[] = $search;
        $params[] = $search;
        $params[] = $search;
        $params[] = $search;
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $page     = max(1, (int)($_GET['page'] ?? 1));
    $limit    = min(100, max(1, (int)($_GET['limit'] ?? 20)));
    $offset   = ($page - 1) * $limit;

    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM rider_subscriptions rs
        INNER JOIN users u ON rs.rider_id = u.id
        LEFT JOIN subscription_plans sp ON rs.plan_id = sp.id
        $whereSql
    ");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT
            rs.id, rs.subscription_code, rs.rider_id, rs.plan_id, rs.vehicle_type,
            rs.amount_paid, rs.payment_mode, rs.txn_reference, rs.duration_days,
            rs.starts_at, rs.expires_at, rs.status, rs.created_at,
            u.name AS rider_name, u.phone AS rider_phone, u.email AS rider_email,
            rp.vehicle_number, rp.kyc_status,
            sp.plan_code, vc.name AS vehicle_name
        FROM rider_subscriptions rs
        INNER JOIN users u ON rs.rider_id = u.id
        LEFT JOIN rider_profiles rp ON u.id = rp.user_id
        LEFT JOIN subscription_plans sp ON rs.plan_id = sp.id
        LEFT JOIN vehicle_categories vc ON rs.vehicle_type = vc.slug
        $whereSql
        ORDER BY rs.id DESC
        LIMIT $limit OFFSET $offset
    ");
    $stmt->execute($params);

    $subscribers = [];
    foreach ($stmt->fetchAll() as $row) {
        $remaining = max(0, strtotime($row['expires_at']) - time());
        $subscribers[] = [
            'id'                => (int)$row['id'],
            'subscription_code' => $row['subscription_code'],
            'status'            => $row['status'],
            'amount_paid'       => (float)$row['amount_paid'],
            'payment_mode'      => $row['payment_mode'],
            'txn_reference'     => $row['txn_reference'],
            'duration_days'     => (int)$row['duration_days'],
            'starts_at'         => $row['starts_at'],
            'expires_at'        => $row['expires_at'],
            'remaining_seconds' => $row['status'] === 'active' ? $remaining : 0,
            'remaining_days'    => $row['status'] === 'active' ? (int)ceil($remaining / 86400) : 0,
            'rider' => [
                'id'             => (int)$row['rider_id'],
                'name'           => $row['rider_name'],
                'phone'          => $row['rider_phone'],
                'email'          => $row['rider_email'],
                'vehicle_number' => $row['vehicle_number'],
                'kyc_status'     => $row['kyc_status'],
            ],
            'plan' => [
                'id'           => (int)$row['plan_id'],
                'plan_code'    => $row['plan_code'],
                'vehicle_type' => $row['vehicle_type'],
                'vehicle_name' => $row['vehicle_name'] ?? ucfirst($row['vehicle_type']),
            ],
            'created_at'        => $row['created_at'],
        ];
    }

    $statsRow = $pdo->query("
        SELECT
            COUNT(*) AS total_subscriptions,
            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_subscriptions,
            SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) AS expired_subscriptions,
            COALESCE(SUM(amount_paid), 0.00) AS total_revenue
        FROM rider_subscriptions
    ")->fetch();

    sendResponse(true, 'Subscribers fetched successfully.', [
        'summary' => [
            'total_subscriptions'   => (int)($statsRow['total_subscriptions'] ?? 0),
            'active_subscriptions'  => (int)($statsRow['active_subscriptions'] ?? 0),
            'expired_subscriptions' => (int)($statsRow['expired_subscriptions'] ?? 0),
            'total_revenue'         => (float)($statsRow['total_revenue'] ?? 0),
        ],
        'subscribers' => $subscribers,
        'pagination' => [
            'total'       => $total,
            'page'        => $page,
            'limit'       => $limit,
            'total_pages' => (int)ceil($total / $limit),
        ],
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
