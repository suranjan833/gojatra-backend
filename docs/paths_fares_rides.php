<?php
/**
 * OpenAPI Paths: Dynamic Admin Fares & Connected Ride Booking Flow (Admin, User, Rider)
 */

return [
    '/admin/api/fares/list' => [
        'get' => [
            'tags' => ['Admin App - Dynamic Fares & Rides'],
            'operationId' => 'getAdminFareRules',
            'summary' => 'Fetch Dynamic Fare Rules (Admin)',
            'description' => 'Returns all vehicle tariff rules (`base_fare` for first 3 km, `morning_rate_per_km`, `afternoon_rate_per_km`, `evening_rate_per_km`, `night_rate_per_km`, `outstation_rate_per_km`, `gst_percent`).',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Fare rules fetched', ['success' => true, 'message' => 'Fare tariff rules fetched successfully.', 'data' => ['fare_rules' => []]]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/fares/save' => [
        'post' => [
            'tags' => ['Admin App - Dynamic Fares & Rides'],
            'operationId' => 'saveAdminFareRule',
            'summary' => 'Create / Update Fare Tariff Rule (Admin)',
            'description' => 'Admin dynamically updates base fare, time-slot per-km rates, outstation rate, and GST% for any vehicle category.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                [
                    'vehicle_type' => ['type' => 'string'],
                    'base_fare' => ['type' => 'number'],
                    'base_distance_km' => ['type' => 'number'],
                    'morning_rate_per_km' => ['type' => 'number'],
                    'afternoon_rate_per_km' => ['type' => 'number'],
                    'evening_rate_per_km' => ['type' => 'number'],
                    'night_rate_per_km' => ['type' => 'number'],
                    'outstation_rate_per_km' => ['type' => 'number'],
                    'gst_percent' => ['type' => 'number'],
                    'is_active' => ['type' => 'boolean'],
                ],
                ['vehicle_type', 'base_fare', 'morning_rate_per_km', 'afternoon_rate_per_km', 'evening_rate_per_km', 'night_rate_per_km'],
                ['vehicle_type' => 'bike', 'base_fare' => 39, 'base_distance_km' => 3, 'morning_rate_per_km' => 13, 'afternoon_rate_per_km' => 11, 'evening_rate_per_km' => 13, 'night_rate_per_km' => 15, 'outstation_rate_per_km' => 15, 'gst_percent' => 5, 'is_active' => true]
            ),
            'responses' => [
                '200' => $jsonRes('Fare rule saved', ['success' => true, 'message' => 'Fare tariff rule saved successfully.', 'data' => ['vehicle_type' => 'bike', 'base_fare' => 39]]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/rides/list' => [
        'get' => [
            'tags' => ['Admin App - Dynamic Fares & Rides'],
            'operationId' => 'getAdminRidesList',
            'summary' => 'Fetch All Ride Bookings (Admin)',
            'description' => 'Returns ride bookings with user, assigned captain, `trip_scope` (`local|outstation`), and fare breakdown. Supports `?status=`, `?trip_scope=`, `?vehicle_type=`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Rides fetched', ['success' => true, 'message' => 'Rides fetched successfully.', 'data' => ['rides' => []]]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/user/rides/estimate' => [
        'post' => [
            'tags' => ['User App - Rides & Booking'],
            'operationId' => 'estimateUserRideFare',
            'summary' => 'Get Dynamic Fare Estimate (User)',
            'description' => 'Checks pickup zone (`local` vs `outstation`), calculates route distance, applies Admin time-slot tariff rules + 5% GST + optional `promo_code`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['pickup_lat' => ['type' => 'number'], 'pickup_lng' => ['type' => 'number'], 'drop_lat' => ['type' => 'number'], 'drop_lng' => ['type' => 'number'], 'promo_code' => ['type' => 'string']],
                ['pickup_lat', 'pickup_lng', 'drop_lat', 'drop_lng'],
                ['pickup_lat' => 22.5726, 'pickup_lng' => 88.3639, 'drop_lat' => 22.5535, 'drop_lng' => 88.3523, 'promo_code' => 'FIRST75']
            ),
            'responses' => [
                '200' => $jsonRes('Estimate calculated', ['success' => true, 'message' => 'Fare estimate calculated successfully.', 'data' => ['trip_scope' => 'local', 'vehicles' => []]]),
                '401' => $err401,
                '422' => $err422,
            ],
        ],
    ],
    '/app/api/user/rides/create' => [
        'post' => [
            'tags' => ['User App - Rides & Booking'],
            'operationId' => 'createUserRideBooking',
            'summary' => 'Book / Create Ride (User)',
            'description' => 'Creates a live ride request using Admin dynamic fares, applies promo code if valid, and generates a 4-digit `start_otp`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['vehicle_type' => ['type' => 'string'], 'pickup_address' => ['type' => 'string'], 'pickup_lat' => ['type' => 'number'], 'pickup_lng' => ['type' => 'number'], 'drop_address' => ['type' => 'string'], 'drop_lat' => ['type' => 'number'], 'drop_lng' => ['type' => 'number'], 'payment_mode' => ['type' => 'string'], 'promo_code' => ['type' => 'string']],
                ['vehicle_type', 'pickup_address', 'pickup_lat', 'pickup_lng', 'drop_address', 'drop_lat', 'drop_lng'],
                ['vehicle_type' => 'bike', 'pickup_address' => 'Salt Lake Sector V', 'pickup_lat' => 22.5726, 'pickup_lng' => 88.3639, 'drop_address' => 'Park Street', 'drop_lat' => 22.5535, 'drop_lng' => 88.3523, 'payment_mode' => 'cash']
            ),
            'responses' => [
                '201' => $jsonRes('Ride created', ['success' => true, 'message' => 'Ride booked! Searching for nearby captains.', 'data' => ['ride_id' => 1, 'ride_code' => 'GJ-1234ABCD', 'status' => 'searching', 'start_otp' => '4829']]),
                '401' => $err401,
                '422' => $err422,
            ],
        ],
    ],
    '/app/api/user/rides/status' => [
        'get' => [
            'tags' => ['User App - Rides & Booking'],
            'operationId' => 'getUserRideStatus',
            'summary' => 'Poll Live Ride Status (User)',
            'description' => 'Returns live ride status, `start_otp`, and assigned captain details (`?ride_id=1` or omits for latest ride).',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Ride status', ['success' => true, 'message' => 'Ride status fetched.', 'data' => ['ride_id' => 1, 'status' => 'accepted']]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/user/rides/cancel' => [
        'post' => [
            'tags' => ['User App - Rides & Booking'],
            'operationId' => 'cancelUserRide',
            'summary' => 'Cancel Ride (User)',
            'description' => 'Cancels a searching/accepted/arrived ride with `reason`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(['ride_id' => ['type' => 'integer'], 'reason' => ['type' => 'string']], ['ride_id'], ['ride_id' => 1, 'reason' => 'Changed my mind']),
            'responses' => [
                '200' => $jsonRes('Ride cancelled', ['success' => true, 'message' => 'Ride cancelled successfully.', 'data' => ['ride_id' => 1, 'status' => 'cancelled']]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/rider/rides/nearby' => [
        'get' => [
            'tags' => ['Rider App - Rides'],
            'operationId' => 'getRiderNearbyRides',
            'summary' => 'Fetch Nearby Searching Rides (Rider)',
            'description' => 'Online & KYC-approved rider fetches searching ride requests matching their vehicle type.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Nearby rides', ['success' => true, 'message' => 'Nearby ride requests fetched.', 'data' => ['is_online' => true, 'rides' => []]]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/rider/rides/accept' => [
        'post' => [
            'tags' => ['Rider App - Rides'],
            'operationId' => 'acceptRiderRide',
            'summary' => 'Accept Ride Request (Rider)',
            'description' => 'Atomically assigns a searching ride to the authenticated online rider.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(['ride_id' => ['type' => 'integer']], ['ride_id'], ['ride_id' => 1]),
            'responses' => [
                '200' => $jsonRes('Ride accepted', ['success' => true, 'message' => 'Ride accepted successfully.', 'data' => ['ride_id' => 1, 'status' => 'accepted']]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/rider/rides/update_status' => [
        'post' => [
            'tags' => ['Rider App - Rides'],
            'operationId' => 'updateRiderRideStatus',
            'summary' => 'Update Ride Status & Verify OTP (Rider)',
            'description' => 'Rider marks `arrived`, `in_progress` (requires 4-digit `otp`), `completed` (records fare & earnings), or `cancelled`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(['ride_id' => ['type' => 'integer'], 'status' => ['type' => 'string'], 'otp' => ['type' => 'string']], ['ride_id', 'status'], ['ride_id' => 1, 'status' => 'in_progress', 'otp' => '4829']),
            'responses' => [
                '200' => $jsonRes('Status updated', ['success' => true, 'message' => 'Ride status updated.', 'data' => ['ride_id' => 1, 'status' => 'in_progress']]),
                '401' => $err401,
            ],
        ],
    ],
];
