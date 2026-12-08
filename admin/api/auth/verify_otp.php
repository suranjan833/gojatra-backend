<?php
/**
 * Admin Verify OTP API
 * Endpoint: POST /admin/api/auth/verify_otp
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/_otp_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$input = getJsonInput();
$errors = validateFields($input, ['otp' => 'required|min:4']);
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    $admin = findAdminByIdentifier($pdo, $input);
    verifyAdminOtpAndRespond($pdo, $admin, trim((string)$input['otp']));
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
