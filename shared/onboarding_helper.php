<?php
/**
 * Shared Helper Functions for User App Onboarding Screens
 */

function saveOnboardingImage(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        sendResponse(false, 'Image upload failed.', null, 400);
    }

    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        sendResponse(false, 'Image size must be under 5MB.', null, 422);
    }

    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'svg'];
    if (!in_array($ext, $allowed, true)) {
        sendResponse(false, 'Only JPG, PNG, WEBP, or SVG images are allowed.', null, 422);
    }

    $uploadDir = __DIR__ . '/../uploads/onboarding/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $fileName = 'onb_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $targetPath = $uploadDir . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        sendResponse(false, 'Could not save uploaded image.', null, 500);
    }

    return 'uploads/onboarding/' . $fileName;
}

function deleteOnboardingImage(?string $relativePath): void
{
    $path = trim((string)$relativePath);
    if ($path === '' || str_contains($path, '..')) {
        return;
    }

    $normalized = ltrim(str_replace('\\', '/', $path), '/');
    if (!str_starts_with($normalized, 'uploads/onboarding/')) {
        return;
    }

    $fullPath = realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

function buildOnboardingImageUrl(string $image): string
{
    $trimmed = trim($image);
    if ($trimmed === '' || preg_match('#^https?://#i', $trimmed)) {
        return $trimmed;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? '';
    $path   = ltrim($trimmed, '/');

    if ($host === '') {
        return $path;
    }

    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $basePrefix = '';
    foreach (['/admin/api/', '/app/api/'] as $marker) {
        $pos = strpos($scriptName, $marker);
        if ($pos !== false) {
            $basePrefix = substr($scriptName, 0, $pos);
            break;
        }
    }

    return $scheme . '://' . $host . $basePrefix . '/' . $path;
}

function formatOnboardingRow(array $row): array
{
    return [
        'id'          => (int)$row['id'],
        'title'       => $row['title'],
        'description' => $row['description'],
        'image'       => $row['image'],
        'image_url'   => buildOnboardingImageUrl((string)$row['image']),
        'sort_order'  => (int)$row['sort_order'],
        'is_active'   => (bool)$row['is_active'],
        'created_by'  => $row['created_by'] !== null ? (int)$row['created_by'] : null,
        'created_at'  => $row['created_at'],
        'updated_at'  => $row['updated_at'],
    ];
}

function fetchOnboardingScreens(PDO $pdo, bool $isAdmin, array $query = []): array
{
    $where  = [];
    $params = [];

    if (!empty($query['id'])) {
        $where[]  = 'id = ?';
        $params[] = (int)$query['id'];
    }

    if (!$isAdmin || empty($query['include_inactive'])) {
        $where[] = 'is_active = 1';
    }

    $sql = 'SELECT id, title, description, image, sort_order, is_active, created_by, created_at, updated_at FROM user_onboarding_screens';
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY sort_order ASC, id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return array_map('formatOnboardingRow', $stmt->fetchAll());
}
