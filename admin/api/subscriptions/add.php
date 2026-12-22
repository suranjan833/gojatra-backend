<?php
/**
 * Admin Create Subscription Plan API (Days-based: 1 day = 24 hours)
 * Endpoint: POST /admin/api/subscriptions/add
 * Required: vehicle_type, amount, days (positive integer; backend calculates 24h per day)
 * Optional: status (active|inactive)
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/subscription_helper.php';
require_once __DIR__ . '/../../../shared/vehicle_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

$input       = getJsonInput();
$vehicleType = normalizeVehicleType((string)($input['vehicle_type'] ?? ''));
$amount      = $input['amount'] ?? null;
$days        = (int)($input['days'] ?? $input['duration_days'] ?? $input['duration_value'] ?? 0);
$status      = strtolower(trim((string)($input['status'] ?? 'active')));

$errors = [];

if ($vehicleType === '') {
    $errors['vehicle_type'][] = 'vehicle_type is required (e.g., bike, auto, sedan, ac_sedan, prime).';
}
if (!is_numeric($amount) || (float)$amount <= 0) {
    $errors['amount'][] = 'Valid positive subscription amount is required.';
}
if ($days <= 0) {
    $errors['days'][] = 'Positive days (e.g., 1 for 24 hours, 7 for 7 days) is required.';
}
if (!in_array($status, ['active', 'inactive'], true)) {
    $errors['status'][] = 'status must be active or inactive.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    assertVehicleAvailable($pdo, $vehicleType);

    $planCode = 'SUB-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

    $stmt = $pdo->prepare('
        INSERT INTO subscription_plans
        (plan_code, vehicle_type, amount, duration_value, duration_unit, duration_days, status, created_by)
        VALUES (?, ?, ?, ?, "days", ?, ?, ?)
    ');
    $stmt->execute([
        $planCode,
        $vehicleType,
        (float)$amount,
        $days,
        $days,
        $status,
        $adminId,
    ]);

    $id = (int)$pdo->lastInsertId();
    $fetch = $pdo->prepare('
        SELECT sp.*, vc.name AS vehicle_name
        FROM subscription_plans sp
        LEFT JOIN vehicle_categories vc ON sp.vehicle_type = vc.slug
        WHERE sp.id = ? LIMIT 1
    ');
    $fetch->execute([$id]);

    sendResponse(true, 'Subscription plan created successfully.', formatPlanRow($fetch->fetch()), 201);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
