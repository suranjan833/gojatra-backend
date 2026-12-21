<?php
/**
 * Verify OTP API (Existing User -> Home Page)
 * Endpoint: POST /app/api/user/auth/verify_otp
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$input = getJsonInput();
$errors = validateFields($input, [
    'phone' => 'required|phone',
    'otp'   => 'required|min:4',
]);
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

$phone = trim($input['phone']);
$otp   = trim($input['otp']);

// 429 Rate Limiter: Max 5 attempts per 300 seconds
checkRateLimit($pdo, 'verify_otp', $phone, 5, 300);

$stmt = $pdo->prepare('
    SELECT id FROM user_otps
    WHERE phone = ? AND otp = ? AND is_verified = 0 AND expires_at >= NOW()
    ORDER BY id DESC LIMIT 1
');
$stmt->execute([$phone, $otp]);
$otpRow = $stmt->fetch();

if (!$otpRow) {
    sendResponse(false, 'Invalid or expired OTP. Please try again.', null, 400);
}

$pdo->prepare('UPDATE user_otps SET is_verified = 1 WHERE id = ?')->execute([(int)$otpRow['id']]);

$userStmt = $pdo->prepare('
    SELECT u.id, u.name, u.email, u.phone, u.role, u.status, u.profile_photo,
           u.emergency_contact, w.balance AS wallet_balance
    FROM users u
    LEFT JOIN wallets w ON u.id = w.user_id
    WHERE u.phone = ? AND u.role = "user"
    LIMIT 1
');
$userStmt->execute([$phone]);
$user = $userStmt->fetch();

if ($user) {
    $token = generateToken([
        'user_id' => (int)$user['id'],
        'role'    => 'user',
        'phone'   => $user['phone'],
    ]);

    $user['id'] = (int)$user['id'];
    $user['wallet_balance'] = (float)($user['wallet_balance'] ?? 0.00);

    sendResponse(true, 'OTP verified. Welcome back!', [
        'is_registered' => true,
        'user'          => $user,
        'token'         => $token,
    ]);
}

$otherStmt = $pdo->prepare('SELECT role FROM users WHERE phone = ? AND role != "user" LIMIT 1');
$otherStmt->execute([$phone]);
$otherUser = $otherStmt->fetch();
if ($otherUser) {
    sendResponse(false, 'This phone number is already registered as a ' . ucfirst($otherUser['role']) . '. Please use a different number.', null, 409);
}

sendResponse(true, 'Phone verified successfully. Please complete your registration.', [
    'is_registered'  => false,
    'phone'          => $phone,
    'phone_verified' => true,
]);
