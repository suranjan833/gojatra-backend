<?php
/**
 * Admin Fetch Service Zones API
 * Endpoint: GET /admin/api/zones/list
 * Optional: ?id=1, ?is_active=1|0, ?search=
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/zone_helper.php';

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
    if (isset($_GET['is_active']) && $_GET['is_active'] !== '') {
        $where[]  = 'is_active = ?';
        $params[] = (int)$_GET['is_active'] ? 1 : 0;
    }
    if (!empty($_GET['search'])) {
        $s = '%' . trim((string)$_GET['search']) . '%';
        $where[]  = '(name LIKE ? OR city LIKE ? OR state LIKE ? OR zone_code LIKE ?)';
        $params[] = $s;
        $params[] = $s;
        $params[] = $s;
        $params[] = $s;
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare("SELECT * FROM service_zones $whereSql ORDER BY id DESC");
    $stmt->execute($params);
    $zones = array_map('formatZoneRow', $stmt->fetchAll());

    $activeCount = (int)$pdo->query('SELECT COUNT(*) FROM service_zones WHERE is_active = 1')->fetchColumn();

    sendResponse(true, 'Service zones fetched successfully.', [
        'summary' => [
            'total_zones'  => count($zones),
            'active_zones' => $activeCount,
        ],
        'zones' => $zones,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
