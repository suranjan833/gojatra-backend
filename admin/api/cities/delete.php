<?php
/**
 * Admin Delete City API
 * Endpoint: DELETE / POST /admin/api/cities/delete
 * Body/Query: {"id": 1} or {"name": "Asansol"}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/city_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['DELETE', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use DELETE or POST.', null, 405);
}

authenticate($pdo, 'admin');

$input = getJsonInput();
$id    = (int)($input['id'] ?? $_GET['id'] ?? 0);
$name  = trim((string)($input['name'] ?? $_GET['name'] ?? ''));

if ($id <= 0 && $name === '') {
    sendResponse(false, 'Valid city id or name is required.', null, 422, [
        'id' => ['Valid city id or name is required.'],
    ]);
}

try {
    ensureCitiesTable($pdo);

    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT id, name FROM cities WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
    } else {
        $stmt = $pdo->prepare('SELECT id, name FROM cities WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $stmt->execute([$name]);
    }

    $city = $stmt->fetch();
    if (!$city) {
        sendResponse(false, 'City not found.', null, 404);
    }

    $pdo->prepare('DELETE FROM cities WHERE id = ?')->execute([(int)$city['id']]);
    sendResponse(true, "{$city['name']} removed successfully.", [
        'id'   => (int)$city['id'],
        'name' => (string)$city['name'],
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
