<?php
/**
 * User Registration API (Verifies OTP -> Creates User & Wallet -> Home Page)
 * Endpoint: POST /app/api/user/auth/register
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/notification_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$input = getJsonInput();
$rules = [
    'name'  => 'required|min:2',
    'phone' => 'required|phone',
    'email' => 'required|email',
    'otp'   => 'required|min:4',
];
if (!empty($input['password'])) {
    $rules['password'] = 'min:6';
}

$errors = validateFields($input, $rules);
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

$name  = trim($input['name']);
$phone = trim($input['phone']);
$email = trim($input['email']);
$otp   = trim($input['otp']);

// 429 Rate Limiter: Max 5 attempts per 600 seconds
checkRateLimit($pdo, 'register', $phone, 5, 600);

$phoneCheck = $pdo->prepare('SELECT id FROM users WHERE phone = ? LIMIT 1');
$phoneCheck->execute([$phone]);
if ($phoneCheck->fetch()) {
    sendResponse(false, 'This phone number is already registered. Please proceed to login.', null, 409);
}

$emailCheck = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$emailCheck->execute([$email]);
if ($emailCheck->fetch()) {
    sendResponse(false, 'This email address is already in use by another account.', null, 409);
}

$otpStmt = $pdo->prepare('
    SELECT id FROM user_otps
    WHERE phone = ? AND otp = ? AND expires_at >= NOW()
    ORDER BY id DESC LIMIT 1
');
$otpStmt->execute([$phone, $otp]);
$otpRow = $otpStmt->fetch();

if (!$otpRow) {
    sendResponse(false, 'Invalid or expired OTP. Please verify your phone number.', null, 400);
}

try {
    $pdo->beginTransaction();

    $pdo->prepare('UPDATE user_otps SET is_verified = 1 WHERE id = ?')->execute([(int)$otpRow['id']]);

    $passwordHash     = !empty($input['password']) ? password_hash($input['password'], PASSWORD_BCRYPT) : null;
    $emergencyContact = !empty($input['emergency_contact']) ? trim($input['emergency_contact']) : null;

    $stmt = $pdo->prepare('
        INSERT INTO users (name, email, phone, password_hash, role, status, emergency_contact)
        VALUES (?, ?, ?, ?, "user", "active", ?)
    ');
    $stmt->execute([$name, $email, $phone, $passwordHash, $emergencyContact]);
    $userId = (int)$pdo->lastInsertId();

    $pdo->prepare('INSERT INTO wallets (user_id, balance) VALUES (?, 0.00)')->execute([$userId]);
    $pdo->commit();

    sendWelcomeNotification($pdo, 'user', [
        'id'    => $userId,
        'name'  => $name,
        'phone' => $phone,
        'email' => $email,
    ]);

    $token = generateToken([
        'user_id' => $userId,
        'role'    => 'user',
        'phone'   => $phone,
        'email'   => $email,
    ]);

    sendResponse(true, 'Registration successful. Phone number verified!', [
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
        'token' => $token,
    ], 201);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Registration failed: ' . $e->getMessage(), null, 500);
}
