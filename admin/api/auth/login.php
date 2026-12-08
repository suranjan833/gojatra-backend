<?php
/**
 * Admin Login API (Step 1: Verify Email/Phone + Password -> Issue Dev OTP)
 * Endpoint: POST /admin/api/auth/login
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/_otp_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$input = getJsonInput();
$identifier = trim((string)($input['username'] ?? $input['identifier'] ?? $input['email'] ?? $input['phone'] ?? ''));
$password   = (string)($input['password'] ?? '');

$errors = [];
if ($identifier === '') $errors['identifier'][] = 'Email or phone number is required.';
if ($password === '')   $errors['password'][]   = 'Password is required.';
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

// 429 Rate Limiter: Max 5 login attempts per 60 seconds
checkRateLimit($pdo, 'admin_login', $identifier, 5, 60);

try {
    $stmt = $pdo->prepare('
        SELECT id, name, email, phone, password_hash, role, status
        FROM users
        WHERE (email = ? OR phone = ?) AND role = "admin"
        LIMIT 1
    ');
    $stmt->execute([$identifier, $identifier]);
    $admin = $stmt->fetch();

    if (!$admin || empty($admin['password_hash']) || !password_verify($password, $admin['password_hash'])) {
        sendResponse(false, 'Invalid admin credentials.', null, 401);
    }

    if ($admin['status'] !== 'active') {
        sendResponse(false, 'Admin account is inactive or suspended.', null, 403);
    }

    // Generate 4-digit Dev OTP (Step 2: verify via /admin/api/auth/verify_otp)
    $otp = issueAdminDevOtp($pdo, $admin['phone']);

    sendResponse(true, 'Credentials verified. Please verify OTP to complete login.', [
        'otp_required' => true,
        'identifier'   => $identifier,
        'phone'        => $admin['phone'],
        'otp'          => $otp,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
