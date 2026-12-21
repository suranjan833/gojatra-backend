<?php
/**
 * Admin Create Service Zone API (Drawn Polygon Lat/Lng)
 * Endpoint: POST /admin/api/zones/add
 * Body: {"name": "Kolkata Central", "city": "Kolkata", "state": "West Bengal", "coordinates": [{"lat": 22.58, "lng": 88.34}, ...], "is_active": true}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/zone_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

$input    = getJsonInput();
$name     = trim((string)($input['name'] ?? ''));
$city     = trim((string)($input['city'] ?? ''));
$state    = trim((string)($input['state'] ?? ''));
$isActive = isset($input['is_active']) ? (int)filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN) : 1;
$poly     = validateAndNormalizePolygon($input['coordinates'] ?? $input['polygon'] ?? []);

$errors = [];
if ($name === '') {
    $errors['name'][] = 'Zone name is required.';
}
if ($poly['error'] !== null) {
    $errors['coordinates'][] = $poly['error'];
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    $zoneCode = 'ZONE-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    $stmt = $pdo->prepare('
        INSERT INTO service_zones
        (zone_code, name, city, state, coordinates, center_lat, center_lng, min_lat, max_lat, min_lng, max_lng, is_active, created_by)
        VALUES (?, ?, NULLIF(?, ""), NULLIF(?, ""), ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([
        $zoneCode,
        $name,
        $city,
        $state,
        json_encode($poly['points']),
        $poly['center_lat'],
        $poly['center_lng'],
        $poly['min_lat'],
        $poly['max_lat'],
        $poly['min_lng'],
        $poly['max_lng'],
        $isActive,
        $adminId,
    ]);

    $id = (int)$pdo->lastInsertId();
    $fetch = $pdo->prepare('SELECT * FROM service_zones WHERE id = ? LIMIT 1');
    $fetch->execute([$id]);

    sendResponse(true, 'Service zone created successfully.', formatZoneRow($fetch->fetch()), 201);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
