<?php


require_once __DIR__ . '/../../../../shared/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authUser = authenticate($pdo, 'user');
$token = getBearerToken();

if ($token) {
    revokeToken($pdo, $token, (int) $authUser['user_id']);
}

sendResponse(true, 'User logged out successfully. Token revoked.');
