<?php
/**
 * Admin Create Rider Incentive / Quest API
 * Endpoint: POST /admin/api/incentives/add
 * Body: {"title": "Starter Hustle", "description": "...", "vehicle_type": "all|bike|...", "period_type": "today|week|month", "target_rides": 5, "bonus_amount": 75, "status": "active"}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/incentives_helper.php';
require_once __DIR__ . '/../../../shared/vehicle_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

$input       = getJsonInput();
$title       = trim((string)($input['title'] ?? ''));
$description = trim((string)($input['description'] ?? ''));
$vehicleType = strtolower(trim((string)($input['vehicle_type'] ?? 'all')));
$periodType  = strtolower(trim((string)($input['period_type'] ?? 'today')));
$targetRides = (int)($input['target_rides'] ?? 0);
$bonusAmount = isset($input['bonus_amount']) && is_numeric($input['bonus_amount']) ? round((float)$input['bonus_amount'], 2) : 0.0;
$status      = strtolower(trim((string)($input['status'] ?? 'active')));
$startsAt    = trim((string)($input['starts_at'] ?? ''));
$endsAt      = trim((string)($input['ends_at'] ?? ''));

$errors = [];
if ($title === '') {
    $errors['title'][] = 'Title is required.';
}
if ($description === '') {
    $errors['description'][] = 'Description is required.';
}
if (!in_array($periodType, ['today', 'week', 'month'], true)) {
    $errors['period_type'][] = 'period_type must be today, week, or month.';
}
if ($targetRides <= 0) {
    $errors['target_rides'][] = 'target_rides must be greater than 0.';
}
if ($bonusAmount <= 0) {
    $errors['bonus_amount'][] = 'bonus_amount must be greater than 0.';
}
if (!in_array($status, ['active', 'inactive'], true)) {
    $errors['status'][] = 'status must be active or inactive.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    if ($vehicleType !== '' && $vehicleType !== 'all') {
        assertVehicleAvailable($pdo, $vehicleType);
    }

    ensureIncentivesTables($pdo);

    $code = 'INC-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    $dbVehicle = ($vehicleType === '' || $vehicleType === 'all') ? null : $vehicleType;

    $stmt = $pdo->prepare('
        INSERT INTO rider_incentives
        (incentive_code, title, description, vehicle_type, period_type, target_rides, bonus_amount, status, starts_at, ends_at, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?, ""), NULLIF(?, ""), ?)
    ');
    $stmt->execute([
        $code,
        $title,
        $description,
        $dbVehicle,
        $periodType,
        $targetRides,
        $bonusAmount,
        $status,
        $startsAt,
        $endsAt,
        $adminId,
    ]);

    $id = (int)$pdo->lastInsertId();
    $fetch = $pdo->prepare('SELECT * FROM rider_incentives WHERE id = ? LIMIT 1');
    $fetch->execute([$id]);

    sendResponse(true, 'Incentive created successfully.', formatIncentiveRow($fetch->fetch()), 201);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
