<?php


require_once __DIR__ . '/../../../shared/bootstrap.php';

$authAdmin = authenticate($pdo, 'admin');
$adminId = (int) $authAdmin['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $pdo->prepare('
        SELECT id, name, email, phone, role, status, profile_photo, created_at
        FROM users
        WHERE id = ? AND role = "admin"
        LIMIT 1
    ');
    $stmt->execute([$adminId]);
    $admin = $stmt->fetch();

    if (!$admin) {
        sendResponse(false, 'Admin user not found.', null, 404);
    }

    $admin['id'] = (int) $admin['id'];
    sendResponse(true, 'Admin profile retrieved successfully.', $admin);
}

if ($method === 'PUT') {
    $input = getJsonInput();
    $rules = [];
    if (isset($input['name']))
        $rules['name'] = 'required|min:2';
    if (isset($input['email']))
        $rules['email'] = 'email';

    $errors = !empty($rules) ? validateFields($input, $rules) : [];
    if (!empty($errors)) {
        sendResponse(false, 'Validation failed.', null, 422, $errors);
    }

    $fields = [];
    $params = [];

    if (isset($input['name'])) {
        $fields[] = 'name = ?';
        $params[] = trim($input['name']);
    }

    if (isset($input['email'])) {
        $check = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1');
        $check->execute([trim($input['email']), $adminId]);
        if ($check->fetch()) {
            sendResponse(false, 'Email is already taken by another account.', null, 409);
        }
        $fields[] = 'email = ?';
        $params[] = trim($input['email']);
    }

    if (empty($fields)) {
        sendResponse(false, 'No fields provided to update.', null, 400);
    }

    $params[] = $adminId;
    $stmt = $pdo->prepare('UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ? AND role = "admin"');
    $stmt->execute($params);

    sendResponse(true, 'Admin profile updated successfully.');
}

sendResponse(false, 'Method not allowed. Use GET or PUT.', null, 405);
