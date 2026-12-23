<?php
/**
 * User Profile API
 * Endpoint: GET / PUT /app/api/user/auth/profile
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/fare_helper.php';
require_once __DIR__ . '/../../../../shared/review_helper.php';

$authUser = authenticate($pdo, 'user');
$userId   = (int)$authUser['user_id'];
$method   = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    ensurePendingDueColumn($pdo);
    ensureReviewSchema($pdo);
    $stmt = $pdo->prepare('
        SELECT u.id, u.name, u.email, u.phone, u.role, u.status, u.profile_photo,
               u.emergency_contact, COALESCE(u.pending_due, 0.00) AS pending_due,
               COALESCE(u.rating, 5.00) AS rating,
               u.created_at, w.balance AS wallet_balance
        FROM users u
        LEFT JOIN wallets w ON u.id = w.user_id
        WHERE u.id = ? AND u.role = "user"
        LIMIT 1
    ');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if (!$user) {
        sendResponse(false, 'User profile not found.', null, 404);
    }

    $addrStmt = $pdo->prepare('
        SELECT id, title, address, latitude, longitude
        FROM user_saved_addresses
        WHERE user_id = ?
        ORDER BY id DESC
    ');
    $addrStmt->execute([$userId]);

    $user['id'] = (int)$user['id'];
    $user['rating'] = (float)($user['rating'] ?? 5.00);
    $user['wallet_balance'] = (float)($user['wallet_balance'] ?? 0.00);
    $user['pending_due'] = (float)($user['pending_due'] ?? 0.00);
    $user['saved_addresses'] = $addrStmt->fetchAll() ?: [];

    sendResponse(true, 'User profile retrieved successfully.', $user);
}

if ($method === 'PUT') {
    $input = getJsonInput();
    $rules = [];
    if (isset($input['name']))              $rules['name'] = 'required|min:2';
    if (isset($input['email']))             $rules['email'] = 'email';
    if (isset($input['emergency_contact'])) $rules['emergency_contact'] = 'phone';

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
        $check->execute([trim($input['email']), $userId]);
        if ($check->fetch()) {
            sendResponse(false, 'This email is already in use by another account.', null, 409);
        }
        $fields[] = 'email = ?';
        $params[] = trim($input['email']);
    }
    if (isset($input['profile_photo'])) {
        $fields[] = 'profile_photo = ?';
        $params[] = trim($input['profile_photo']);
    }
    if (isset($input['emergency_contact'])) {
        $fields[] = 'emergency_contact = ?';
        $params[] = trim($input['emergency_contact']);
    }

    if (empty($fields)) {
        sendResponse(false, 'No valid fields provided to update.', null, 400);
    }

    $params[] = $userId;
    $pdo->prepare('UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ? AND role = "user"')->execute($params);

    sendResponse(true, 'User profile updated successfully.');
}

sendResponse(false, 'Method not allowed. Use GET or PUT.', null, 405);
