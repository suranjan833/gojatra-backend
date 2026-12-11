<?php
/**
 * Admin Delete Custom Subscription Plan API
 * Endpoint: DELETE / POST /admin/api/subscriptions/delete
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['DELETE', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use DELETE or POST.', null, 405);
}

authenticate($pdo, 'admin');

$input = getJsonInput();
$id = (int)($input['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    sendResponse(false, 'Valid id is required.', null, 422, ['id' => ['Valid id is required.']]);
}

try {
    $stmt = $pdo->prepare('DELETE FROM subscription_plans WHERE id = ?');
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        sendResponse(false, 'Subscription plan not found.', null, 404);
    }

    sendResponse(true, 'Subscription plan deleted successfully.', ['id' => $id]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
