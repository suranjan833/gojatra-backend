<?php
/**
 * Admin Create Offer / Promo API
 * Endpoint: POST /admin/api/offers/add
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/offer_helper.php';
require_once __DIR__ . '/../../../shared/vehicle_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

$input       = getJsonInput();
$code        = strtoupper(trim((string)($input['code'] ?? '')));
$title       = trim((string)($input['title'] ?? ''));
$subtitle    = trim((string)($input['subtitle'] ?? ''));
$description = trim((string)($input['description'] ?? ''));
$tag         = strtoupper(trim((string)($input['tag'] ?? '')));
$targetRole  = strtolower(trim((string)($input['target_role'] ?? 'user')));
$vehicleType = trim((string)($input['vehicle_type'] ?? ''));
$discType    = strtolower(trim((string)($input['discount_type'] ?? 'flat')));
$discValue   = $input['discount_value'] ?? $input['flat_amount'] ?? 0;
$maxDiscount = $input['max_discount'] ?? $input['upto'] ?? $input['upto_amount'] ?? $input['upto_discount'] ?? null;
$bonusDays   = isset($input['bonus_days']) ? max(0, (int)$input['bonus_days']) : 0;
$bonusAmount = isset($input['bonus_amount']) && is_numeric($input['bonus_amount']) ? max(0.0, (float)$input['bonus_amount']) : 0.0;
$minAmount   = $input['min_amount'] ?? 0;
$maxAmount   = $input['max_amount'] ?? null;
$perUserLim  = isset($input['usage_limit_per_user']) ? (int)$input['usage_limit_per_user'] : 1;
$totalLim    = isset($input['total_usage_limit']) && $input['total_usage_limit'] !== '' ? (int)$input['total_usage_limit'] : null;
$startsAt    = trim((string)($input['starts_at'] ?? ''));
$expiresAt   = trim((string)($input['expires_at'] ?? ''));
$status      = strtolower(trim((string)($input['status'] ?? 'active')));

$errors = [];
if ($code === '' || !preg_match('/^[A-Z0-9_-]{3,40}$/', $code)) {
    $errors['code'][] = 'code must be 3-40 uppercase letters, numbers, _ or -.';
}
if ($title === '') {
    $errors['title'][] = 'title is required.';
}
if (!in_array($targetRole, ['user', 'rider', 'all'], true)) {
    $errors['target_role'][] = 'target_role must be user, rider, or all.';
}
if (!in_array($discType, ['flat', 'percentage'], true)) {
    $errors['discount_type'][] = 'discount_type must be flat or percentage.';
}
if (!is_numeric($discValue) || (float)$discValue < 0 || ((float)$discValue == 0 && $bonusDays === 0 && $bonusAmount == 0)) {
    $errors['discount_value'][] = 'Provide a positive discount_value, bonus_days, or bonus_amount.';
}
if ($discType === 'percentage' && is_numeric($discValue) && (float)$discValue > 100) {
    $errors['discount_value'][] = 'Percentage discount_value cannot exceed 100.';
}
if ($maxDiscount !== null && $maxDiscount !== '' && (!is_numeric($maxDiscount) || (float)$maxDiscount < 0)) {
    $errors['max_discount'][] = 'max_discount (upto) must be 0 or greater.';
}
if (!is_numeric($minAmount) || (float)$minAmount < 0) {
    $errors['min_amount'][] = 'min_amount must be 0 or greater.';
}
if ($maxAmount !== null && $maxAmount !== '' && (!is_numeric($maxAmount) || (float)$maxAmount < (float)$minAmount)) {
    $errors['max_amount'][] = 'max_amount must be greater than or equal to min_amount.';
}
if (!in_array($status, ['active', 'inactive'], true)) {
    $errors['status'][] = 'status must be active or inactive.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    if ($vehicleType !== '' && strtolower($vehicleType) !== 'all') {
        assertVehicleAvailable($pdo, $vehicleType);
    }

    $dup = $pdo->prepare('SELECT id FROM offers_promos WHERE code = ? LIMIT 1');
    $dup->execute([$code]);
    if ($dup->fetch()) {
        sendResponse(false, 'An offer with this promo code already exists.', null, 409);
    }

    $existingCols = getOffersTableColumns($pdo);

    $cols = [
        'code', 'title', 'subtitle', 'description', 'tag', 'target_role', 'vehicle_type',
        'discount_type', 'discount_value', 'max_discount', 'min_amount', 'max_amount',
        'usage_limit_per_user', 'total_usage_limit', 'starts_at', 'expires_at', 'status', 'created_by',
    ];
    $placeholders = [
        '?', '?', 'NULLIF(?, "")', 'NULLIF(?, "")', 'NULLIF(?, "")', '?', 'NULLIF(?, "")',
        '?', '?', '?', '?', '?', '?', '?', 'NULLIF(?, "")', 'NULLIF(?, "")', '?', '?',
    ];
    $values = [
        $code,
        $title,
        $subtitle,
        $description,
        $tag,
        $targetRole,
        $vehicleType,
        $discType,
        (float)$discValue,
        ($maxDiscount !== null && $maxDiscount !== '') ? (float)$maxDiscount : null,
        (float)$minAmount,
        ($maxAmount !== null && $maxAmount !== '') ? (float)$maxAmount : null,
        max(0, $perUserLim),
        $totalLim,
        $startsAt,
        $expiresAt,
        $status,
        $adminId,
    ];

    if (in_array('bonus_days', $existingCols, true)) {
        $cols[] = 'bonus_days';
        $placeholders[] = '?';
        $values[] = $bonusDays;
    }
    if (in_array('bonus_amount', $existingCols, true)) {
        $cols[] = 'bonus_amount';
        $placeholders[] = '?';
        $values[] = $bonusAmount;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO offers_promos (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $placeholders) . ')'
    );
    $stmt->execute($values);

    $id = (int)$pdo->lastInsertId();
    $fetch = $pdo->prepare('SELECT * FROM offers_promos WHERE id = ? LIMIT 1');
    $fetch->execute([$id]);

    sendResponse(true, 'Offer/promo created successfully.', formatOfferRow($fetch->fetch()), 201);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
