<?php
/**
 * User App: Save FCM Push Token
 * Endpoint: POST /app/api/user/auth/fcm_token
 * Body: {"fcm_token": "..."}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/notification_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$auth  = authenticate($pdo, 'user');
$input = getJsonInput();
$token = trim((string)($input['fcm_token'] ?? ''));

if ($token === '') {
    sendResponse(false, 'fcm_token is required.', null, 422);
}

saveUserFcmToken($pdo, (int)$auth['user_id'], $token);
sendResponse(true, 'Device push token updated.');
