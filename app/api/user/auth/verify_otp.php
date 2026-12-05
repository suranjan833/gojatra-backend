<?php


require_once __DIR__ . '/../../../../shared/bootstrap.php';

use Shared\Response;
use Shared\Database;
use Shared\Validator;
use Shared\Auth;
use Shared\RateLimiter;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

$input = Validator::getJsonInput();
$validator = new Validator($input);

if (!$validator->validate([
    'phone' => 'required|phone',
    'otp'   => 'required|min:4',
])) {
    Response::validationError($validator->getErrors());
}

$phone = trim($input['phone']);
$otp   = trim($input['otp']);

// 429 Rate Limiter: Max 5 OTP verification attempts per 300 seconds (5 mins) per phone/IP
RateLimiter::check('verify_otp', $phone, 5, 300);

$db = Database::getConnection();

// Verify OTP from database
$stmt = $db->prepare('
    SELECT id, expires_at
    FROM user_otps
    WHERE phone = ? AND otp = ? AND is_verified = 0 AND expires_at >= NOW()
    ORDER BY id DESC
    LIMIT 1
');
$stmt->execute([$phone, $otp]);
$otpRecord = $stmt->fetch();

if (!$otpRecord) {
    Response::error('Invalid or expired OTP. Please try again.', 400);
}

// Mark OTP as verified
$updateOtp = $db->prepare('UPDATE user_otps SET is_verified = 1 WHERE id = ?');
$updateOtp->execute([(int)$otpRecord['id']]);

// Check if user is registered in users table
$userStmt = $db->prepare('
    SELECT u.id, u.name, u.email, u.phone, u.role, u.status, u.profile_photo,
           u.emergency_contact, w.balance as wallet_balance
    FROM users u
    LEFT JOIN wallets w ON u.id = w.user_id
    WHERE u.phone = ? AND u.role = "user"
    LIMIT 1
');
$userStmt->execute([$phone]);
$user = $userStmt->fetch();

if ($user) {
    // Existing user: Generate JWT token to move to Home Page
    $token = Auth::generateToken([
        'user_id' => (int)$user['id'],
        'role'    => 'user',
        'phone'   => $user['phone'],
    ]);

    Response::success('OTP verified. Welcome back!', [
        'is_registered' => true,
        'user' => [
            'id'                => (int)$user['id'],
            'name'              => $user['name'],
            'email'             => $user['email'],
            'phone'             => $user['phone'],
            'role'              => $user['role'],
            'status'            => $user['status'],
            'profile_photo'     => $user['profile_photo'],
            'emergency_contact' => $user['emergency_contact'],
            'wallet_balance'    => (float)($user['wallet_balance'] ?? 0.00),
        ],
        'token' => $token
    ]);
}

// New user: Phone verified, proceed to registration page
Response::success('Phone verified successfully. Please complete your registration.', [
    'is_registered'  => false,
    'phone'          => $phone,
    'phone_verified' => true,
]);
