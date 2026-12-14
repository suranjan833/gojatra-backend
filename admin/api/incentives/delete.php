<?php
/**
 * Admin Delete Rider Incentive / Quest API
 * Endpoint: DELETE / POST /admin/api/incentives/delete
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/incentives_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['DELETE', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use DELETE or POST.', null, 405);
}

authenticate($pdo, 'admin');
ensureIncentivesTables($pdo);

$input = getJsonInput();
$id = (int)($input['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    sendResponse(false, 'Valid id is required.', null, 422, ['id' => ['Valid id is required.']]);
}

try {
    $stmt = $pdo->prepare('DELETE FROM rider_incentives WHERE id = ?');
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        sendResponse(false, 'Incentive not found.', null, 404);
    }

    sendResponse(true, 'Incentive deleted successfully.', ['id' => $id]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
