<?php
/**
 * Admin Create Subscription API
 * Endpoint: POST /admin/api/subscriptions/add
 * Required: vehicle_type (or vehicle_category_id), amount, from_date (YYYY-MM-DD), to_date (YYYY-MM-DD)
 * Optional: start_time (HH:MM), end_time (HH:MM), duration_value, duration_unit, status
 * Note: to_date is the end point. If end_time is omitted, subscription expires at 12:00 AM midnight after to_date ends.
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/subscription_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

$input = getJsonInput();
$vehicleCategoryId = !empty($input['vehicle_category_id']) ? (int)$input['vehicle_category_id'] : null;
$vehicleType       = trim((string)($input['vehicle_type'] ?? ''));
$amount            = $input['amount'] ?? null;
$durationValue     = (int)($input['duration_value'] ?? $input['days'] ?? $input['duration_days'] ?? 0);
$durationUnit      = strtolower(trim((string)($input['duration_unit'] ?? 'days')));
$fromDate          = trim((string)($input['from_date'] ?? $input['start_date'] ?? ''));
$toDate            = trim((string)($input['to_date'] ?? $input['end_date'] ?? $input['calendar_date'] ?? ''));
$startTime         = trim((string)($input['start_time'] ?? ''));
$endTime           = trim((string)($input['end_time'] ?? $input['time'] ?? ''));
$status            = strtolower(trim((string)($input['status'] ?? 'active')));

$errors = validateDateRangeAndTime($fromDate ?: null, $toDate ?: null, $startTime ?: null, $endTime ?: null);

if ($vehicleCategoryId === null && $vehicleType === '') {
    $errors['vehicle_type'][] = 'vehicle_type or vehicle_category_id is required.';
}
if (!is_numeric($amount) || (float)$amount <= 0) {
    $errors['amount'][] = 'Valid positive subscription amount is required.';
}
if ($fromDate === '') {
    $errors['from_date'][] = 'from_date (YYYY-MM-DD) is required.';
}
if ($toDate === '') {
    $errors['to_date'][] = 'to_date (YYYY-MM-DD) is required.';
}
if (!in_array($durationUnit, ['days', 'hours', 'months'], true)) {
    $errors['duration_unit'][] = 'duration_unit must be days, hours, or months.';
}
if (!in_array($status, ['active', 'inactive'], true)) {
    $errors['status'][] = 'status must be active or inactive.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    if ($vehicleCategoryId !== null) {
        $vStmt = $pdo->prepare('SELECT id, slug FROM vehicle_categories WHERE id = ? LIMIT 1');
        $vStmt->execute([$vehicleCategoryId]);
    } else {
        $vStmt = $pdo->prepare('SELECT id, slug FROM vehicle_categories WHERE slug = ? LIMIT 1');
        $vStmt->execute([$vehicleType]);
    }
    $veh = $vStmt->fetch();

    if (!$veh) {
        sendResponse(false, 'Selected vehicle category not found.', null, 404);
    }

    $finalDurationValue = $durationValue > 0
        ? $durationValue
        : max(1, (int)round((strtotime($toDate) - strtotime($fromDate)) / 86400) + 1);
    $durationDays = normalizeDurationDays($finalDurationValue, $durationUnit);
    $planCode = 'SUB-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

    $stmt = $pdo->prepare('
        INSERT INTO subscription_plans
        (plan_code, vehicle_category_id, vehicle_type, amount, duration_value, duration_unit, duration_days, from_date, to_date, start_time, end_time, status, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?, ""), NULLIF(?, ""), ?, ?)
    ');
    $stmt->execute([
        $planCode,
        (int)$veh['id'],
        $veh['slug'],
        (float)$amount,
        $finalDurationValue,
        $durationUnit,
        $durationDays,
        $fromDate,
        $toDate,
        $startTime,
        $endTime,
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
