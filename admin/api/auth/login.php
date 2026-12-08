<?php
/**
 * Admin OTP Login API
 * Endpoint: POST /admin/api/auth/login
 *
 * Step 1 (without `otp`): Sends/returns a 4-digit dev OTP for the admin account.
 * Step 2 (with `otp`): Verifies the OTP and returns the admin JWT token.
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/_otp_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$input = getJsonInput();
$otp = trim((string)($input['otp'] ?? ''));

try {
    $admin = findAdminByIdentifier($pdo, $input);

    if ($otp === '') {
        // 429 Rate Limiter: Max 5 OTP requests per 60 seconds
        checkRateLimit($pdo, 'admin_send_otp', $admin['phone'], 5, 60);

        $devOtp = issueAdminDevOtp($pdo, $admin['phone']);

        sendResponse(true, 'Dev OTP sent. Please verify OTP to login.', [
            'phone' => $admin['phone'],
            'otp'   => $devOtp,
        ]);
    }

    $errors = validateFields(['otp' => $otp], ['otp' => 'required|min:4']);
    if (!empty($errors)) {
        sendResponse(false, 'Validation failed.', null, 422, $errors);
    }

    verifyAdminOtpAndRespond($pdo, $admin, $otp);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
