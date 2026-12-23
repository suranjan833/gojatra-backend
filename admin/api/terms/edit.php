<?php
/**
 * Admin Edit Terms & Conditions API (For ALL)
 * Endpoint: PUT / POST /admin/api/terms/edit
 * Body: {"id": 1, "title": "...", "content": "..."}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/terms_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use PUT or POST.', null, 405);
}

authenticate($pdo, 'admin');

$input = getJsonInput();
$id = (int)($input['id'] ?? $_GET['id'] ?? 0);

$rules = [];
if (isset($input['title']))   $rules['title']   = 'required|min:2';
if (isset($input['content'])) $rules['content'] = 'required|min:10';

$errors = !empty($rules) ? validateFields($input, $rules) : [];
if ($id <= 0) {
    $errors['id'][] = 'Valid id is required.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

$fields = [];
$params = [];

if (isset($input['title'])) {
    $fields[] = 'title = ?';
    $params[] = trim((string)$input['title']);
}
if (isset($input['content'])) {
    $fields[] = 'content = ?';
    $params[] = trim((string)$input['content']);
}
if (isset($input['audience'])) {
    $fields[] = 'audience = ?';
    $params[] = normalizeTermsAudience((string)$input['audience']);
}

if (empty($fields)) {
    sendResponse(false, 'Provide at least title, content, or audience to update.', null, 400);
}

try {
    ensureTermsAudienceColumn($pdo);
    $check = $pdo->prepare('SELECT id FROM terms_and_conditions WHERE id = ? LIMIT 1');
    $check->execute([$id]);
    if (!$check->fetch()) {
        sendResponse(false, 'Terms and conditions not found.', null, 404);
    }

    $params[] = $id;
    $pdo->prepare('UPDATE terms_and_conditions SET ' . implode(', ', $fields) . ' WHERE id = ?')
        ->execute($params);

    $rows = fetchTermsAndConditions($pdo, ['id' => $id]);
    sendResponse(true, 'Terms and conditions updated successfully.', $rows[0] ?? null);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
