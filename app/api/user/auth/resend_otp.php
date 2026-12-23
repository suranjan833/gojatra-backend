<?php
/**
 * Resend Dev OTP API
 * Endpoint: POST /app/api/user/auth/resend_otp
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/notification_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$input = getJsonInput();
$errors = validateFields($input, ['phone' => 'required|phone']);
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

$phone = trim($input['phone']);

// 429 Rate Limiter: Max 3 resends per 120 seconds
checkRateLimit($pdo, 'resend_otp', $phone, 3, 120);

$otp = str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
$expiresAt = date('Y-m-d H:i:s', time() + 600);

$pdo->prepare('UPDATE user_otps SET is_verified = 2 WHERE phone = ? AND is_verified = 0')->execute([$phone]);
$pdo->prepare('INSERT INTO user_otps (phone, otp, is_verified, expires_at) VALUES (?, ?, 0, ?)')->execute([$phone, $otp, $expiresAt]);

$otpDispatch = dispatchOtpMessage($pdo, $phone, $otp, 'user');

sendResponse(true, 'A fresh OTP has been sent.', [
    'phone'    => $phone,
    'otp'      => $otpDispatch['expose_dev_otp'] ? $otp : null,
    'otp_mode' => $otpDispatch['mode'],
]);
