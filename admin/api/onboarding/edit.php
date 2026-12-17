<?php
/**
 * Admin Edit User Onboarding Screen API
 * Endpoint: PUT / POST /admin/api/onboarding/edit
 * Supports multipart/form-data (POST with image/file) or JSON (PUT/POST).
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/onboarding_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use PUT or POST.', null, 405);
}

authenticate($pdo, 'admin');

$input = getJsonInput();
$id = (int)($input['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    sendResponse(false, 'Valid id is required.', null, 422, ['id' => ['Valid id is required.']]);
}

$rules = [];
if (isset($input['title'])) {
    $rules['title'] = 'required|min:2';
}
if (isset($input['description'])) {
    $rules['description'] = 'required|min:5';
}
$errors = !empty($rules) ? validateFields($input, $rules) : [];
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    $existingStmt = $pdo->prepare('SELECT * FROM user_onboarding_screens WHERE id = ? LIMIT 1');
    $existingStmt->execute([$id]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        sendResponse(false, 'Onboarding screen not found.', null, 404);
    }

    $fields = [];
    $params = [];

    if (isset($input['title'])) {
        $fields[] = 'title = ?';
        $params[] = trim((string)$input['title']);
    }
    if (isset($input['description'])) {
        $fields[] = 'description = ?';
        $params[] = trim((string)$input['description']);
    }
    if (isset($input['sort_order'])) {
        $fields[] = 'sort_order = ?';
        $params[] = max(0, (int)$input['sort_order']);
    }
    if (isset($input['is_active'])) {
        $fields[] = 'is_active = ?';
        $params[] = (int)filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN);
    }

    $uploadedFile = $_FILES['image'] ?? $_FILES['file'] ?? null;
    $imageInput   = isset($input['image']) ? trim((string)$input['image']) : (isset($input['image_url']) ? trim((string)$input['image_url']) : null);
    $newUploadedPath = null;

    if ($uploadedFile && !empty($uploadedFile['tmp_name'])) {
        $newUploadedPath = saveOnboardingImage($uploadedFile);
        $fields[] = 'image = ?';
        $params[] = $newUploadedPath;
    } elseif ($imageInput !== null && $imageInput !== '') {
        $fields[] = 'image = ?';
        $params[] = $imageInput;
    }

    if (empty($fields)) {
        sendResponse(false, 'No valid fields provided to update.', null, 400);
    }

    $params[] = $id;
    $pdo->prepare('UPDATE user_onboarding_screens SET ' . implode(', ', $fields) . ' WHERE id = ?')
        ->execute($params);

    if (($newUploadedPath !== null || ($imageInput !== null && $imageInput !== '')) && $existing['image'] !== ($newUploadedPath ?? $imageInput)) {
        deleteOnboardingImage($existing['image']);
    }

    $rows = fetchOnboardingScreens($pdo, true, ['id' => $id, 'include_inactive' => 1]);
    sendResponse(true, 'Onboarding screen updated successfully.', $rows[0] ?? null);
} catch (PDOException $e) {
    if (!empty($newUploadedPath)) {
        deleteOnboardingImage($newUploadedPath);
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
