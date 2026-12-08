<?php


if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit;
}


function findAdminByIdentifier(PDO $pdo, array $input): array
{
    $phone = trim((string)($input['phone'] ?? ''));
    $username = trim((string)($input['username'] ?? $input['identifier'] ?? $input['email'] ?? ''));

    if ($phone === '' && $username === '') {
        sendResponse(false, 'Validation failed.', null, 422, [
            'identifier' => ['Email, phone, or username is required.'],
        ]);
    }

    if ($phone !== '') {
        $errors = validateFields(['phone' => $phone], ['phone' => 'required|phone']);
        if (!empty($errors)) {
            sendResponse(false, 'Validation failed.', null, 422, $errors);
        }
        $identifier = $phone;
    } else {
        $identifier = $username;
    }

    $stmt = $pdo->prepare('
        SELECT id, name, email, phone, role, status
        FROM users
        WHERE (email = ? OR phone = ?) AND role = "admin"
        LIMIT 1
    ');
    $stmt->execute([$identifier, $identifier]);
    $admin = $stmt->fetch();

    if (!$admin) {
        sendResponse(false, 'Admin account not found.', null, 404);
    }

    if ($admin['status'] !== 'active') {
        sendResponse(false, 'Admin account is inactive or suspended.', null, 403);
    }

    return $admin;
}

/**
 * Generate a 4-digit dev OTP (valid for 10 minutes) and invalidate prior unverified OTPs.
 */
function issueAdminDevOtp(PDO $pdo, string $phone): string
{
    $otp = str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
    $expiresAt = date('Y-m-d H:i:s', time() + 600);

    $pdo->prepare('UPDATE user_otps SET is_verified = 2 WHERE phone = ? AND is_verified = 0')
        ->execute([$phone]);
    $pdo->prepare('INSERT INTO user_otps (phone, otp, is_verified, expires_at) VALUES (?, ?, 0, ?)')
        ->execute([$phone, $otp, $expiresAt]);

    return $otp;
}

/**
 * Verify admin OTP, issue an admin JWT token, and send the login response.
 */
function verifyAdminOtpAndRespond(PDO $pdo, array $admin, string $otp): void
{
    checkRateLimit($pdo, 'admin_verify_otp', $admin['phone'], 5, 300);

    $stmt = $pdo->prepare('
        SELECT id FROM user_otps
        WHERE phone = ? AND otp = ? AND is_verified = 0 AND expires_at >= NOW()
        ORDER BY id DESC LIMIT 1
    ');
    $stmt->execute([$admin['phone'], $otp]);
    $otpRow = $stmt->fetch();

    if (!$otpRow) {
        sendResponse(false, 'Invalid or expired OTP. Please try again.', null, 400);
    }

    $pdo->prepare('UPDATE user_otps SET is_verified = 1 WHERE id = ?')
        ->execute([(int)$otpRow['id']]);

    $token = generateToken([
        'user_id' => (int)$admin['id'],
        'role'    => 'admin',
        'email'   => $admin['email'],
        'phone'   => $admin['phone'],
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
}
