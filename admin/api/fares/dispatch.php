<?php
/**
 * Admin City Dispatch Radius (1.5 - 3.0 km) & Request Timeout (<= 59s) API
 * Endpoint: GET / POST /admin/api/fares/dispatch
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/fare_helper.php';

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST', 'PUT'], true)) {
    sendResponse(false, 'Method not allowed.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

try {
    ensureFareSchema($pdo);

    if ($method === 'GET') {
        $city = trim((string)($_GET['city'] ?? ''));
        if ($city !== '') {
            sendResponse(true, 'City dispatch settings fetched.', getCityDispatchSettings($pdo, $city));
        }
        $rows = $pdo->query('SELECT city, pickup_radius_km, request_timeout_sec FROM city_dispatch_settings ORDER BY city ASC')->fetchAll();
        $list = array_map(static function (array $r) {
            return [
                'city'                => (string)$r['city'],
                'pickup_radius_km'    => (float)$r['pickup_radius_km'],
                'request_timeout_sec' => (int)$r['request_timeout_sec'],
            ];
        }, $rows);
        sendResponse(true, 'All dispatch settings fetched.', ['settings' => $list]);
    }

    $input  = getJsonInput();
    $city   = trim((string)($input['city'] ?? ''));
    $radius = isset($input['pickup_radius_km']) && is_numeric($input['pickup_radius_km'])
        ? (float)$input['pickup_radius_km']
        : null;
    $timeout = isset($input['request_timeout_sec']) && is_numeric($input['request_timeout_sec'])
        ? (int)$input['request_timeout_sec']
        : 59;

    if ($city === '' || $radius === null) {
        sendResponse(false, 'city and pickup_radius_km are required.', null, 422);
    }

    if ($radius < 1.5 || $radius > 3.0) {
        sendResponse(false, 'Pickup radius must stay strictly between 1.5 km and 3.0 km.', null, 422);
    }
    if ($timeout < 15 || $timeout > 59) {
        sendResponse(false, 'Ride request timeout must stay between 15 and 59 seconds.', null, 422);
    }

    $pdo->prepare('
        INSERT INTO city_dispatch_settings (city, pickup_radius_km, request_timeout_sec, updated_by)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            pickup_radius_km    = VALUES(pickup_radius_km),
            request_timeout_sec = VALUES(request_timeout_sec),
            updated_by          = VALUES(updated_by)
    ')->execute([$city, round($radius, 2), $timeout, $adminId]);

    sendResponse(true, "Dispatch settings updated for {$city}.", getCityDispatchSettings($pdo, $city));
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
