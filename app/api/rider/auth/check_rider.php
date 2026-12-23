<?php
/**
 * Rider Check Phone & Send Dev OTP API
 * Endpoint: POST /app/api/rider/auth/check_rider
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/notification_helper.php';
require_once __DIR__ . '/../../../../shared/rider_helper.php';
require_once __DIR__ . '/../../../../shared/cleanup_incomplete_signups.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$input = getJsonInput();
$errors = validateFields($input, ['phone' => 'required|phone']);
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

$phone = trim($input['phone']);

// 429 Rate Limiter: Max 5 OTP requests per 60 seconds
checkRateLimit($pdo, 'rider_check', $phone, 5, 60);

runPeriodicIncompleteSignupCleanup($pdo, 3);

$stmt = $pdo->prepare('SELECT id, name, role, status FROM users WHERE phone = ? LIMIT 1');
$stmt->execute([$phone]);
$rider = $stmt->fetch();

if ($rider && $rider['role'] !== 'rider') {
    sendResponse(false, 'This phone number is already registered as a ' . ucfirst($rider['role']) . '. Please use a different number.', null, 409);
}

if ($rider && purgeExpiredIncompleteSignups($pdo, 3, (int)$rider['id']) > 0) {
    $rider = false;
}

if ($rider && $rider['status'] === 'suspended') {
    sendResponse(false, 'Your rider account has been suspended. Please contact support.', null, 403);
}

// Generate 4-digit Dev OTP valid for 10 mins
$otp = str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
$expiresAt = date('Y-m-d H:i:s', time() + 600);

$pdo->prepare('UPDATE user_otps SET is_verified = 2 WHERE phone = ? AND is_verified = 0')->execute([$phone]);
$pdo->prepare('INSERT INTO user_otps (phone, otp, is_verified, expires_at) VALUES (?, ?, 0, ?)')->execute([$phone, $otp, $expiresAt]);

$otpDispatch = dispatchOtpMessage($pdo, $phone, $otp, 'rider');
$exposedOtp  = $otpDispatch['expose_dev_otp'] ? $otp : null;

if ($rider) {
    $progress = getRiderProgress($pdo, (int)$rider['id']);
    sendResponse(true, 'Rider found. Verify OTP to continue.', [
        'is_registered' => true,
        'phone'         => $phone,
        'otp'           => $exposedOtp,
        'otp_mode'      => $otpDispatch['mode'],
        'progress'      => $progress,
    ]);
}

sendResponse(true, 'New rider. Verify OTP to start registration.', [
    'is_registered' => false,
    'phone'         => $phone,
    'otp'           => $exposedOtp,
    'otp_mode'      => $otpDispatch['mode'],
]);
