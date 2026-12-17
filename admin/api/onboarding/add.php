<?php
/**
 * Admin Add User Onboarding Screen API
 * Endpoint: POST /admin/api/onboarding/add
 * Supports multipart/form-data (image/file upload) or JSON (image/image_url).
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/onboarding_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

$input = getJsonInput();
$errors = validateFields($input, [
    'title'       => 'required|min:2',
    'description' => 'required|min:5',
]);

$uploadedFile = $_FILES['image'] ?? $_FILES['file'] ?? null;
$imageInput   = trim((string)($input['image'] ?? $input['image_url'] ?? ''));

if ((!$uploadedFile || empty($uploadedFile['tmp_name'])) && $imageInput === '') {
    $errors['image'][] = 'An image file upload or image URL is required.';
}

if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

$title       = trim((string)$input['title']);
$description = trim((string)$input['description']);
$sortOrder   = isset($input['sort_order']) ? max(0, (int)$input['sort_order']) : 0;
$isActive    = isset($input['is_active']) ? (int)filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN) : 1;

$imagePath = ($uploadedFile && !empty($uploadedFile['tmp_name']))
    ? saveOnboardingImage($uploadedFile)
    : $imageInput;

try {
    $stmt = $pdo->prepare('
        INSERT INTO user_onboarding_screens (title, description, image, sort_order, is_active, created_by)
        VALUES (?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([$title, $description, $imagePath, $sortOrder, $isActive, $adminId]);

    $id = (int)$pdo->lastInsertId();
    $rows = fetchOnboardingScreens($pdo, true, ['id' => $id, 'include_inactive' => 1]);

    sendResponse(true, 'Onboarding screen added successfully.', $rows[0] ?? null, 201);
} catch (PDOException $e) {
    if ($uploadedFile && !empty($uploadedFile['tmp_name'])) {
        deleteOnboardingImage($imagePath);
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
