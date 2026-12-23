<?php
/**
 * Rider Signup Profile & Vehicle Details API (Step 1 after OTP)
 * Endpoint: POST /app/api/rider/auth/register_profile
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/notification_helper.php';
require_once __DIR__ . '/../../../../shared/rider_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authRider = authenticate($pdo, 'rider');
$riderId = (int)$authRider['user_id'];

$input = getJsonInput();
$fullName        = trim((string)($input['full_name'] ?? $input['name'] ?? ''));
$dob             = trim((string)($input['dob'] ?? ''));
$emergencyPhone  = trim((string)($input['emergency_contact'] ?? $input['emergency_phone'] ?? ''));
$vehicleType     = trim((string)($input['vehicle_type'] ?? ''));
$vehicleNumber   = strtoupper(trim((string)($input['vehicle_number'] ?? '')));
$vehicleModel    = trim((string)($input['vehicle_model'] ?? ''));
$vehicleSubType  = trim((string)($input['vehicle_subtype'] ?? ''));
$vehicleColor    = trim((string)($input['vehicle_color'] ?? ''));
if ($vehicleModel !== '' && $vehicleSubType !== '' && stripos($vehicleModel, $vehicleSubType) === false) {
    $vehicleModel .= ' · ' . $vehicleSubType;
}
$email           = trim((string)($input['email'] ?? ''));

$errors = validateFields([
    'full_name'         => $fullName,
    'dob'               => $dob,
    'emergency_contact' => $emergencyPhone,
    'vehicle_type'      => $vehicleType,
    'vehicle_number'    => $vehicleNumber,
], [
    'full_name'         => 'required|min:2',
    'dob'               => 'required',
    'emergency_contact' => 'required|phone',
    'vehicle_type'      => 'required',
    'vehicle_number'    => 'required|min:4',
]);

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'][] = 'Valid email address is required.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    // Validate vehicle_type dynamically against vehicle_categories
    $catStmt = $pdo->prepare('SELECT id, name, is_coming_soon, is_active FROM vehicle_categories WHERE slug = ? LIMIT 1');
    $catStmt->execute([$vehicleType]);
    $category = $catStmt->fetch();

    if (!$category || !(int)$category['is_active']) {
        sendResponse(false, 'Selected vehicle category is not available.', null, 422, [
            'vehicle_type' => ['Invalid or inactive vehicle category.'],
        ]);
    }
    if ((int)$category['is_coming_soon'] === 1) {
        sendResponse(false, "{$category['name']} is coming soon and not open for registration yet.", null, 422, [
            'vehicle_type' => ['This vehicle category is coming soon.'],
        ]);
    }

    // Check vehicle number uniqueness for other riders
    $vehCheck = $pdo->prepare('SELECT id FROM rider_profiles WHERE vehicle_number = ? AND user_id != ? LIMIT 1');
    $vehCheck->execute([$vehicleNumber, $riderId]);
    if ($vehCheck->fetch()) {
        sendResponse(false, 'This vehicle number is already registered with another rider.', null, 409);
    }

    $pdo->beginTransaction();

    $pdo->prepare('
        UPDATE users
        SET name = ?, email = COALESCE(NULLIF(?, ""), email), emergency_contact = NULLIF(?, "")
        WHERE id = ? AND role = "rider"
    ')->execute([$fullName, $email, $emergencyPhone, $riderId]);

    $exists = $pdo->prepare('SELECT id FROM rider_profiles WHERE user_id = ? LIMIT 1');
    $exists->execute([$riderId]);

    if ($exists->fetch()) {
        $pdo->prepare('
            UPDATE rider_profiles
            SET dob = NULLIF(?, ""), vehicle_type = ?, vehicle_number = ?,
                vehicle_model = NULLIF(?, ""), vehicle_color = NULLIF(?, "")
            WHERE user_id = ?
        ')->execute([$dob, $vehicleType, $vehicleNumber, $vehicleModel, $vehicleColor, $riderId]);
    } else {
        $pdo->prepare('
            INSERT INTO rider_profiles (user_id, dob, vehicle_type, vehicle_number, vehicle_model, vehicle_color, kyc_status)
            VALUES (?, NULLIF(?, ""), ?, ?, NULLIF(?, ""), NULLIF(?, ""), "incomplete")
        ')->execute([$riderId, $dob, $vehicleType, $vehicleNumber, $vehicleModel, $vehicleColor]);
    }

    $pdo->commit();

    sendWelcomeNotification($pdo, 'rider', [
        'id'    => $riderId,
        'name'  => $fullName,
        'phone' => $auth['phone'] ?? '',
        'email' => $email,
    ]);

    sendResponse(true, 'Rider profile saved. Please upload your KYC documents and selfie.', [
        'progress' => getRiderProgress($pdo, $riderId),
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
