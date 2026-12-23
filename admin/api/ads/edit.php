<?php
/**
 * Admin Edit / Toggle Ad Banner API
 * Endpoint: PUT / POST /admin/api/ads/edit
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/ads_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use PUT or POST.', null, 405);
}

authenticate($pdo, 'admin');
ensureAdBannersTable($pdo);

$input = getJsonInput();
$id    = (int)($input['id'] ?? 0);
if ($id <= 0) {
    sendResponse(false, 'Valid ad banner id is required.', null, 422);
}

$existingStmt = $pdo->prepare('SELECT * FROM ad_banners WHERE id = ? LIMIT 1');
$existingStmt->execute([$id]);
$existing = $existingStmt->fetch();
if (!$existing) {
    sendResponse(false, 'Ad banner not found.', null, 404);
}

$updates = [];
$params  = [];

if (array_key_exists('title', $input)) {
    $title = trim((string)$input['title']);
    if ($title === '') {
        sendResponse(false, 'Title cannot be empty.', null, 422);
    }
    $updates[] = 'title = ?';
    $params[]  = $title;
}
if (array_key_exists('sponsor_name', $input)) {
    $updates[] = 'sponsor_name = ?';
    $params[]  = trim((string)$input['sponsor_name']) ?: null;
}
if (array_key_exists('target_url', $input)) {
    $updates[] = 'target_url = ?';
    $params[]  = trim((string)$input['target_url']) ?: null;
}
if (array_key_exists('placement', $input) && in_array($input['placement'], ['home_banner', 'offers_banner'], true)) {
    $updates[] = 'placement = ?';
    $params[]  = (string)$input['placement'];
}
if (array_key_exists('city', $input)) {
    $c = trim((string)$input['city']);
    $updates[] = 'city = ?';
    $params[]  = ($c === '' || strtolower($c) === 'all cities') ? null : $c;
}
if (array_key_exists('sort_order', $input)) {
    $updates[] = 'sort_order = ?';
    $params[]  = max(0, (int)$input['sort_order']);
}
if (array_key_exists('is_active', $input)) {
    $updates[] = 'is_active = ?';
    $params[]  = (int)filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN);
}

$uploadedFile = $_FILES['image'] ?? $_FILES['file'] ?? null;
$newImagePath = null;
if ($uploadedFile && !empty($uploadedFile['tmp_name'])) {
    $newImagePath = saveAdImage($uploadedFile);
    $updates[]    = 'image = ?';
    $params[]     = $newImagePath;
} elseif (!empty($input['image']) || !empty($input['image_url'])) {
    $updates[] = 'image = ?';
    $params[]  = trim((string)($input['image'] ?? $input['image_url']));
}

if (empty($updates)) {
    sendResponse(false, 'No fields provided to update.', null, 422);
}

$params[] = $id;
try {
    $stmt = $pdo->prepare('UPDATE ad_banners SET ' . implode(', ', $updates) . ' WHERE id = ?');
    $stmt->execute($params);

    if ($newImagePath !== null && $existing['image'] !== $newImagePath) {
        deleteAdImage($existing['image']);
    }

    $rows = fetchAdBanners($pdo, true, ['id' => $id, 'include_inactive' => 1]);
    sendResponse(true, 'Ad banner updated successfully.', $rows[0] ?? null);
} catch (PDOException $e) {
    if ($newImagePath !== null) {
        deleteAdImage($newImagePath);
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
