<?php
/**
 * Rider Registration & KYC Progress Status API (Case 1: Resume after closing app)
 * Endpoint: GET /app/api/rider/kyc/status
 * Auth: Bearer <RIDER_TOKEN> OR query param ?phone=9876543210
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rider_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

$token = getBearerToken();
if ($token) {
    $authRider = authenticate($pdo, 'rider');
    $riderId = (int)$authRider['user_id'];
} else {
    $phone = trim((string)($_GET['phone'] ?? ''));
    $errors = validateFields(['phone' => $phone], ['phone' => 'required|phone']);
    if (!empty($errors)) {
        sendResponse(false, 'Provide Authorization Bearer token or valid phone parameter.', null, 422, $errors);
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE phone = ? AND role = "rider" LIMIT 1');
    $stmt->execute([$phone]);
    $row = $stmt->fetch();
    if (!$row) {
        sendResponse(false, 'Rider not found with this phone number.', null, 404);
    }
    $riderId = (int)$row['id'];
}

$progress = getRiderProgress($pdo, $riderId);
if (empty($progress)) {
    sendResponse(false, 'Rider not found.', null, 404);
}

sendResponse(true, 'Rider registration progress fetched.', $progress);
