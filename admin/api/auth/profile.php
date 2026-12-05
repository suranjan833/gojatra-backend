<?php


require_once __DIR__ . '/../../../shared/bootstrap.php';

use Shared\Response;
use Shared\Database;
use Shared\Validator;
use Shared\Auth;

// Only admin users can access this endpoint
$authAdmin = Auth::authenticate('admin');
$adminId = (int) $authAdmin['user_id'];
$db = Database::getConnection();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $db->prepare('
        SELECT id, name, email, phone, role, status, profile_photo, created_at
        FROM users
        WHERE id = ? AND role = "admin"
        LIMIT 1
    ');
    $stmt->execute([$adminId]);
    $admin = $stmt->fetch();

    if (!$admin) {
        Response::error('Admin user not found.', 404);
    }

    Response::success('Admin profile retrieved successfully.', [
        'id' => (int) $admin['id'],
        'name' => $admin['name'],
        'email' => $admin['email'],
        'phone' => $admin['phone'],
        'role' => $admin['role'],
        'status' => $admin['status'],
        'profile_photo' => $admin['profile_photo'],
        'created_at' => $admin['created_at'],
    ]);
}

if ($method === 'PUT') {
    $input = Validator::getJsonInput();
    $validator = new Validator($input);

    $rules = [];
    if (isset($input['name'])) {
        $rules['name'] = 'required|min:2';
    }
    if (isset($input['email'])) {
        $rules['email'] = 'email';
    }

    if (!empty($rules) && !$validator->validate($rules)) {
        Response::validationError($validator->getErrors());
    }

    $fields = [];
    $params = [];

    if (isset($input['name'])) {
        $fields[] = 'name = ?';
        $params[] = trim($input['name']);
    }

    if (isset($input['email'])) {
        $checkStmt = $db->prepare('SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1');
        $checkStmt->execute([trim($input['email']), $adminId]);
        if ($checkStmt->fetch()) {
            Response::error('Email is already taken by another account.', 409);
        }

        $fields[] = 'email = ?';
        $params[] = trim($input['email']);
    }

    if (empty($fields)) {
        Response::error('No fields provided to update.', 400);
    }

    $params[] = $adminId;
    $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?';
    $updateStmt = $db->prepare($sql);
    $updateStmt->execute($params);

    Response::success('Admin profile updated successfully.');
}

Response::error('Method not allowed. Use GET or PUT.', 405);
