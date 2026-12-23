<?php
/**
 * Admin Add Terms & Conditions API (For ALL)
 * Endpoint: POST /admin/api/terms/add
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/terms_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

$input = getJsonInput();
$errors = validateFields($input, [
    'title'   => 'required|min:2',
    'content' => 'required|min:10',
]);
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

$title    = trim((string)$input['title']);
$content  = trim((string)$input['content']);
$audience = normalizeTermsAudience($input['audience'] ?? 'all');

try {
    ensureTermsAudienceColumn($pdo);
    $stmt = $pdo->prepare('
        INSERT INTO terms_and_conditions (title, content, audience, created_by)
        VALUES (?, ?, ?, ?)
    ');
    $stmt->execute([$title, $content, $audience, $adminId]);

    $id = (int)$pdo->lastInsertId();
    $rows = fetchTermsAndConditions($pdo, ['id' => $id]);

    sendResponse(true, 'Terms and conditions added successfully.', $rows[0] ?? null, 201);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
