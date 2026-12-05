<?php
/**
 * User (Customer / Passenger) Profile API
 * Endpoint: GET /app/api/user/auth/profile.php
 *           PUT /app/api/user/auth/profile.php
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';

use Shared\Response;
use Shared\Database;
use Shared\Validator;
use Shared\Auth;

// Strictly authorize customer user
$authUser = Auth::authenticate('user');
$userId = (int)$authUser['user_id'];
$db = Database::getConnection();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    // 1. Fetch user data with wallet
    $stmt = $db->prepare('
        SELECT u.id, u.name, u.email, u.phone, u.role, u.status, u.profile_photo,
               u.emergency_contact, u.created_at, w.balance as wallet_balance
        FROM users u
        LEFT JOIN wallets w ON u.id = w.user_id
        WHERE u.id = ? AND u.role = "user"
        LIMIT 1
    ');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if (!$user) {
        Response::error('User profile not found.', 404);
    }

    // 2. Fetch saved addresses (Home, Work, etc.)
    $addrStmt = $db->prepare('
        SELECT id, title, address, latitude, longitude
        FROM user_saved_addresses
        WHERE user_id = ?
        ORDER BY id DESC
    ');
    $addrStmt->execute([$userId]);
    $savedAddresses = $addrStmt->fetchAll() ?: [];

    Response::success('User profile retrieved successfully.', [
        'id'                => (int)$user['id'],
        'name'              => $user['name'],
        'email'             => $user['email'],
        'phone'             => $user['phone'],
        'role'              => $user['role'],
        'status'            => $user['status'],
        'profile_photo'     => $user['profile_photo'],
        'emergency_contact' => $user['emergency_contact'],
        'wallet_balance'    => (float)($user['wallet_balance'] ?? 0.00),
        'saved_addresses'   => $savedAddresses,
        'created_at'        => $user['created_at']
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
    if (isset($input['emergency_contact'])) {
        $rules['emergency_contact'] = 'phone';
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
        $checkStmt->execute([trim($input['email']), $userId]);
        if ($checkStmt->fetch()) {
            Response::error('This email is already in use by another account.', 409);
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
        Response::error('No valid fields provided to update.', 400);
    }

    $params[] = $userId;
    $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ? AND role = "user"';
    $updateStmt = $db->prepare($sql);
    $updateStmt->execute($params);

    Response::success('User profile updated successfully.');
}

Response::error('Method not allowed. Use GET or PUT.', 405);
