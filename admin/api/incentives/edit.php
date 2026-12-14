<?php
/**
 * Admin Edit Rider Incentive / Quest API
 * Endpoint: PUT / POST /admin/api/incentives/edit
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/incentives_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use PUT or POST.', null, 405);
}

authenticate($pdo, 'admin');
ensureIncentivesTables($pdo);

$input = getJsonInput();
$id = (int)($input['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    sendResponse(false, 'Valid id is required.', null, 422, ['id' => ['Valid id is required.']]);
}

try {
    $stmt = $pdo->prepare('SELECT * FROM rider_incentives WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        sendResponse(false, 'Incentive not found.', null, 404);
    }

    $fields = [];
    $params = [];

    if (isset($input['title']) && trim((string)$input['title']) !== '') {
        $fields[] = 'title = ?';
        $params[] = trim((string)$input['title']);
    }
    if (isset($input['description']) && trim((string)$input['description']) !== '') {
        $fields[] = 'description = ?';
        $params[] = trim((string)$input['description']);
    }
    if (array_key_exists('vehicle_type', $input)) {
        $v = strtolower(trim((string)$input['vehicle_type']));
        $fields[] = 'vehicle_type = NULLIF(?, "")';
        $params[] = ($v === 'all') ? '' : $v;
    }
    if (isset($input['period_type'])) {
        $p = strtolower(trim((string)$input['period_type']));
        if (!in_array($p, ['today', 'week', 'month'], true)) {
            sendResponse(false, 'period_type must be today, week, or month.', null, 422);
        }
        $fields[] = 'period_type = ?';
        $params[] = $p;
    }
    if (isset($input['target_rides'])) {
        $t = (int)$input['target_rides'];
        if ($t <= 0) {
            sendResponse(false, 'target_rides must be greater than 0.', null, 422);
        }
        $fields[] = 'target_rides = ?';
        $params[] = $t;
    }
    if (isset($input['bonus_amount'])) {
        $b = is_numeric($input['bonus_amount']) ? round((float)$input['bonus_amount'], 2) : 0;
        if ($b <= 0) {
            sendResponse(false, 'bonus_amount must be greater than 0.', null, 422);
        }
        $fields[] = 'bonus_amount = ?';
        $params[] = $b;
    }
    if (isset($input['status'])) {
        $s = strtolower(trim((string)$input['status']));
        if (!in_array($s, ['active', 'inactive'], true)) {
            sendResponse(false, 'status must be active or inactive.', null, 422);
        }
        $fields[] = 'status = ?';
        $params[] = $s;
    }
    if (array_key_exists('starts_at', $input)) {
        $fields[] = 'starts_at = NULLIF(?, "")';
        $params[] = trim((string)$input['starts_at']);
    }
    if (array_key_exists('ends_at', $input)) {
        $fields[] = 'ends_at = NULLIF(?, "")';
        $params[] = trim((string)$input['ends_at']);
    }

    if (empty($fields)) {
        sendResponse(false, 'No valid fields provided to update.', null, 400);
    }

    $params[] = $id;
    $pdo->prepare('UPDATE rider_incentives SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($params);

    $fetch = $pdo->prepare('SELECT * FROM rider_incentives WHERE id = ? LIMIT 1');
    $fetch->execute([$id]);

    sendResponse(true, 'Incentive updated successfully.', formatIncentiveRow($fetch->fetch()));
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
