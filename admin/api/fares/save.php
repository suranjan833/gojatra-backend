<?php
/**
 * Admin Save / Update Dynamic Fare Tariff Rule API
 * Endpoint: POST / PUT /admin/api/fares/save
 * Body: {"vehicle_type": "bike", "base_fare": 39, "base_distance_km": 3, "morning_rate_per_km": 13, "afternoon_rate_per_km": 11, "evening_rate_per_km": 13, "night_rate_per_km": 15, "outstation_rate_per_km": 15, "gst_percent": 5, "is_active": true}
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

if ($vehCatId === null && $vehicleType === '') {
    sendResponse(false, 'vehicle_type or vehicle_category_id is required.', null, 422);
}

try {
    if ($vehCatId !== null) {
        $vStmt = $pdo->prepare('SELECT id, slug, name FROM vehicle_categories WHERE id = ? LIMIT 1');
        $vStmt->execute([$vehCatId]);
    } else {
        $vStmt = $pdo->prepare('SELECT id, slug, name FROM vehicle_categories WHERE slug = ? LIMIT 1');
        $vStmt->execute([$vehicleType]);
    }
    $veh = $vStmt->fetch();
    $slug = $veh ? $veh['slug'] : $vehicleType;
    $catId = $veh ? (int)$veh['id'] : null;

    assertVehicleAvailable($pdo, $slug, $catId);

    $baseFare     = isset($input['base_fare']) && is_numeric($input['base_fare']) ? (float)$input['base_fare'] : null;
    $baseDistKm   = isset($input['base_distance_km']) && is_numeric($input['base_distance_km']) ? (float)$input['base_distance_km'] : 3.0;
    $morningRate  = isset($input['morning_rate_per_km']) && is_numeric($input['morning_rate_per_km']) ? (float)$input['morning_rate_per_km'] : null;
    $afternoonRate = isset($input['afternoon_rate_per_km']) && is_numeric($input['afternoon_rate_per_km']) ? (float)$input['afternoon_rate_per_km'] : null;
    $eveningRate  = isset($input['evening_rate_per_km']) && is_numeric($input['evening_rate_per_km']) ? (float)$input['evening_rate_per_km'] : null;
    $nightRate    = isset($input['night_rate_per_km']) && is_numeric($input['night_rate_per_km']) ? (float)$input['night_rate_per_km'] : null;
    $outRate      = isset($input['outstation_rate_per_km']) && is_numeric($input['outstation_rate_per_km']) ? (float)$input['outstation_rate_per_km'] : null;
    $gstPercent   = isset($input['gst_percent']) && is_numeric($input['gst_percent']) ? (float)$input['gst_percent'] : 5.0;
    $minFare      = isset($input['minimum_fare']) && is_numeric($input['minimum_fare']) ? (float)$input['minimum_fare'] : ($baseFare ?? 0.0);
    $isActive     = isset($input['is_active']) ? (int)filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN) : 1;

    if ($baseFare === null || $morningRate === null || $afternoonRate === null || $eveningRate === null || $nightRate === null) {
        sendResponse(false, 'base_fare, morning_rate_per_km, afternoon_rate_per_km, evening_rate_per_km, and night_rate_per_km are required.', null, 422);
    }

    $pdo->prepare('
        INSERT INTO fare_rules
        (vehicle_category_id, vehicle_type, base_fare, base_distance_km, morning_rate_per_km, afternoon_rate_per_km,
         evening_rate_per_km, night_rate_per_km, outstation_rate_per_km, gst_percent, minimum_fare, is_active, updated_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            vehicle_category_id    = VALUES(vehicle_category_id),
            base_fare              = VALUES(base_fare),
            base_distance_km       = VALUES(base_distance_km),
            morning_rate_per_km    = VALUES(morning_rate_per_km),
            afternoon_rate_per_km  = VALUES(afternoon_rate_per_km),
            evening_rate_per_km    = VALUES(evening_rate_per_km),
            night_rate_per_km      = VALUES(night_rate_per_km),
            outstation_rate_per_km = VALUES(outstation_rate_per_km),
            gst_percent            = VALUES(gst_percent),
            minimum_fare           = VALUES(minimum_fare),
            is_active              = VALUES(is_active),
            updated_by             = VALUES(updated_by)
    ')->execute([
        $catId, $slug, $baseFare, $baseDistKm, $morningRate, $afternoonRate,
        $eveningRate, $nightRate, $outRate, $gstPercent, $minFare, $isActive, $adminId,
    ]);

    $fetch = $pdo->prepare('
        SELECT fr.*, vc.name AS vehicle_name
        FROM fare_rules fr
        LEFT JOIN vehicle_categories vc ON fr.vehicle_type = vc.slug
        WHERE fr.vehicle_type = ? LIMIT 1
    ');
    $fetch->execute([$slug]);

    sendResponse(true, 'Fare tariff rule saved successfully.', formatFareRuleRow($fetch->fetch()));
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
