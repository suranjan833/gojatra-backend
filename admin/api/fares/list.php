<?php
/**
 * Admin Fetch Dynamic Fare Rules API
 * Endpoint: GET /admin/api/fares/list
 * Optional: ?vehicle_type=bike
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/fare_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'admin');

try {
    $where  = [];
    $params = [];
    if (!empty($_GET['vehicle_type'])) {
        $where[]  = 'fr.vehicle_type = ?';
        $params[] = trim((string)$_GET['vehicle_type']);
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare("
        SELECT fr.*, vc.name AS vehicle_name
        FROM fare_rules fr
        LEFT JOIN vehicle_categories vc ON fr.vehicle_type = vc.slug
        $whereSql
        ORDER BY fr.base_fare ASC, fr.id ASC
    ");
    $stmt->execute($params);
    $rules = array_map('formatFareRuleRow', $stmt->fetchAll());

    sendResponse(true, 'Fare tariff rules fetched successfully.', [
        'current_time_slot' => getCurrentTimeSlot(),
        'fare_rules'        => $rules,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
