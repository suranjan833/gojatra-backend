<?php
/**
 * Admin Resend Dev OTP API
 * Endpoint: POST /admin/api/auth/resend_otp
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/_otp_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$input = getJsonInput();

try {
    $admin = findAdminByIdentifier($pdo, $input);

    // 429 Rate Limiter: Max 3 resends per 120 seconds
    checkRateLimit($pdo, 'admin_resend_otp', $admin['phone'], 3, 120);

    $devOtp = issueAdminDevOtp($pdo, $admin['phone']);

    sendResponse(true, 'A fresh OTP has been sent.', [
        'phone' => $admin['phone'],
        'otp'   => $devOtp,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
