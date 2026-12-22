<?php
/**
 * Admin Edit Subscription API
 * Endpoint: PUT / POST /admin/api/subscriptions/edit
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/subscription_helper.php';
require_once __DIR__ . '/../../../shared/vehicle_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use PUT or POST.', null, 405);
}

authenticate($pdo, 'admin');

$input = getJsonInput();
$id = (int)($input['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    sendResponse(false, 'Valid id is required.', null, 422, ['id' => ['Valid id is required.']]);
}

$errors = [];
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
    ensureSubscriptionSchema($pdo);

    $existingStmt = $pdo->prepare('SELECT * FROM subscription_plans WHERE id = ? LIMIT 1');
    $existingStmt->execute([$id]);
    $existing = $existingStmt->fetch();
    if (!$existing) {
        sendResponse(false, 'Subscription plan not found.', null, 404);
    }

    $fields = [];
    $params = [];

    if (isset($input['city'])) {
        $c = trim((string)$input['city']);
        if (strcasecmp($c, 'Default') === 0 || strcasecmp($c, 'All Cities') === 0) $c = '';
        $fields[] = 'city = ?';
        $params[] = $c;
    }

    if (!empty($input['vehicle_type'])) {
        $vehicleType = normalizeVehicleType((string)$input['vehicle_type']);
        if ($vehicleType !== '') {
            assertVehicleAvailable($pdo, $vehicleType);
            $fields[] = 'vehicle_type = ?';
            $params[] = $vehicleType;
        }
    }

    if (isset($input['amount'])) {
        $fields[] = 'amount = ?';
        $params[] = (float)$input['amount'];
    }

    if (isset($input['days']) || isset($input['duration_days']) || isset($input['duration_value']) || isset($input['hours'])) {
        $unit = strtolower(trim((string)($input['duration_unit'] ?? $existing['duration_unit'] ?? 'days')));
        if (!in_array($unit, ['days', 'hours'], true)) {
            $unit = 'days';
        }
        $val = (int)($input['duration_value'] ?? $input['days'] ?? $input['duration_days'] ?? $input['hours'] ?? 0);
        if ($val <= 0) {
            sendResponse(false, 'duration value must be a positive integer.', null, 422);
        }
        $fields[] = 'duration_value = ?';
        $params[] = $val;
        $fields[] = 'duration_unit = ?';
        $params[] = $unit;
        $fields[] = 'duration_days = ?';
        $params[] = normalizeDurationDays($val, $unit);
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
