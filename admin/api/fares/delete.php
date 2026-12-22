<?php
/**
 * Admin Delete Fare Rule API
 * Endpoint: DELETE / POST /admin/api/fares/delete
 * Body/Query: {"id": 1}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['DELETE', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use DELETE or POST.', null, 405);
}

authenticate($pdo, 'admin');

$input = getJsonInput();
$id    = (int)($input['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    sendResponse(false, 'Valid fare rule id is required.', null, 422);
}

try {
    $stmt = $pdo->prepare('SELECT id, vehicle_type, city FROM fare_rules WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        sendResponse(false, 'Fare rule not found.', null, 404);
    }

    $pdo->prepare('DELETE FROM fare_rules WHERE id = ?')->execute([$id]);
    sendResponse(true, 'Fare rule deleted successfully.', [
        'id'           => $id,
        'vehicle_type' => $row['vehicle_type'],
        'city'         => $row['city'] ?? '',
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
