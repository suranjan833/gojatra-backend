<?php
/**
 * Rider Verify OTP API (Creates Rider Session + Returns Exact Resume Step)
 * Endpoint: POST /app/api/rider/auth/verify_otp
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rider_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$input = getJsonInput();
$errors = validateFields($input, [
    'phone' => 'required|phone',
    'otp'   => 'required|min:4',
]);
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

$phone = trim($input['phone']);
$otp   = trim($input['otp']);

// 429 Rate Limiter: Max 5 attempts per 300 seconds
checkRateLimit($pdo, 'rider_verify_otp', $phone, 5, 300);

$otpStmt = $pdo->prepare('
    SELECT id FROM user_otps
    WHERE phone = ? AND otp = ? AND is_verified = 0 AND expires_at >= NOW()
    ORDER BY id DESC LIMIT 1
');
$otpStmt->execute([$phone, $otp]);
$otpRow = $otpStmt->fetch();

if (!$otpRow) {
    sendResponse(false, 'Invalid or expired OTP. Please try again.', null, 400);
}

try {
    $pdo->beginTransaction();

    $pdo->prepare('UPDATE user_otps SET is_verified = 1 WHERE id = ?')->execute([(int)$otpRow['id']]);

    $stmt = $pdo->prepare('SELECT id, status FROM users WHERE phone = ? AND role = "rider" LIMIT 1');
    $stmt->execute([$phone]);
    $rider = $stmt->fetch();

    if (!$rider) {
        // Check phone not already used by customer/admin
        $conflict = $pdo->prepare('SELECT id FROM users WHERE phone = ? LIMIT 1');
        $conflict->execute([$phone]);
        if ($conflict->fetch()) {
            $pdo->rollBack();
            sendResponse(false, 'This phone number is already registered with another role.', null, 409);
        }

        // Create base rider user so progress can be saved across app restarts
        $pdo->prepare('
            INSERT INTO users (name, phone, role, status)
            VALUES ("New Rider", ?, "rider", "pending_approval")
        ')->execute([$phone]);
        $riderId = (int)$pdo->lastInsertId();

        $pdo->prepare('INSERT INTO wallets (user_id, balance) VALUES (?, 0.00)')->execute([$riderId]);
    } else {
        $riderId = (int)$rider['id'];
        if ($rider['status'] === 'suspended') {
            $pdo->rollBack();
            sendResponse(false, 'Your rider account has been suspended.', null, 403);
        }
    }

    $pdo->commit();

    $token = generateToken([
        'user_id' => $riderId,
        'role'    => 'rider',
        'phone'   => $phone,
    ]);

    $progress = getRiderProgress($pdo, $riderId);

    sendResponse(true, 'OTP verified successfully.', [
        'token'    => $token,
        'progress' => $progress,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
