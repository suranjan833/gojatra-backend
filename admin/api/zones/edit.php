<?php
/**
 * Admin Edit Service Zone API
 * Endpoint: PUT / POST /admin/api/zones/edit
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/zone_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use PUT or POST.', null, 405);
}

authenticate($pdo, 'admin');

$input = getJsonInput();
$id = (int)($input['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    sendResponse(false, 'Valid zone id is required.', null, 422, ['id' => ['Valid id is required.']]);
}

try {
    $check = $pdo->prepare('SELECT * FROM service_zones WHERE id = ? LIMIT 1');
    $check->execute([$id]);
    if (!$check->fetch()) {
        sendResponse(false, 'Service zone not found.', null, 404);
    }

    $fields = [];
    $params = [];

    if (isset($input['name'])) {
        $name = trim((string)$input['name']);
        if ($name === '') {
            sendResponse(false, 'Zone name cannot be empty.', null, 422);
        }
        $fields[] = 'name = ?';
        $params[] = $name;
    }
    foreach (['city', 'state'] as $col) {
        if (array_key_exists($col, $input)) {
            $fields[] = "$col = NULLIF(?, \"\")";
            $params[] = trim((string)$input[$col]);
        }
    }
    if (isset($input['coordinates']) || isset($input['polygon'])) {
        $poly = validateAndNormalizePolygon($input['coordinates'] ?? $input['polygon']);
        if ($poly['error'] !== null) {
            sendResponse(false, $poly['error'], null, 422, ['coordinates' => [$poly['error']]]);
        }
        $fields[] = 'coordinates = ?';
        $params[] = json_encode($poly['points']);
        $fields[] = 'center_lat = ?';
        $params[] = $poly['center_lat'];
        $fields[] = 'center_lng = ?';
        $params[] = $poly['center_lng'];
        $fields[] = 'min_lat = ?';
        $params[] = $poly['min_lat'];
        $fields[] = 'max_lat = ?';
        $params[] = $poly['max_lat'];
        $fields[] = 'min_lng = ?';
        $params[] = $poly['min_lng'];
        $fields[] = 'max_lng = ?';
        $params[] = $poly['max_lng'];
    }
    if (isset($input['is_active'])) {
        $fields[] = 'is_active = ?';
        $params[] = (int)filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN);
    }

    if (empty($fields)) {
        sendResponse(false, 'No valid fields provided to update.', null, 400);
    }

    $params[] = $id;
    $pdo->prepare('UPDATE service_zones SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($params);

    $fetch = $pdo->prepare('SELECT * FROM service_zones WHERE id = ? LIMIT 1');
    $fetch->execute([$id]);

    sendResponse(true, 'Service zone updated successfully.', formatZoneRow($fetch->fetch()));
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
