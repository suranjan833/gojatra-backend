<?php
/**
 * Admin Save / Update City & Zone Fare Rule API
 * Endpoint: POST / PUT /admin/api/fares/save
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/fare_helper.php';
require_once __DIR__ . '/../../../shared/vehicle_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT'], true)) {
    sendResponse(false, 'Method not allowed. Use POST or PUT.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

$input       = getJsonInput();
$vehCatId    = !empty($input['vehicle_category_id']) ? (int)$input['vehicle_category_id'] : null;
$vehicleType = strtolower(trim((string)($input['vehicle_type'] ?? '')));
$city        = trim((string)($input['city'] ?? ''));
if (strcasecmp($city, 'Default') === 0 || strcasecmp($city, 'All Cities') === 0) {
    $city = '';
}
$zoneId      = isset($input['zone_id']) && is_numeric($input['zone_id']) ? max(0, (int)$input['zone_id']) : 0;

if ($vehCatId === null && $vehicleType === '') {
    sendResponse(false, 'vehicle_type or vehicle_category_id is required.', null, 422);
}

try {
    ensureFareSchema($pdo);

    if ($vehCatId !== null) {
        $vStmt = $pdo->prepare('SELECT id, slug, name FROM vehicle_categories WHERE id = ? LIMIT 1');
        $vStmt->execute([$vehCatId]);
    } else {
        $vStmt = $pdo->prepare('SELECT id, slug, name FROM vehicle_categories WHERE LOWER(slug) = LOWER(?) OR LOWER(name) = LOWER(?) LIMIT 1');
        $vStmt->execute([$vehicleType, $vehicleType]);
    }
    $veh = $vStmt->fetch();
    $slug = $veh ? $veh['slug'] : $vehicleType;
    $catId = $veh ? (int)$veh['id'] : null;

    assertVehicleAvailable($pdo, $slug, $catId);

    $baseFare     = isset($input['base_fare']) && is_numeric($input['base_fare']) ? (float)$input['base_fare'] : null;
    $baseDistKm   = isset($input['base_distance_km']) && is_numeric($input['base_distance_km']) ? (float)$input['base_distance_km'] : 1.0;
    $defaultPerKm = isset($input['per_km_rate']) && is_numeric($input['per_km_rate']) ? (float)$input['per_km_rate'] : null;
    $morningRate  = isset($input['morning_rate_per_km']) && is_numeric($input['morning_rate_per_km']) ? (float)$input['morning_rate_per_km'] : $defaultPerKm;
    $afternoonRate = isset($input['afternoon_rate_per_km']) && is_numeric($input['afternoon_rate_per_km']) ? (float)$input['afternoon_rate_per_km'] : $morningRate;
    $eveningRate  = isset($input['evening_rate_per_km']) && is_numeric($input['evening_rate_per_km']) ? (float)$input['evening_rate_per_km'] : $morningRate;
    $nightRate    = isset($input['night_rate_per_km']) && is_numeric($input['night_rate_per_km']) ? (float)$input['night_rate_per_km'] : $morningRate;
    $outRate      = isset($input['outstation_rate_per_km']) && is_numeric($input['outstation_rate_per_km']) ? (float)$input['outstation_rate_per_km'] : null;
    $waitingRate  = isset($input['waiting_charge_per_min']) && is_numeric($input['waiting_charge_per_min']) ? (float)$input['waiting_charge_per_min'] : 0.0;
    $freeWaitMin  = isset($input['free_wait_minutes']) && is_numeric($input['free_wait_minutes']) ? max(0, (int)$input['free_wait_minutes']) : 3;
    $maxSurgeCap  = isset($input['max_surge_cap']) && is_numeric($input['max_surge_cap']) ? max(1.0, (float)$input['max_surge_cap']) : 2.0;
    $cancelFee    = isset($input['cancellation_fee']) && is_numeric($input['cancellation_fee']) ? max(0.0, (float)$input['cancellation_fee']) : 0.0;
    $gstPercent   = isset($input['gst_percent']) && is_numeric($input['gst_percent']) ? (float)$input['gst_percent'] : 5.0;
    $minFare      = isset($input['minimum_fare']) && is_numeric($input['minimum_fare']) ? (float)$input['minimum_fare'] : ($baseFare ?? 0.0);
    $isActive     = isset($input['is_active']) ? (int)filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN) : 1;

    if ($baseFare === null || $morningRate === null) {
        sendResponse(false, 'base_fare and per-km rate are required.', null, 422);
    }

    $pdo->prepare('
        INSERT INTO fare_rules
        (city, zone_id, vehicle_category_id, vehicle_type, base_fare, base_distance_km,
         morning_rate_per_km, afternoon_rate_per_km, evening_rate_per_km, night_rate_per_km,
         outstation_rate_per_km, waiting_charge_per_min, free_wait_minutes, max_surge_cap,
         cancellation_fee, gst_percent, minimum_fare, is_active, updated_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            vehicle_category_id    = VALUES(vehicle_category_id),
            base_fare              = VALUES(base_fare),
            base_distance_km       = VALUES(base_distance_km),
            morning_rate_per_km    = VALUES(morning_rate_per_km),
            afternoon_rate_per_km  = VALUES(afternoon_rate_per_km),
            evening_rate_per_km    = VALUES(evening_rate_per_km),
            night_rate_per_km      = VALUES(night_rate_per_km),
            outstation_rate_per_km = VALUES(outstation_rate_per_km),
            waiting_charge_per_min = VALUES(waiting_charge_per_min),
            free_wait_minutes      = VALUES(free_wait_minutes),
            max_surge_cap          = VALUES(max_surge_cap),
            cancellation_fee       = VALUES(cancellation_fee),
            gst_percent            = VALUES(gst_percent),
            minimum_fare           = VALUES(minimum_fare),
            is_active              = VALUES(is_active),
            updated_by             = VALUES(updated_by)
    ')->execute([
        $city, $zoneId, $catId, $slug, $baseFare, $baseDistKm,
        $morningRate, $afternoonRate, $eveningRate, $nightRate,
        $outRate, $waitingRate, $freeWaitMin, $maxSurgeCap,
        $cancelFee, $gstPercent, $minFare, $isActive, $adminId,
    ]);

    $fetch = $pdo->prepare('
        SELECT fr.*, vc.name AS vehicle_name
        FROM fare_rules fr
        LEFT JOIN vehicle_categories vc ON LOWER(fr.vehicle_type) = LOWER(vc.slug)
        WHERE LOWER(fr.city) = LOWER(?) AND fr.zone_id = ? AND LOWER(fr.vehicle_type) = LOWER(?)
        LIMIT 1
    ');
    $fetch->execute([$city, $zoneId, $slug]);

    sendResponse(true, 'Fare rule saved successfully.', formatFareRuleRow($fetch->fetch()));
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
