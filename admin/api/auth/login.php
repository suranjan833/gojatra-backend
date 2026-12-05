<?php
/**
 * Admin Login API (Admin Side)
 * Endpoint: POST /admin/api/auth/login.php
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';

use Shared\Response;
use Shared\Database;
use Shared\Validator;
use Shared\Auth;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error('Method not allowed. Use POST.', 405);
}

$input = Validator::getJsonInput();
$validator = new Validator($input);

if (!$validator->validate([
    'username' => 'required',
    'password' => 'required',
])) {
    Response::validationError($validator->getErrors());
}

$db = Database::getConnection();
$loginIdentifier = trim($input['username']);

// Admin can log in using either email or phone
$stmt = $db->prepare('
    SELECT id, name, email, phone, password_hash, role, status
    FROM users
    WHERE (email = ? OR phone = ?) AND role = "admin"
    LIMIT 1
');
$stmt->execute([$loginIdentifier, $loginIdentifier]);
$admin = $stmt->fetch();

if (!$admin || !password_verify($input['password'], $admin['password_hash'])) {
    Response::error('Invalid admin credentials.', 401);
}

if ($admin['status'] !== 'active') {
    Response::forbidden('Admin account is inactive or suspended.');
}

$token = Auth::generateToken([
    'user_id' => (int)$admin['id'],
    'role'    => 'admin',
    'email'   => $admin['email']
]);

Response::success('Admin login successful.', [
    'admin' => [
        'id'     => (int)$admin['id'],
        'name'   => $admin['name'],
        'email'  => $admin['email'],
        'phone'  => $admin['phone'],
        'role'   => $admin['role'],
        'status' => $admin['status'],
    ],
    'token' => $token
]);
