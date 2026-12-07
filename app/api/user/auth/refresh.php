<?php
/**
 * Refresh JWT Token API
 * Endpoint: POST /app/api/user/auth/refresh
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authUser = authenticate($pdo, 'user');
$currentToken = getBearerToken();
$userId = (int)$authUser['user_id'];

$stmt = $pdo->prepare('SELECT id, phone, role, status FROM users WHERE id = ? AND role = "user" LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user || $user['status'] !== 'active') {
    sendResponse(false, 'User account is not active or has been suspended.', null, 403);
}

if ($currentToken) {
    revokeToken($pdo, $currentToken, $userId);
}

$newToken = generateToken([
    'user_id' => (int)$user['id'],
    'role'    => 'user',
    'phone'   => $user['phone'],
]);

sendResponse(true, 'Token refreshed successfully.', ['token' => $newToken]);
