<?php
/**
 * Admin Change / Forget Password API
 * Endpoint: POST /admin/api/auth/forget_password
 * Body: user_id, current_password, new_password (or change_password)
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$input = getJsonInput();
$userId          = (int)($input['user_id'] ?? 0);
$currentPassword = (string)($input['current_password'] ?? '');
$newPassword     = (string)($input['new_password'] ?? $input['change_password'] ?? '');

$errors = [];
if ($userId <= 0) {
    $errors['user_id'][] = 'Valid user_id is required.';
}
if ($currentPassword === '') {
    $errors['current_password'][] = 'Current password is required.';
}
if (strlen($newPassword) < 6) {
    $errors['new_password'][] = 'New password must be at least 6 characters.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

if ($newPassword === $currentPassword) {
    sendResponse(false, 'New password must be different from current password.', null, 400);
}

// 429 Rate Limiter: Max 5 attempts per 300 seconds
checkRateLimit($pdo, 'admin_forget_password', (string)$userId, 5, 300);

try {
    $stmt = $pdo->prepare('
        SELECT id, password_hash, status
        FROM users
        WHERE id = ? AND role = "admin"
        LIMIT 1
    ');
    $stmt->execute([$userId]);
    $admin = $stmt->fetch();

    if (!$admin) {
        sendResponse(false, 'Admin account not found.', null, 404);
    }

    if ($admin['status'] !== 'active') {
        sendResponse(false, 'Admin account is inactive or suspended.', null, 403);
    }

    if (empty($admin['password_hash']) || !password_verify($currentPassword, $admin['password_hash'])) {
        sendResponse(false, 'Current password is incorrect.', null, 401);
    }

    $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
    $updateStmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ? AND role = "admin"');
    $updateStmt->execute([$newHash, $userId]);

    sendResponse(true, 'Password changed successfully.');
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
