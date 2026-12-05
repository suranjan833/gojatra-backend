<?php
/**
 * User Check API (Ola/Uber/Rapido Flow)
 * Checks if user is registered by phone number.
 * Generates random dev OTP and enforces 429 Rate Limiter.
 *
 * Endpoint: POST /app/api/user/auth/check_user.php
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';

use Shared\Response;
use Shared\Database;
use Shared\Validator;
use Shared\RateLimiter;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

$input = Validator::getJsonInput();
$validator = new Validator($input);

if (!$validator->validate(['phone' => 'required|phone'])) {
    Response::validationError($validator->getErrors());
}

$phone = trim($input['phone']);

// 429 Rate Limiter: Max 5 requests per 60 seconds per phone/IP to prevent SMS/OTP abuse
RateLimiter::check('check_user', $phone, 5, 60);

$db = Database::getConnection();

// Check if user is already registered
$stmt = $db->prepare('
    SELECT id, name, email, phone, status
    FROM users
    WHERE phone = ? AND role = "user"
    LIMIT 1
');
$stmt->execute([$phone]);
$user = $stmt->fetch();

if ($user && $user['status'] === 'suspended') {
    Response::forbidden('Your account has been suspended. Please contact customer support.');
}

// Generate random 4-digit dev OTP for testing and connecting
$otp = str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
$expiresAt = date('Y-m-d H:i:s', time() + 600); // 10 minutes validity

// Invalidate any previous unverified OTPs for this phone
$expireOld = $db->prepare('UPDATE user_otps SET is_verified = 2 WHERE phone = ? AND is_verified = 0');
$expireOld->execute([$phone]);

// Store new random OTP in database
$otpStmt = $db->prepare('
    INSERT INTO user_otps (phone, otp, is_verified, expires_at)
    VALUES (?, ?, 0, ?)
');
$otpStmt->execute([$phone, $otp, $expiresAt]);

if ($user) {
    // Existing User -> Move to Home Page after OTP / Login
    Response::success('User already registered. Please verify OTP to proceed.', [
        'is_registered' => true,
        'phone'         => $phone,
        'otp'           => $otp, // Random dev OTP for connecting & checking
        'user'          => [
            'id'    => (int)$user['id'],
            'name'  => $user['name'],
            'email' => $user['email'],
        ]
    ]);
}

// New User -> Move to Registration Page (to enter Name, Email, and Verify OTP)
Response::success('User not registered. Please redirect to registration page.', [
    'is_registered' => false,
    'phone'         => $phone,
    'otp'           => $otp, // Random dev OTP for connecting & checking
]);
