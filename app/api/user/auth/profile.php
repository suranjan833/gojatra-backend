<?php
/**
 * User Profile API (Fetch, Update JSON, and Profile Photo Upload)
 * Endpoint: GET / PUT / POST /app/api/user/auth/profile
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/fare_helper.php';
require_once __DIR__ . '/../../../../shared/review_helper.php';
require_once __DIR__ . '/../../../../shared/wallet_helper.php';

$authUser = authenticate($pdo, 'user');
$userId   = (int)$authUser['user_id'];
$method   = $_SERVER['REQUEST_METHOD'];

function buildUserPhotoUrl(?string $value): ?string
{
    $trimmed = trim((string)$value);
    if ($trimmed === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $trimmed)) {
        return $trimmed;
    }
    $path = ltrim(str_replace('\\', '/', $trimmed), '/');
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? '';
    if ($host === '') {
        return $path;
    }
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $basePrefix = '';
    foreach (['/admin/api/', '/app/api/'] as $marker) {
        $pos = strpos($scriptName, $marker);
        if ($pos !== false) {
            $basePrefix = substr($scriptName, 0, $pos);
            break;
        }
    }
    return $scheme . '://' . $host . $basePrefix . '/' . $path;
}

if ($method === 'PUT' || $method === 'POST') {
    $isMultipart = !empty($_FILES);
    $input = $isMultipart ? ($_POST ?: []) : getJsonInput();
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
        $params[] = trim((string)$input['name']);
    }
    if (isset($input['email'])) {
        $emailVal = trim((string)$input['email']);
        if ($emailVal !== '') {
            $check = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1');
            $check->execute([$emailVal, $userId]);
            if ($check->fetch()) {
                sendResponse(false, 'This email is already in use by another account.', null, 409);
            }
        }
        $fields[] = 'email = ?';
        $params[] = $emailVal !== '' ? $emailVal : null;
    }
    if (isset($input['emergency_contact'])) {
        $fields[] = 'emergency_contact = ?';
        $params[] = trim((string)$input['emergency_contact']);
    }
    if (isset($input['profile_photo'])) {
        $fields[] = 'profile_photo = ?';
        $params[] = trim((string)$input['profile_photo']);
    }

    $uploadFile = $_FILES['photo'] ?? $_FILES['profile_photo'] ?? $_FILES['image'] ?? null;
    if ($uploadFile && isset($uploadFile['tmp_name']) && (int)($uploadFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        if ((int)$uploadFile['size'] > 5 * 1024 * 1024) {
            sendResponse(false, 'Profile photo must be under 5 MB.', null, 422);
        }
        $origName = (string)($uploadFile['name'] ?? 'avatar.jpg');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }
        $dirRel = 'uploads/users/' . $userId;
        $dirAbs = dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dirRel);
        if (!is_dir($dirAbs) && !mkdir($dirAbs, 0775, true) && !is_dir($dirAbs)) {
            sendResponse(false, 'Failed to prepare upload directory.', null, 500);
        }
        $fileName = 'avatar_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
        $destAbs  = $dirAbs . DIRECTORY_SEPARATOR . $fileName;
        if (!move_uploaded_file($uploadFile['tmp_name'], $destAbs)) {
            sendResponse(false, 'Failed to save uploaded profile photo.', null, 500);
        }
        $fields[] = 'profile_photo = ?';
        $params[] = $dirRel . '/' . $fileName;
    }

    if (empty($fields)) {
        sendResponse(false, 'No valid fields provided to update.', null, 400);
    }

    $params[] = $userId;
    $pdo->prepare('UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ? AND role = "user"')->execute($params);
} elseif ($method !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET, POST or PUT.', null, 405);
}

ensurePendingDueColumn($pdo);
ensureReviewSchema($pdo);
$walletBd = getWalletBreakdown($pdo, $userId, 'user');

$stmt = $pdo->prepare('
    SELECT u.id, u.name, u.email, u.phone, u.role, u.status, u.profile_photo,
           u.emergency_contact, COALESCE(u.pending_due, 0.00) AS pending_due,
           COALESCE(u.rating, 5.00) AS rating,
           u.created_at
    FROM users u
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

$user['id']                   = (int)$user['id'];
$user['rating']               = (float)($user['rating'] ?? 5.00);
$user['profile_photo']        = buildUserPhotoUrl($user['profile_photo'] ?? null);
$user['wallet_balance']       = $walletBd['balance'];
$user['withdrawable_balance'] = $walletBd['withdrawable_balance'];
$user['promo_balance']        = $walletBd['promo_balance'];
$user['pending_due']          = (float)($user['pending_due'] ?? 0.00);
$user['saved_addresses']      = $addrStmt->fetchAll() ?: [];

$msg = ($method === 'GET') ? 'User profile retrieved successfully.' : 'User profile updated successfully.';
sendResponse(true, $msg, $user);
