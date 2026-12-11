<?php
/**
 * Admin Add Vehicle Category API
 * Endpoint: POST /admin/api/vehicles/add
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/vehicle_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

authenticate($pdo, 'admin');

$input = getJsonInput();
$errors = validateFields($input, [
    'name' => 'required|min:2',
]);
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

$name         = trim((string)$input['name']);
$slug         = !empty($input['slug']) ? makeVehicleSlug((string)$input['slug']) : makeVehicleSlug($name);
$iconName     = trim((string)($input['icon_name'] ?? 'motorbike'));
$baseFare     = (float)($input['base_fare'] ?? 0);
$perKmRate    = (float)($input['per_km_rate'] ?? 0);
$perMinRate   = (float)($input['per_minute_rate'] ?? 0);
$minFare      = (float)($input['min_fare'] ?? 0);
$capacity     = max(1, (int)($input['capacity'] ?? 1));
$isComingSoon = !empty($input['is_coming_soon']) ? 1 : 0;
$isActive     = isset($input['is_active']) ? (int)(bool)$input['is_active'] : 1;
$sortOrder    = (int)($input['sort_order'] ?? 0);

if ($slug === '') {
    sendResponse(false, 'Valid category name or slug is required.', null, 422);
}

try {
    $check = $pdo->prepare('SELECT id FROM vehicle_categories WHERE slug = ? LIMIT 1');
    $check->execute([$slug]);
    if ($check->fetch()) {
        sendResponse(false, 'A vehicle category with this slug already exists.', null, 409);
    }

    $stmt = $pdo->prepare('
        INSERT INTO vehicle_categories
        (name, slug, icon_name, base_fare, per_km_rate, per_minute_rate, min_fare, capacity, is_coming_soon, is_active, sort_order)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([
        $name, $slug, $iconName, $baseFare, $perKmRate,
        $perMinRate, $minFare, $capacity, $isComingSoon, $isActive, $sortOrder
    ]);

    $id = (int)$pdo->lastInsertId();
    $rows = fetchVehicleCategories($pdo, true, ['id' => $id, 'include_inactive' => 1]);
    sendResponse(true, 'Vehicle category added successfully.', $rows[0] ?? null, 201);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
