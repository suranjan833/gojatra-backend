<?php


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

// 429 Rate Limiter: Max 3 resend attempts per 120 seconds (2 mins) per phone/IP
RateLimiter::check('resend_otp', $phone, 3, 120);

$db = Database::getConnection();

// Invalidate previous unverified OTPs for this phone
$expireOld = $db->prepare('UPDATE user_otps SET is_verified = 2 WHERE phone = ? AND is_verified = 0');
$expireOld->execute([$phone]);

// Generate fresh random 4-digit dev OTP
$otp = str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
$expiresAt = date('Y-m-d H:i:s', time() + 600); // 10 minutes validity

$stmt = $db->prepare('
    INSERT INTO user_otps (phone, otp, is_verified, expires_at)
    VALUES (?, ?, 0, ?)
');
$stmt->execute([$phone, $otp, $expiresAt]);

Response::success('A fresh OTP has been sent.', [
    'phone' => $phone,
    'otp' => $otp, // Random dev OTP for testing
]);
