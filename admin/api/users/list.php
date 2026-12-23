<?php
/**
 * Admin Fetch All Users with Details API (Admin Only)
 * Endpoint: GET /admin/api/users/list
 * Optional query params: ?id=1, ?status=active, ?search=rahul, ?page=1&limit=20
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/review_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

// Admin only
authenticate($pdo, 'admin');

try {
    ensureReviewSchema($pdo);
    $where  = ['u.role = "user"'];
    $params = [];

    if (!empty($_GET['id'])) {
        $where[]  = 'u.id = ?';
        $params[] = (int)$_GET['id'];
    }

    if (!empty($_GET['status'])) {
        $where[]  = 'u.status = ?';
        $params[] = trim($_GET['status']);
    }

    if (!empty($_GET['search'])) {
        $search   = '%' . trim($_GET['search']) . '%';
        $where[]  = '(u.name LIKE ? OR u.phone LIKE ? OR u.email LIKE ?)';
        $params[] = $search;
        $params[] = $search;
        $params[] = $search;
    }

    $whereSql = 'WHERE ' . implode(' AND ', $where);

    $page   = max(1, (int)($_GET['page'] ?? 1));
    $limit  = min(100, max(1, (int)($_GET['limit'] ?? 20)));
    $offset = ($page - 1) * $limit;

    // Count total matching users
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM users u $whereSql");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    // Fetch users with wallet balance and ride counts
    $sql = "
        SELECT
            u.id, u.name, u.email, u.phone, u.role, u.status,
            COALESCE(u.rating, 5.00) AS rating,
            u.profile_photo, u.emergency_contact, u.created_at, u.updated_at,
            COALESCE(w.balance, 0.00) AS wallet_balance,
            COUNT(DISTINCT r.id) AS total_rides,
            COUNT(DISTINCT CASE WHEN r.status = 'completed' THEN r.id END) AS completed_rides
        FROM users u
        LEFT JOIN wallets w ON u.id = w.user_id
        LEFT JOIN rides r ON u.id = r.user_id
        $whereSql
        GROUP BY u.id, w.balance
        ORDER BY u.id DESC
        LIMIT $limit OFFSET $offset
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll();

    // Fetch saved addresses for these users in one query
    $addressesByUser = [];
    if (!empty($users)) {
        $userIds = array_column($users, 'id');
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $addrStmt = $pdo->prepare("
            SELECT id, user_id, title, address, latitude, longitude
            FROM user_saved_addresses
            WHERE user_id IN ($placeholders)
            ORDER BY id DESC
        ");
        $addrStmt->execute($userIds);
        foreach ($addrStmt->fetchAll() as $addr) {
            $uId = (int)$addr['user_id'];
            unset($addr['user_id']);
            $addr['id'] = (int)$addr['id'];
            $addressesByUser[$uId][] = $addr;
        }
    }

    // Format types cleanly
    foreach ($users as &$user) {
        $uId = (int)$user['id'];
        $user['id']              = $uId;
        $user['rating']          = (float)($user['rating'] ?? 5.00);
        $user['wallet_balance']  = (float)$user['wallet_balance'];
        $user['total_rides']     = (int)$user['total_rides'];
        $user['completed_rides'] = (int)$user['completed_rides'];
        $user['saved_addresses'] = $addressesByUser[$uId] ?? [];
    }
    unset($user);

    sendResponse(true, 'Users fetched successfully.', [
        'users' => $users,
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
