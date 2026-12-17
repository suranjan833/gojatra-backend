<?php
/**
 * Admin Delete User Onboarding Screen API
 * Endpoint: DELETE / POST /admin/api/onboarding/delete
 * Body: {"id": 1} or query param ?id=1
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/onboarding_helper.php';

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
    $stmt = $pdo->prepare('SELECT id, image FROM user_onboarding_screens WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) {
        sendResponse(false, 'Onboarding screen not found.', null, 404);
    }

    $pdo->prepare('DELETE FROM user_onboarding_screens WHERE id = ?')->execute([$id]);
    deleteOnboardingImage($row['image']);

    sendResponse(true, 'Onboarding screen deleted successfully.', ['id' => $id]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
