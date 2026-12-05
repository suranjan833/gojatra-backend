<?php
/**
 * User Registration API (Ola/Uber/Rapido Flow)
 * Registers a new customer with: Phone number, Name, Email, and verified OTP.
 * Enforces 429 Rate Limiter and verifies phone number before registration.
 * Automatically initializes wallet and returns JWT Token to move to Home Page.
 *
 * Endpoint: POST /app/api/user/auth/register.php
 */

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

// User registers with: Phone number, Email, Name, and OTP for phone verification
$rules = [
    'name'  => 'required|min:2',
    'phone' => 'required|phone',
    'email' => 'required|email',
    'otp'   => 'required|min:4',
];

if (!empty($input['password'])) {
    $rules['password'] = 'min:6';
}

if (!$validator->validate($rules)) {
    Response::validationError($validator->getErrors());
}

$name  = trim($input['name']);
$phone = trim($input['phone']);
$email = trim($input['email']);
$otp   = trim($input['otp']);

// 429 Rate Limiter: Max 5 registration attempts per 600 seconds (10 mins) per IP/phone
RateLimiter::check('register', $phone, 5, 600);

$db = Database::getConnection();

// Check if phone number is already registered
$phoneStmt = $db->prepare('SELECT id FROM users WHERE phone = ? LIMIT 1');
$phoneStmt->execute([$phone]);
if ($phoneStmt->fetch()) {
    Response::error('This phone number is already registered. Please proceed to login.', 409);
}

// Check if email is already in use
$emailStmt = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$emailStmt->execute([$email]);
if ($emailStmt->fetch()) {
    Response::error('This email address is already in use by another account.', 409);
}

// Verify that the OTP provided for this phone number is valid
$otpStmt = $db->prepare('
    SELECT id, is_verified, expires_at
    FROM user_otps
    WHERE phone = ? AND otp = ? AND expires_at >= NOW()
    ORDER BY id DESC
    LIMIT 1
');
$otpStmt->execute([$phone, $otp]);
$otpRecord = $otpStmt->fetch();

if (!$otpRecord) {
    Response::error('Invalid or expired OTP. Please verify your phone number.', 400);
}

try {
    Database::beginTransaction();

    // Mark OTP as verified if not yet marked
    $markOtp = $db->prepare('UPDATE user_otps SET is_verified = 1 WHERE id = ?');
    $markOtp->execute([(int)$otpRecord['id']]);

    $passwordHash = !empty($input['password'])
        ? password_hash($input['password'], PASSWORD_BCRYPT)
        : null;

    $emergencyContact = !empty($input['emergency_contact'])
        ? trim($input['emergency_contact'])
        : null;

    // 1. Insert customer into users table
    $insertUser = $db->prepare('
        INSERT INTO users (name, email, phone, password_hash, role, status, emergency_contact)
        VALUES (?, ?, ?, ?, "user", "active", ?)
    ');
    $insertUser->execute([
        $name,
        $email,
        $phone,
        $passwordHash,
        $emergencyContact
    ]);

    $userId = (int)$db->lastInsertId();

    // 2. Initialize customer wallet with 0.00
    $insertWallet = $db->prepare('INSERT INTO wallets (user_id, balance) VALUES (?, 0.00)');
    $insertWallet->execute([$userId]);

    Database::commit();

    // 3. Generate JWT Token so user immediately moves to Home Page
    $token = Auth::generateToken([
        'user_id' => $userId,
        'role'    => 'user',
        'phone'   => $phone,
        'email'   => $email,
    ]);

    Response::success('Registration successful. Phone number verified!', [
        'is_registered' => true,
        'user' => [
            'id'                => $userId,
            'name'              => $name,
            'email'             => $email,
            'phone'             => $phone,
            'role'              => 'user',
            'status'            => 'active',
            'emergency_contact' => $emergencyContact,
            'wallet_balance'    => 0.00,
        ],
        'token' => $token
    ], 201);

} catch (\Exception $e) {
    Database::rollBack();
    Response::error('User registration failed: ' . $e->getMessage(), 500);
}
