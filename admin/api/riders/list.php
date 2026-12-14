<?php
/**
 * Admin Fetch Riders with Submitted Documents API (Admin Only)
 * Endpoint: GET /admin/api/riders/list
 * Optional query params: ?id=1, ?kyc_status=pending_approval, ?status=active, ?search=, ?page=1&limit=20
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/rider_helper.php';
require_once __DIR__ . '/../../../shared/subscription_helper.php';
require_once __DIR__ . '/../../../shared/cleanup_incomplete_signups.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'admin');
runPeriodicIncompleteSignupCleanup($pdo, 3);

try {
    $where  = ['u.role = "rider"'];
    $params = [];

    if (!empty($_GET['id'])) {
        $where[]  = 'u.id = ?';
        $params[] = (int)$_GET['id'];
    }

    if (!empty($_GET['kyc_status'])) {
        $where[]  = 'COALESCE(rp.kyc_status, "incomplete") = ?';
        $params[] = trim($_GET['kyc_status']);
    }

    if (!empty($_GET['status'])) {
        $where[]  = 'u.status = ?';
        $params[] = trim($_GET['status']);
    }

    if (!empty($_GET['search'])) {
        $search   = '%' . trim($_GET['search']) . '%';
        $where[]  = '(u.name LIKE ? OR u.phone LIKE ? OR rp.vehicle_number LIKE ?)';
        $params[] = $search;
        $params[] = $search;
        $params[] = $search;
    }

    $whereSql = 'WHERE ' . implode(' AND ', $where);
    $page     = max(1, (int)($_GET['page'] ?? 1));
    $limit    = min(100, max(1, (int)($_GET['limit'] ?? 20)));
    $offset   = ($page - 1) * $limit;

    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM users u
        LEFT JOIN rider_profiles rp ON u.id = rp.user_id
        $whereSql
    ");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "
        SELECT
            u.id, u.name, u.email, u.phone, u.status AS account_status,
            u.emergency_contact, u.created_at,
            COALESCE(w.balance, 0.00) AS wallet_balance,
            rp.dob, rp.vehicle_type, rp.vehicle_number, rp.vehicle_model, rp.vehicle_color,
            rp.license_number, rp.rc_number, rp.selfie_path,
            rp.is_online, rp.is_verified,
            COALESCE(rp.kyc_status, 'incomplete') AS kyc_status,
            rp.rejection_reason, rp.block_reason, rp.rating, rp.total_rides, rp.reviewed_at
        FROM users u
        LEFT JOIN wallets w ON u.id = w.user_id
        LEFT JOIN rider_profiles rp ON u.id = rp.user_id
        $whereSql
        ORDER BY u.id DESC
        LIMIT $limit OFFSET $offset
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $riders = $stmt->fetchAll();

    $docsByRider = [];
    if (!empty($riders)) {
        $riderIds = array_column($riders, 'id');
        $placeholders = implode(',', array_fill(0, count($riderIds), '?'));
        $docStmt = $pdo->prepare("
            SELECT id, user_id, doc_type, doc_label, doc_number, file_path, expiry_date, status, rejection_reason, created_at
            FROM rider_documents
            WHERE user_id IN ($placeholders)
            ORDER BY id DESC
        ");
        $docStmt->execute($riderIds);
        foreach ($docStmt->fetchAll() as $doc) {
            $rId = (int)$doc['user_id'];
            unset($doc['user_id']);
            $doc['id']          = (int)$doc['id'];
            $doc['is_verified'] = ($doc['status'] === 'approved');
            $docsByRider[$rId][] = $doc;
        }
    }

    foreach ($riders as &$r) {
        $rId = (int)$r['id'];
        $docs = $docsByRider[$rId] ?? [];
        $subState = getRiderSubscriptionState($pdo, $rId);
        $r['id']                      = $rId;
        $r['wallet_balance']          = (float)$r['wallet_balance'];
        $r['is_online']               = $subState['has_active_subscription'] ? (bool)$r['is_online'] : false;
        $r['is_verified']             = (bool)$r['is_verified'];
        $r['rating']                  = (float)($r['rating'] ?? 5.00);
        $r['total_rides']             = (int)($r['total_rides'] ?? 0);
        $r['documents']               = $docs;
        $r['doc_summary']             = getRiderKycReviewSummary($pdo, $rId);
        $r['has_active_subscription'] = $subState['has_active_subscription'];
        $r['subscription_status']     = $subState['subscription_status'];
        $r['active_subscription']     = $subState['active_subscription'];
    }
    unset($r);

    sendResponse(true, 'Riders fetched successfully.', [
        'riders' => $riders,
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
