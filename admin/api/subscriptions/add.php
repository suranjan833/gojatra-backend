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

$input        = getJsonInput();
$vehicleType  = normalizeVehicleType((string)($input['vehicle_type'] ?? ''));
$city         = trim((string)($input['city'] ?? ''));
if (strcasecmp($city, 'Default') === 0 || strcasecmp($city, 'All Cities') === 0) {
    $city = '';
}
$amount       = $input['amount'] ?? null;
$durationUnit = strtolower(trim((string)($input['duration_unit'] ?? 'days')));
if (!in_array($durationUnit, ['days', 'hours'], true)) {
    $durationUnit = 'days';
}
$durationValue = (int)($input['duration_value'] ?? $input['days'] ?? $input['duration_days'] ?? $input['hours'] ?? 0);
$status        = strtolower(trim((string)($input['status'] ?? 'active')));

$errors = [];

if ($vehicleType === '') {
    $errors['vehicle_type'][] = 'vehicle_type is required (e.g., go_bike, go_cab, intercity_cab).';
}
if (!is_numeric($amount) || (float)$amount <= 0) {
    $errors['amount'][] = 'Valid positive subscription amount is required.';
}
if ($durationValue <= 0) {
    $errors['days'][] = 'Positive duration (days or hours) is required.';
}
if (!in_array($status, ['active', 'inactive'], true)) {
    $errors['status'][] = 'status must be active or inactive.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    ensureSubscriptionSchema($pdo);
    assertVehicleAvailable($pdo, $vehicleType);

    $planCode     = 'SUB-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    $durationDays = normalizeDurationDays($durationValue, $durationUnit);

    $stmt = $pdo->prepare('
        INSERT INTO subscription_plans
        (plan_code, city, vehicle_type, amount, duration_value, duration_unit, duration_days, status, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([
        $planCode,
        $city,
        $vehicleType,
        (float)$amount,
        $durationValue,
        $durationUnit,
        $durationDays,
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
