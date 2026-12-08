<?php
/**
 * Admin Send Dev OTP API (Login via Email or Phone)
 * Endpoint: POST /admin/api/auth/send_otp
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/_otp_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$input = getJsonInput();

try {
    $admin = findAdminByIdentifier($pdo, $input);

    // 429 Rate Limiter: Max 5 OTP requests per 60 seconds
    checkRateLimit($pdo, 'admin_send_otp', $admin['phone'], 5, 60);

    $otp = issueAdminDevOtp($pdo, $admin['phone']);

    sendResponse(true, 'Admin Dev OTP generated successfully.', [
        'identifier' => $admin['email'] ?: $admin['phone'],
        'otp'        => $otp,
        'admin'      => [
            'id'    => (int)$admin['id'],
            'name'  => $admin['name'],
            'email' => $admin['email'],
            'phone' => $admin['phone'],
        ],
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
