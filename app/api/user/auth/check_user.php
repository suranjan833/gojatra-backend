<?php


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

// 429 Rate Limiter: Max 5 requests per 60 seconds
checkRateLimit($pdo, 'check_user', $phone, 5, 60);

$stmt = $pdo->prepare('SELECT id, name, email, phone, role, status FROM users WHERE phone = ? LIMIT 1');
$stmt->execute([$phone]);
$user = $stmt->fetch();

if ($user && $user['role'] !== 'user') {
    sendResponse(false, 'This phone number is already registered as a ' . ucfirst($user['role']) . '. Please use a different number.', null, 409);
}

if ($user && $user['status'] === 'suspended') {
    sendResponse(false, 'Your account has been suspended. Please contact support.', null, 403);
}

// Generate random 4-digit dev OTP (valid for 10 mins)
$otp = str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
$expiresAt = date('Y-m-d H:i:s', time() + 600);

$pdo->prepare('UPDATE user_otps SET is_verified = 2 WHERE phone = ? AND is_verified = 0')->execute([$phone]);
$pdo->prepare('INSERT INTO user_otps (phone, otp, is_verified, expires_at) VALUES (?, ?, 0, ?)')->execute([$phone, $otp, $expiresAt]);

$otpDispatch = dispatchOtpMessage($pdo, $phone, $otp, 'user');
$exposedOtp  = $otpDispatch['expose_dev_otp'] ? $otp : null;

if ($user) {
    sendResponse(true, 'User already registered. Please verify OTP to proceed.', [
        'is_registered' => true,
        'phone' => $phone,
        'otp' => $exposedOtp,
        'otp_mode' => $otpDispatch['mode'],
        'user' => [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
        ],
    ]);
}

sendResponse(true, 'User not registered. Please redirect to registration page.', [
    'is_registered' => false,
    'phone' => $phone,
    'otp' => $exposedOtp,
    'otp_mode' => $otpDispatch['mode'],
]);
