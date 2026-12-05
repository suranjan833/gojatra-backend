<?php


require_once __DIR__ . '/../../../../shared/bootstrap.php';

use Shared\Response;
use Shared\Database;
use Shared\Validator;
use Shared\Auth;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

$input = Validator::getJsonInput();
$validator = new Validator($input);

if (
    !$validator->validate([
        'phone' => 'required|phone',
        'password' => 'required',
    ])
) {
    Response::validationError($validator->getErrors());
}

$db = Database::getConnection();

// Fetch customer user details
$stmt = $db->prepare('
    SELECT u.id, u.name, u.email, u.phone, u.password_hash, u.role, u.status,
           u.profile_photo, u.emergency_contact, w.balance as wallet_balance
    FROM users u
    LEFT JOIN wallets w ON u.id = w.user_id
    WHERE u.phone = ? AND u.role = "user"
    LIMIT 1
');
$stmt->execute([trim($input['phone'])]);
$user = $stmt->fetch();

if (!$user || !password_verify($input['password'], $user['password_hash'])) {
    Response::error('Invalid mobile number or password.', 401);
}

if ($user['status'] === 'suspended') {
    Response::forbidden('Your account is suspended. Please contact customer support.');
}

if ($user['status'] === 'inactive') {
    Response::forbidden('Your account is inactive. Please contact customer support.');
}

$token = Auth::generateToken([
    'user_id' => (int) $user['id'],
    'role' => 'user',
    'phone' => $user['phone']
]);

Response::success('User login successful.', [
    'user' => [
        'id' => (int) $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'phone' => $user['phone'],
        'role' => 'user',
        'status' => $user['status'],
        'profile_photo' => $user['profile_photo'],
        'emergency_contact' => $user['emergency_contact'],
        'wallet_balance' => (float) ($user['wallet_balance'] ?? 0.00),
    ],
    'token' => $token
]);
