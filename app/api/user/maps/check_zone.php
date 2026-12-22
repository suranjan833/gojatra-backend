<?php
/**
 * User App: Check Pickup & Drop Inside Admin Service Zones
 * Endpoint: POST /app/api/user/maps/check_zone
 * Body: {"pickup_lat": 22.5726, "pickup_lng": 88.3639, "drop_lat": 22.55, "drop_lng": 88.35}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';
require_once __DIR__ . '/../../../../shared/city_helper.php';
require_once __DIR__ . '/../../../../shared/rate_limit.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$auth = authenticate($pdo, 'user');
checkRateLimit($pdo, 'maps_check_zone', (string)$auth['user_id'], 40, 60);

$input = getJsonInput();
$pLat = $input['pickup_lat'] ?? $input['lat'] ?? null;
$pLng = $input['pickup_lng'] ?? $input['lng'] ?? null;
$dLat = $input['drop_lat'] ?? null;
$dLng = $input['drop_lng'] ?? null;

if (!is_numeric($pLat) || !is_numeric($pLng)) {
    sendResponse(false, 'Valid pickup_lat and pickup_lng are required.', null, 422);
}

try {
    $pickupPincode = $input['pickup_pincode'] ?? $input['pincode'] ?? null;
    if (!isPincodeServiceable($pdo, $pickupPincode)) {
        sendResponse(true, 'Service is currently unavailable in this pincode.', [
            'service_available' => false,
            'pincode_blocked'   => true,
        ]);
    }

    $pickupZone = findContainingZone($pdo, (float)$pLat, (float)$pLng, true);
    $dropZone = (is_numeric($dLat) && is_numeric($dLng))
        ? findContainingZone($pdo, (float)$dLat, (float)$dLng, true)
        : null;

    $hasDrop = (is_numeric($dLat) && is_numeric($dLng));
    $serviceAvailable = $pickupZone !== null;
    $tripScope = !$hasDrop
        ? ($pickupZone !== null ? 'local' : null)
        : ($dropZone !== null ? 'local' : 'outstation');

    if (!$serviceAvailable) {
        $msg = 'Sorry, GoJatra service is not available at this pickup location yet.';
    } elseif ($tripScope === 'outstation') {
        $msg = 'Pickup is in service zone. Destination is outside city zone (Outstation / Intercity ride).';
    } else {
        $msg = 'Service is available in your selected area.';
    }

    sendResponse(true, $msg, [
        'service_available' => $serviceAvailable,
        'trip_scope'        => $tripScope,
        'pickup_in_zone'    => $pickupZone !== null,
        'pickup_zone'       => $pickupZone ? ['id' => $pickupZone['id'], 'zone_code' => $pickupZone['zone_code'], 'name' => $pickupZone['name']] : null,
        'drop_in_zone'      => $hasDrop ? ($dropZone !== null) : null,
        'drop_zone'         => $dropZone ? ['id' => $dropZone['id'], 'zone_code' => $dropZone['zone_code'], 'name' => $dropZone['name']] : null,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
