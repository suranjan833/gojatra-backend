<?php
/**
 * Admin City & Zone-wise Vehicle Feature Flags API
 * Endpoint: GET / POST /admin/api/vehicles/city_flags
 * GET: ?city=Nadia&zone_id=0 -> returns categories with is_enabled_in_city
 * POST: {"city": "Nadia", "zone_id": 0, "vehicle_slug": "go_mini", "is_enabled": false}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/vehicle_helper.php';

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST', 'PUT'], true)) {
    sendResponse(false, 'Method not allowed.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

try {
    ensureCityVehicleFlagsTable($pdo);

    if ($method === 'GET') {
        $city   = trim((string)($_GET['city'] ?? 'Kolkata'));
        $zoneId = isset($_GET['zone_id']) && is_numeric($_GET['zone_id']) ? max(0, (int)$_GET['zone_id']) : 0;

        $categories = fetchVehicleCategories($pdo, true, ['include_inactive' => 1]);
        $result = array_map(function (array $cat) use ($pdo, $city, $zoneId) {
            $cat['city'] = $city;
            $cat['zone_id'] = $zoneId;
            $cat['is_enabled_in_city'] = isVehicleEnabledInCity($pdo, $city, (string)$cat['slug'], $zoneId > 0 ? $zoneId : null);
            return $cat;
        }, $categories);

        sendResponse(true, 'City vehicle flags fetched successfully.', [
            'city'     => $city,
            'zone_id'  => $zoneId,
            'vehicles' => $result,
        ]);
    }

    $input     = getJsonInput();
    $city      = trim((string)($input['city'] ?? ''));
    $zoneId    = isset($input['zone_id']) && is_numeric($input['zone_id']) ? max(0, (int)$input['zone_id']) : 0;
    $slug      = strtolower(trim((string)($input['vehicle_slug'] ?? $input['slug'] ?? '')));
    $isEnabled = isset($input['is_enabled']) ? (int)filter_var($input['is_enabled'], FILTER_VALIDATE_BOOLEAN) : null;

    if ($city === '' || $slug === '' || $isEnabled === null) {
        sendResponse(false, 'city, vehicle_slug, and is_enabled are required.', null, 422);
    }

    if ($isEnabled === 1) {
        assertVehicleAvailable($pdo, $slug, null);
    }

    $pdo->prepare('
        INSERT INTO city_vehicle_flags (city, zone_id, vehicle_slug, is_enabled, updated_by)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            is_enabled = VALUES(is_enabled),
            updated_by = VALUES(updated_by)
    ')->execute([$city, $zoneId, $slug, $isEnabled, $adminId]);

    sendResponse(true, "{$slug} in {$city}" . ($zoneId > 0 ? " (Zone #{$zoneId})" : '') . ' is now ' . ($isEnabled ? 'ON' : 'OFF') . '.', [
        'city'         => $city,
        'zone_id'      => $zoneId,
        'vehicle_slug' => $slug,
        'is_enabled'   => (bool)$isEnabled,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
