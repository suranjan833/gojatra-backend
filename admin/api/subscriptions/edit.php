<?php
/**
 * Admin Edit Subscription API
 * Endpoint: PUT / POST /admin/api/subscriptions/edit
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/subscription_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use PUT or POST.', null, 405);
}

authenticate($pdo, 'admin');

$input = getJsonInput();
$id = (int)($input['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    sendResponse(false, 'Valid id is required.', null, 422, ['id' => ['Valid id is required.']]);
}

$fromDate  = isset($input['from_date']) ? trim((string)$input['from_date']) : (isset($input['start_date']) ? trim((string)$input['start_date']) : null);
$toDate    = isset($input['to_date']) ? trim((string)$input['to_date']) : (isset($input['end_date']) ? trim((string)$input['end_date']) : (isset($input['calendar_date']) ? trim((string)$input['calendar_date']) : null));
$startTime = isset($input['start_time']) ? trim((string)$input['start_time']) : null;
$endTime   = isset($input['end_time']) ? trim((string)$input['end_time']) : (isset($input['time']) ? trim((string)$input['time']) : null);
$errors    = validateDateRangeAndTime($fromDate, $toDate, $startTime, $endTime);

if (isset($input['amount']) && (!is_numeric($input['amount']) || (float)$input['amount'] <= 0)) {
    $errors['amount'][] = 'Amount must be greater than 0.';
}
if (isset($input['status']) && !in_array($input['status'], ['active', 'inactive'], true)) {
    $errors['status'][] = 'status must be active or inactive.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    $existingStmt = $pdo->prepare('SELECT * FROM subscription_plans WHERE id = ? LIMIT 1');
    $existingStmt->execute([$id]);
    $existing = $existingStmt->fetch();
    if (!$existing) {
        sendResponse(false, 'Subscription plan not found.', null, 404);
    }

    $fields = [];
    $params = [];

    if (!empty($input['vehicle_category_id']) || !empty($input['vehicle_type'])) {
        if (!empty($input['vehicle_category_id'])) {
            $vStmt = $pdo->prepare('SELECT id, slug FROM vehicle_categories WHERE id = ? LIMIT 1');
            $vStmt->execute([(int)$input['vehicle_category_id']]);
        } else {
            $vStmt = $pdo->prepare('SELECT id, slug FROM vehicle_categories WHERE slug = ? LIMIT 1');
            $vStmt->execute([trim((string)$input['vehicle_type'])]);
        }
        $veh = $vStmt->fetch();
        if (!$veh) {
            sendResponse(false, 'Selected vehicle category not found.', null, 404);
        }
        $fields[] = 'vehicle_category_id = ?';
        $params[] = (int)$veh['id'];
        $fields[] = 'vehicle_type = ?';
        $params[] = $veh['slug'];
    }

    if (isset($input['amount'])) {
        $fields[] = 'amount = ?';
        $params[] = (float)$input['amount'];
    }

    if (isset($input['duration_value']) || isset($input['days']) || isset($input['duration_unit'])) {
        $val  = (int)($input['duration_value'] ?? $input['days'] ?? $existing['duration_value']);
        $unit = strtolower(trim((string)($input['duration_unit'] ?? $existing['duration_unit'])));
        if ($val <= 0 || !in_array($unit, ['days', 'hours', 'months'], true)) {
            sendResponse(false, 'Invalid duration_value or duration_unit.', null, 422);
        }
        $fields[] = 'duration_value = ?';
        $params[] = $val;
        $fields[] = 'duration_unit = ?';
        $params[] = $unit;
        $fields[] = 'duration_days = ?';
        $params[] = normalizeDurationDays($val, $unit);
    }

    if ($fromDate !== null && $fromDate !== '') {
        $fields[] = 'from_date = ?';
        $params[] = $fromDate;
    }
    if ($toDate !== null && $toDate !== '') {
        $fields[] = 'to_date = ?';
        $params[] = $toDate;
    }
    $effectiveFrom = ($fromDate !== null && $fromDate !== '') ? $fromDate : ($existing['from_date'] ?? null);
    $effectiveTo   = ($toDate !== null && $toDate !== '') ? $toDate : ($existing['to_date'] ?? null);
    if ($effectiveFrom && $effectiveTo && strtotime($effectiveTo) < strtotime($effectiveFrom)) {
        sendResponse(false, 'to_date must be on or after from_date.', null, 422);
    }
    if ($startTime !== null) {
        $fields[] = 'start_time = NULLIF(?, "")';
        $params[] = $startTime;
    }
    if ($endTime !== null) {
        $fields[] = 'end_time = NULLIF(?, "")';
        $params[] = $endTime;
    }
    if (isset($input['status'])) {
        $fields[] = 'status = ?';
        $params[] = $input['status'];
    }

    if (empty($fields)) {
        sendResponse(false, 'No valid fields provided to update.', null, 400);
    }

    $params[] = $id;
    $pdo->prepare('UPDATE subscription_plans SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($params);

    $fetch = $pdo->prepare('
        SELECT sp.*, vc.name AS vehicle_name
        FROM subscription_plans sp
        LEFT JOIN vehicle_categories vc ON sp.vehicle_type = vc.slug
        WHERE sp.id = ? LIMIT 1
    ');
    $fetch->execute([$id]);

    sendResponse(true, 'Subscription plan updated successfully.', formatPlanRow($fetch->fetch()));
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
