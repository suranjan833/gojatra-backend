<?php
/**
 * Admin Toggle City Active / Inactive API
 * Endpoint: POST / PUT /admin/api/cities/toggle
 * Body: {"id": 1, "is_active": true}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/city_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT'], true)) {
    sendResponse(false, 'Method not allowed. Use POST or PUT.', null, 405);
}

authenticate($pdo, 'admin');

$input    = getJsonInput();
$id       = (int)($input['id'] ?? 0);
$name     = trim((string)($input['name'] ?? ''));
$isActive = isset($input['is_active']) ? (int)filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN) : null;

if (($id <= 0 && $name === '') || $isActive === null) {
    sendResponse(false, 'City id/name and is_active boolean are required.', null, 422);
}

try {
    ensureCitiesTable($pdo);

    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT * FROM cities WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
    } else {
        $stmt = $pdo->prepare('SELECT * FROM cities WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $stmt->execute([$name]);
    }
    $city = $stmt->fetch();
    if (!$city) {
        sendResponse(false, 'City not found.', null, 404);
    }

    $pdo->prepare('UPDATE cities SET is_active = ? WHERE id = ?')->execute([$isActive, (int)$city['id']]);
    $city['is_active'] = $isActive;

    sendResponse(true, "{$city['name']} is now " . ($isActive ? 'active' : 'inactive') . '.', formatCityRow($city));
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
