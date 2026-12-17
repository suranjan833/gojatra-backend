<?php
/**
 * Admin Edit Offer / Promo API
 * Endpoint: PUT / POST /admin/api/offers/edit
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/offer_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use PUT or POST.', null, 405);
}

authenticate($pdo, 'admin');

$input = getJsonInput();
$id = (int)($input['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    sendResponse(false, 'Valid id is required.', null, 422, ['id' => ['Valid id is required.']]);
}

try {
    $check = $pdo->prepare('SELECT * FROM offers_promos WHERE id = ? LIMIT 1');
    $check->execute([$id]);
    $existing = $check->fetch();
    if (!$existing) {
        sendResponse(false, 'Offer not found.', null, 404);
    }

    $fields = [];
    $params = [];

    if (isset($input['code'])) {
        $code = strtoupper(trim((string)$input['code']));
        if (!preg_match('/^[A-Z0-9_-]{3,40}$/', $code)) {
            sendResponse(false, 'Invalid promo code format.', null, 422);
        }
        $dup = $pdo->prepare('SELECT id FROM offers_promos WHERE code = ? AND id != ? LIMIT 1');
        $dup->execute([$code, $id]);
        if ($dup->fetch()) {
            sendResponse(false, 'Another offer already uses this code.', null, 409);
        }
        $fields[] = 'code = ?';
        $params[] = $code;
    }

    foreach (['title', 'subtitle', 'description', 'tag', 'vehicle_type'] as $col) {
        if (array_key_exists($col, $input)) {
            $val = trim((string)$input[$col]);
            if ($col === 'title' && $val === '') {
                sendResponse(false, 'title cannot be empty.', null, 422);
            }
            $fields[] = $col === 'title' ? 'title = ?' : "$col = NULLIF(?, \"\")";
            $params[] = $col === 'tag' ? strtoupper($val) : $val;
        }
    }

    if (isset($input['target_role'])) {
        $role = strtolower(trim((string)$input['target_role']));
        if (!in_array($role, ['user', 'rider', 'all'], true)) {
            sendResponse(false, 'target_role must be user, rider, or all.', null, 422);
        }
        $fields[] = 'target_role = ?';
        $params[] = $role;
    }
    if (isset($input['discount_type'])) {
        $dt = strtolower(trim((string)$input['discount_type']));
        if (!in_array($dt, ['flat', 'percentage'], true)) {
            sendResponse(false, 'discount_type must be flat or percentage.', null, 422);
        }
        $fields[] = 'discount_type = ?';
        $params[] = $dt;
    }
    if (isset($input['discount_value'])) {
        if (!is_numeric($input['discount_value']) || (float)$input['discount_value'] <= 0) {
            sendResponse(false, 'discount_value must be greater than 0.', null, 422);
        }
        $fields[] = 'discount_value = ?';
        $params[] = (float)$input['discount_value'];
    }
    foreach (['max_discount', 'bonus_amount', 'min_amount', 'max_amount'] as $numCol) {
        if (array_key_exists($numCol, $input)) {
            $val = $input[$numCol];
            $fields[] = "$numCol = ?";
            $params[] = ($val === null || $val === '') ? (in_array($numCol, ['min_amount', 'bonus_amount'], true) ? 0.0 : null) : (float)$val;
        }
    }
    if (isset($input['bonus_days'])) {
        $fields[] = 'bonus_days = ?';
        $params[] = max(0, (int)$input['bonus_days']);
    }
    if (isset($input['usage_limit_per_user'])) {
        $fields[] = 'usage_limit_per_user = ?';
        $params[] = max(0, (int)$input['usage_limit_per_user']);
    }
    if (array_key_exists('total_usage_limit', $input)) {
        $fields[] = 'total_usage_limit = ?';
        $params[] = ($input['total_usage_limit'] === null || $input['total_usage_limit'] === '') ? null : (int)$input['total_usage_limit'];
    }
    foreach (['starts_at', 'expires_at'] as $dtCol) {
        if (array_key_exists($dtCol, $input)) {
            $fields[] = "$dtCol = NULLIF(?, \"\")";
            $params[] = trim((string)$input[$dtCol]);
        }
    }
    if (isset($input['status'])) {
        $st = strtolower(trim((string)$input['status']));
        if (!in_array($st, ['active', 'inactive'], true)) {
            sendResponse(false, 'status must be active or inactive.', null, 422);
        }
        $fields[] = 'status = ?';
        $params[] = $st;
    }

    if (empty($fields)) {
        sendResponse(false, 'No valid fields provided to update.', null, 400);
    }

    $params[] = $id;
    $pdo->prepare('UPDATE offers_promos SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($params);

    $fetch = $pdo->prepare('SELECT * FROM offers_promos WHERE id = ? LIMIT 1');
    $fetch->execute([$id]);

    sendResponse(true, 'Offer/promo updated successfully.', formatOfferRow($fetch->fetch()));
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
