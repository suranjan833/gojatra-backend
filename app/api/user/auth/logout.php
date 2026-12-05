<?php
/**
 * User Logout API (Revokes / Blacklists current JWT Token)
 * Endpoint: POST /app/api/user/auth/logout.php
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';

use Shared\Response;
use Shared\Auth;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

// Authenticate user token
$authUser = Auth::authenticate('user');
$token = Auth::getBearerToken();

if ($token) {
    Auth::revokeToken($token, (int)$authUser['user_id']);
}

Response::success('User logged out successfully. Token revoked.');
