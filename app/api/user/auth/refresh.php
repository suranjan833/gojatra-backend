<?php
/**
 * User Token Refresh API
 * Endpoint: POST /app/api/user/auth/refresh.php
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';

use Shared\Response;
use Shared\Auth;
use Shared\Database;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

// Authenticate current valid token
$authUser = Auth::authenticate('user');
$currentToken = Auth::getBearerToken();
$userId = (int)$authUser['user_id'];

// Check user status in database
$db = Database::getConnection();
$stmt = $db->prepare('SELECT id, phone, role, status FROM users WHERE id = ? AND role = "user" LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user || $user['status'] !== 'active') {
    Response::forbidden('User account is not active or has been suspended.');
}

// Revoke previous token
if ($currentToken) {
    Auth::revokeToken($currentToken, $userId);
}

// Issue fresh token
$newToken = Auth::generateToken([
    'user_id' => (int)$user['id'],
    'role'    => 'user',
    'phone'   => $user['phone']
]);

Response::success('Token refreshed successfully.', [
    'token' => $newToken
]);
