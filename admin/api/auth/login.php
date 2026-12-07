<?php
/**
 * Admin Login API
 * Endpoint: POST /admin/api/auth/login
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$input = getJsonInput();
$errors = validateFields($input, [
    'username' => 'required',
    'password' => 'required',
]);

if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

$username = trim($input['username']);
$password = $input['password'];

try {
    $stmt = $pdo->prepare('
        SELECT id, name, email, phone, password_hash, role, status
        FROM users
        WHERE (email = ? OR phone = ?) AND role = "admin"
        LIMIT 1
    ');
    $stmt->execute([$username, $username]);
    $admin = $stmt->fetch();

    if (!$admin || !password_verify($password, $admin['password_hash'])) {
        sendResponse(false, 'Invalid admin credentials.', null, 401);
    }

    if ($admin['status'] !== 'active') {
        sendResponse(false, 'Admin account is inactive or suspended.', null, 403);
    }

    $token = generateToken([
        'user_id' => (int)$admin['id'],
        'role'    => 'admin',
        'email'   => $admin['email'],
    ]);

    sendResponse(true, 'Admin login successful.', [
        'admin' => [
            'id'     => (int)$admin['id'],
            'name'   => $admin['name'],
            'email'  => $admin['email'],
            'phone'  => $admin['phone'],
            'role'   => $admin['role'],
            'status' => $admin['status'],
        ],
        'token' => $token,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
