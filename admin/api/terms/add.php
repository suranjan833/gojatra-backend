<?php
/**
 * Admin Add Terms & Conditions API
 * Endpoint: POST /admin/api/terms/add
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/terms_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId = (int)$authAdmin['user_id'];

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
$version  = trim((string)($input['version'] ?? '1.0'));
$audience = trim((string)($input['audience'] ?? 'all'));
$isActive = isset($input['is_active']) ? (int)(bool)$input['is_active'] : 1;
$replaceActive = !empty($input['replace_active']);

if ($version === '') {
    $version = '1.0';
}

if (!in_array($audience, ['all', 'user', 'rider'], true)) {
    sendResponse(false, 'Validation failed.', null, 422, [
        'audience' => ['The audience must be one of: all, user, rider.'],
    ]);
}

try {
    if ($replaceActive && $isActive === 1) {
        $pdo->prepare('UPDATE terms_and_conditions SET is_active = 0 WHERE audience = ? AND is_active = 1')
            ->execute([$audience]);
    }

    $stmt = $pdo->prepare('
        INSERT INTO terms_and_conditions (title, content, version, audience, is_active, created_by)
        VALUES (?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([$title, $content, $version, $audience, $isActive, $adminId]);

    $id = (int)$pdo->lastInsertId();
    $fetchStmt = $pdo->prepare('
        SELECT id, title, content, version, audience, is_active, created_by, created_at, updated_at
        FROM terms_and_conditions
        WHERE id = ?
        LIMIT 1
    ');
    $fetchStmt->execute([$id]);
    $created = $fetchStmt->fetch();

    sendResponse(true, 'Terms and conditions added successfully.', formatTermsRow($created), 201);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
