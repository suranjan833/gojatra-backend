<?php
/**
 * Admin Delete Service Zone API
 * Endpoint: DELETE / POST /admin/api/zones/delete
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['DELETE', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use DELETE or POST.', null, 405);
}

authenticate($pdo, 'admin');

$input = getJsonInput();
$id = (int)($input['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    sendResponse(false, 'Valid zone id is required.', null, 422, ['id' => ['Valid id is required.']]);
}

try {
    $stmt = $pdo->prepare('SELECT id, name FROM service_zones WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $zone = $stmt->fetch();
    if (!$zone) {
        sendResponse(false, 'Service zone not found.', null, 404);
    }

    $pdo->prepare('DELETE FROM service_zones WHERE id = ?')->execute([$id]);
    sendResponse(true, 'Service zone deleted successfully.', ['id' => $id, 'name' => $zone['name']]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
