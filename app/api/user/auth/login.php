<?php
/**
 * User Password Login API (Fallback)
 * Endpoint: POST /app/api/user/auth/login
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$input = getJsonInput();
$errors = validateFields($input, [
    'phone'    => 'required|phone',
    'password' => 'required',
]);
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

$stmt = $pdo->prepare('
    SELECT u.id, u.name, u.email, u.phone, u.password_hash, u.role, u.status,
           u.profile_photo, u.emergency_contact, w.balance AS wallet_balance
    FROM users u
    LEFT JOIN wallets w ON u.id = w.user_id
    WHERE u.phone = ? AND u.role = "user"
    LIMIT 1
');
$stmt->execute([trim($input['phone'])]);
$user = $stmt->fetch();

if (!$user || empty($user['password_hash']) || !password_verify($input['password'], $user['password_hash'])) {
    sendResponse(false, 'Invalid mobile number or password.', null, 401);
}

if ($user['status'] !== 'active') {
    sendResponse(false, 'Your account is inactive or suspended. Please contact support.', null, 403);
}

$token = generateToken([
    'user_id' => (int)$user['id'],
    'role'    => 'user',
    'phone'   => $user['phone'],
]);

unset($user['password_hash']);
$user['id'] = (int)$user['id'];
$user['wallet_balance'] = (float)($user['wallet_balance'] ?? 0.00);

sendResponse(true, 'User login successful.', [
    'user'  => $user,
    'token' => $token,
]);
