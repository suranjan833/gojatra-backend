<?php
/**
 * Admin Fetch Offers & Promos API
 * Endpoint: GET /admin/api/offers/list
 * Optional query params: ?id=1, ?target_role=user|rider|all, ?status=active|inactive|expired|scheduled, ?search=
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/offer_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'admin');

try {
    $where  = [];
    $params = [];

    if (!empty($_GET['id'])) {
        $where[]  = 'id = ?';
        $params[] = (int)$_GET['id'];
    }
    if (!empty($_GET['target_role']) && in_array($_GET['target_role'], ['user', 'rider', 'all'], true)) {
        $where[]  = 'target_role = ?';
        $params[] = $_GET['target_role'];
    }
    if (!empty($_GET['status'])) {
        $st = strtolower(trim($_GET['status']));
        if ($st === 'active') {
            $where[] = '(status = "active" AND (starts_at IS NULL OR starts_at <= NOW()) AND (expires_at IS NULL OR expires_at > NOW()))';
        } elseif ($st === 'expired') {
            $where[] = '(expires_at IS NOT NULL AND expires_at <= NOW())';
        } elseif ($st === 'scheduled') {
            $where[] = '(status = "active" AND starts_at IS NOT NULL AND starts_at > NOW())';
        } elseif ($st === 'inactive') {
            $where[] = 'status = "inactive"';
        }
    }
    if (!empty($_GET['search'])) {
        $s = '%' . trim($_GET['search']) . '%';
        $where[]  = '(code LIKE ? OR title LIKE ? OR tag LIKE ?)';
        $params[] = $s;
        $params[] = $s;
        $params[] = $s;
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare("SELECT * FROM offers_promos $whereSql ORDER BY id DESC");
    $stmt->execute($params);
    $offers = array_map(fn($row) => formatOfferRow($row), $stmt->fetchAll());

    $activeCount  = (int)$pdo->query('SELECT COUNT(*) FROM offers_promos WHERE status = "active" AND (starts_at IS NULL OR starts_at <= NOW()) AND (expires_at IS NULL OR expires_at > NOW())')->fetchColumn();
    $expiredCount = (int)$pdo->query('SELECT COUNT(*) FROM offers_promos WHERE expires_at IS NOT NULL AND expires_at <= NOW()')->fetchColumn();
    $userCount    = (int)$pdo->query('SELECT COUNT(*) FROM offers_promos WHERE target_role IN ("user", "all")')->fetchColumn();
    $riderCount   = (int)$pdo->query('SELECT COUNT(*) FROM offers_promos WHERE target_role IN ("rider", "all")')->fetchColumn();

    sendResponse(true, 'Offers fetched successfully.', [
        'summary' => [
            'total_offers'   => count($offers),
            'active_offers'  => $activeCount,
            'expired_offers' => $expiredCount,
            'user_offers'    => $userCount,
            'rider_offers'   => $riderCount,
        ],
        'offers' => $offers,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
