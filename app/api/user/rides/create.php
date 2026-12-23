<?php
/**
 * User App: Create / Book Ride API
 * Endpoint: POST /app/api/user/rides/create
 * Body: {"vehicle_type": "bike", "pickup_address": "...", "pickup_lat": 22.57, "pickup_lng": 88.36, "drop_address": "...", "drop_lat": 22.55, "drop_lng": 88.35, "payment_mode": "cash", "promo_code": ""}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rate_limit.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';
require_once __DIR__ . '/../../../../shared/city_helper.php';
require_once __DIR__ . '/../../../../shared/maps_helper.php';
require_once __DIR__ . '/../../../../shared/fare_helper.php';
require_once __DIR__ . '/../../../../shared/offer_helper.php';
require_once __DIR__ . '/../../../../shared/vehicle_helper.php';
require_once __DIR__ . '/../../../../shared/notification_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$auth = authenticate($pdo, 'user');
$userId = (int)$auth['user_id'];
checkRateLimit($pdo, 'user_ride_create', (string)$userId, 10, 60);

$input         = getJsonInput();
$vehicleType   = strtolower(trim((string)($input['vehicle_type'] ?? '')));
$pickupAddress = trim((string)($input['pickup_address'] ?? ''));
$dropAddress   = trim((string)($input['drop_address'] ?? ''));
$pLat          = $input['pickup_lat'] ?? null;
$pLng          = $input['pickup_lng'] ?? null;
$dLat          = $input['drop_lat'] ?? null;
$dLng          = $input['drop_lng'] ?? null;
$paymentMode   = strtolower(trim((string)($input['payment_mode'] ?? 'cash')));
$promoCode     = strtoupper(trim((string)($input['promo_code'] ?? $input['coupon_code'] ?? '')));

if ($vehicleType === '' || $pickupAddress === '' || $dropAddress === '' || !is_numeric($pLat) || !is_numeric($pLng) || !is_numeric($dLat) || !is_numeric($dLng)) {
    sendResponse(false, 'vehicle_type, pickup_address/lat/lng, and drop_address/lat/lng are required.', null, 422);
}
if (!in_array($paymentMode, ['cash', 'wallet', 'upi', 'card'], true)) {
    sendResponse(false, 'payment_mode must be cash, wallet, upi, or card.', null, 422);
}

$pickupLat = (float)$pLat;
$pickupLng = (float)$pLng;
$dropLat   = (float)$dLat;
$dropLng   = (float)$dLng;

try {
    $pendingDue = getUserPendingDue($pdo, $userId);
    if ($pendingDue > 0) {
        $dueText = number_format($pendingDue, 0, '.', '');
        sendResponse(
            false,
            "You have a pending cancellation due of ₹{$dueText}. Please clear your due before booking a new ride.",
            ['pending_due' => $pendingDue, 'requires_due_payment' => true],
            422
        );
    }

    assertVehicleAvailable($pdo, $vehicleType);

    $pickupPincode = $input['pickup_pincode'] ?? $input['pincode'] ?? null;
    if (!isPincodeServiceable($pdo, $pickupPincode)) {
        sendResponse(false, 'Sorry, GoJatra service is currently disabled in this pincode.', null, 422);
    }

    $pickupZone = findContainingZone($pdo, $pickupLat, $pickupLng, true);
    if ($pickupZone === null) {
        sendResponse(false, 'Sorry, GoJatra service is not available at this pickup location yet.', null, 422);
    }
    $pickupCity   = $pickupZone['city'] ?? null;
    $pickupZoneId = isset($pickupZone['id']) ? (int)$pickupZone['id'] : null;

    if (!isVehicleEnabledInCity($pdo, $pickupCity, $vehicleType, $pickupZoneId)) {
        sendResponse(false, 'Selected vehicle type is currently unavailable in this area.', null, 422);
    }

    $dropZone  = findContainingZone($pdo, $dropLat, $dropLng, true);
    $tripScope = $dropZone !== null ? 'local' : 'outstation';

    $rule = resolveFareRule($pdo, $vehicleType, $pickupCity, $pickupZoneId);
    if (!$rule) {
        sendResponse(false, 'Selected vehicle fare rule is not configured.', null, 404);
    }

    $route = getRouteDistanceAndDuration($pdo, $pickupLat, $pickupLng, $dropLat, $dropLng);
    $fare  = calculateDynamicFare($rule, (float)$route['distance_km'], $tripScope);

    $discountAmt = 0.0;
    $appliedOffer = null;
    if ($promoCode !== '') {
        $oStmt = $pdo->prepare('SELECT * FROM offers_promos WHERE code = ? LIMIT 1');
        $oStmt->execute([$promoCode]);
        $offerRow = $oStmt->fetch();
        if (!$offerRow) {
            sendResponse(false, 'Promo code not found.', null, 422);
        }
        $check = checkOfferEligibility($pdo, $offerRow, $userId, 'user', $fare['total_fare'], $vehicleType);
        if (!$check['eligible']) {
            sendResponse(false, $check['reason'] ?? 'Promo code is not valid for this vehicle or fare.', null, 422);
        }
        $discountAmt = $check['discount_amount'];
        $appliedOffer = $offerRow;
    }

    $payableFare = max(0.0, round($fare['total_fare'] - $discountAmt, 2));
    $rideCode    = 'GJ-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    $startOtp    = str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);

    ensureRidesSchema($pdo);
    $hasBookingCode = false;
    try {
        $hasBookingCode = (bool)$pdo->query("SHOW COLUMNS FROM rides LIKE 'booking_code'")->fetch();
    } catch (Throwable $ignored) {
    }

    $pdo->beginTransaction();

    if ($hasBookingCode) {
        $pdo->prepare('
            INSERT INTO rides
            (ride_code, booking_code, user_id, vehicle_type, trip_scope, pickup_address, pickup_lat, pickup_lng,
             drop_address, drop_lat, drop_lng, distance_km, duration_minutes,
             base_fare, distance_fare, gst_amount, discount_amount, promo_code,
             estimated_fare, payment_mode, start_otp, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?, ""), ?, ?, ?, "searching")
        ')->execute([
            $rideCode, $rideCode, $userId, $vehicleType, $tripScope, $pickupAddress, $pickupLat, $pickupLng,
            $dropAddress, $dropLat, $dropLng, $route['distance_km'], $route['duration_minutes'],
            $fare['base_fare'], $fare['distance_fare'], $fare['gst_amount'], $discountAmt,
            $appliedOffer ? $appliedOffer['code'] : '',
            $payableFare, $paymentMode, $startOtp,
        ]);
    } else {
        $pdo->prepare('
            INSERT INTO rides
            (ride_code, user_id, vehicle_type, trip_scope, pickup_address, pickup_lat, pickup_lng,
             drop_address, drop_lat, drop_lng, distance_km, duration_minutes,
             base_fare, distance_fare, gst_amount, discount_amount, promo_code,
             estimated_fare, payment_mode, start_otp, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?, ""), ?, ?, ?, "searching")
        ')->execute([
            $rideCode, $userId, $vehicleType, $tripScope, $pickupAddress, $pickupLat, $pickupLng,
            $dropAddress, $dropLat, $dropLng, $route['distance_km'], $route['duration_minutes'],
            $fare['base_fare'], $fare['distance_fare'], $fare['gst_amount'], $discountAmt,
            $appliedOffer ? $appliedOffer['code'] : '',
            $payableFare, $paymentMode, $startOtp,
        ]);
    }
    $rideId = (int)$pdo->lastInsertId();

    if ($appliedOffer !== null) {
        $pdo->prepare('
            INSERT INTO offer_redemptions (offer_id, user_id, user_role, original_amount, discount_amount, final_amount, reference_id, status)
            VALUES (?, ?, "user", ?, ?, ?, ?, "applied")
        ')->execute([(int)$appliedOffer['id'], $userId, $fare['total_fare'], $discountAmt, $payableFare, $rideCode]);
        $pdo->prepare('UPDATE offers_promos SET used_count = used_count + 1 WHERE id = ?')->execute([(int)$appliedOffer['id']]);
    }

    $pdo->commit();

    sendFcmPushToUser(
        $pdo,
        $userId,
        'user',
        'Ride Booking Confirmed!',
        "Searching for a nearby captain for Ride #{$rideCode}. Start OTP: {$startOtp}",
        ['ride_id' => $rideId, 'ride_code' => $rideCode, 'status' => 'searching']
    );

    sendResponse(true, 'Ride booked! Searching for nearby captains.', [
        'ride_id'          => $rideId,
        'ride_code'        => $rideCode,
        'status'           => 'searching',
        'trip_scope'       => $tripScope,
        'vehicle_type'     => $vehicleType,
        'start_otp'        => $startOtp,
        'distance_km'      => $route['distance_km'],
        'duration_minutes' => $route['duration_minutes'],
        'base_fare'        => $fare['base_fare'],
        'distance_fare'    => $fare['distance_fare'],
        'gst_amount'       => $fare['gst_amount'],
        'discount_amount'  => $discountAmt,
        'estimated_fare'   => $payableFare,
        'payment_mode'     => $paymentMode,
        'pickup_zone'      => $pickupZone['name'],
    ], 201);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
