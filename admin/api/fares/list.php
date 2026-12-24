<?php
/**
 * Admin Fetch Dynamic Fare Rules & Dispatch Settings API
 * Endpoint: GET /admin/api/fares/list
 * Optional: ?city=Nadia&zone_id=0&vehicle_type=bike
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/fare_helper.php';
require_once __DIR__ . '/../../../shared/notification_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'admin');

try {
    ensureFareSchema($pdo);

    $where  = [];
    $params = [];

    if (!empty($_GET['vehicle_type'])) {
        $where[]  = 'LOWER(fr.vehicle_type) = LOWER(?)';
        $params[] = trim((string)$_GET['vehicle_type']);
    }
    if (isset($_GET['city']) && $_GET['city'] !== '') {
        $cityFilter = trim((string)$_GET['city']);
        $where[]  = "(LOWER(fr.city) = LOWER(?) OR fr.city = '')";
        $params[] = $cityFilter;
    }
    if (isset($_GET['zone_id']) && $_GET['zone_id'] !== '' && is_numeric($_GET['zone_id'])) {
        $z = (int)$_GET['zone_id'];
        $where[]  = '(fr.zone_id = ? OR fr.zone_id = 0)';
        $params[] = $z;
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare("
        SELECT fr.*, vc.name AS vehicle_name
        FROM fare_rules fr
        LEFT JOIN vehicle_categories vc ON LOWER(fr.vehicle_type) = LOWER(vc.slug)
        $whereSql
        ORDER BY fr.city ASC, fr.zone_id ASC, fr.base_fare ASC, fr.id ASC
    ");
    $stmt->execute($params);
    $rules = array_map('formatFareRuleRow', $stmt->fetchAll());

    $dispStmt = $pdo->query('SELECT city, pickup_radius_km, request_timeout_sec FROM city_dispatch_settings ORDER BY city ASC');
    $dispatchSettings = array_map(static function (array $r) {
        return [
            'city'                => (string)$r['city'],
            'pickup_radius_km'    => (float)$r['pickup_radius_km'],
            'request_timeout_sec' => (int)$r['request_timeout_sec'],
        ];
    }, $dispStmt->fetchAll());

    sendResponse(true, 'Fare rules fetched successfully.', [
        'current_time_slot' => getCurrentTimeSlot(),
        'demo_mode'         => isDemoModeEnabled($pdo),
        'fare_rules'        => $rules,
        'dispatch_settings' => $dispatchSettings,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
