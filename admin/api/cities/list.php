<?php
/**
 * Admin Fetch Cities API
 * Endpoint: GET /admin/api/cities/list
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/city_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'admin');

try {
    ensureCitiesTable($pdo);

    $stmt = $pdo->query('SELECT * FROM cities WHERE is_active = 1 ORDER BY id ASC');
    $cities = array_map('formatCityRow', $stmt->fetchAll());

    sendResponse(true, 'Cities fetched successfully.', [
        'total'  => count($cities),
        'cities' => $cities,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
