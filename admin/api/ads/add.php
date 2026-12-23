<?php
/**
 * Admin Add Ad Banner API
 * Endpoint: POST /admin/api/ads/add
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/ads_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

ensureAdBannersTable($pdo);

$input = getJsonInput();
$errors = validateFields($input, [
    'title' => 'required|min:2',
]);

$uploadedFile = $_FILES['image'] ?? $_FILES['file'] ?? null;
$imageInput   = trim((string)($input['image'] ?? $input['image_url'] ?? ''));
if ((!$uploadedFile || empty($uploadedFile['tmp_name'])) && $imageInput === '') {
    $errors['image'][] = 'An ad banner image upload or image URL is required.';
}

if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

$title       = trim((string)$input['title']);
$sponsorName = trim((string)($input['sponsor_name'] ?? '')) ?: null;
$targetUrl   = trim((string)($input['target_url'] ?? '')) ?: null;
$placement   = in_array($input['placement'] ?? '', ['home_banner', 'offers_banner'], true)
    ? (string)$input['placement']
    : 'home_banner';
$cityRaw     = trim((string)($input['city'] ?? ''));
$city        = ($cityRaw === '' || strtolower($cityRaw) === 'all cities') ? null : $cityRaw;
$sortOrder   = isset($input['sort_order']) ? max(0, (int)$input['sort_order']) : 0;
$isActive    = isset($input['is_active']) ? (int)filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN) : 1;
$startsAt    = trim((string)($input['starts_at'] ?? '')) ?: null;
$expiresAt   = trim((string)($input['expires_at'] ?? '')) ?: null;

$imagePath = ($uploadedFile && !empty($uploadedFile['tmp_name']))
    ? saveAdImage($uploadedFile)
    : $imageInput;

try {
    $stmt = $pdo->prepare('
        INSERT INTO ad_banners
            (title, sponsor_name, image, target_url, placement, city, sort_order, is_active, starts_at, expires_at, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([
        $title,
        $sponsorName,
        $imagePath,
        $targetUrl,
        $placement,
        $city,
        $sortOrder,
        $isActive,
        $startsAt,
        $expiresAt,
        $adminId,
    ]);

    $id   = (int)$pdo->lastInsertId();
    $rows = fetchAdBanners($pdo, true, ['id' => $id, 'include_inactive' => 1]);
    sendResponse(true, 'Ad banner created successfully.', $rows[0] ?? null, 201);
} catch (PDOException $e) {
    if ($uploadedFile && !empty($uploadedFile['tmp_name'])) {
        deleteAdImage($imagePath);
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
