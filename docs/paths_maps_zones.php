<?php
/**
 * OpenAPI Paths: Service Zones (Admin) & Secure Google Maps Proxy (User App)
 */

return [
    '/admin/api/zones/list' => [
        'get' => [
            'tags' => ['Admin App - Service Zones'],
            'operationId' => 'getAdminZones',
            'summary' => 'Fetch Service Zones (Admin)',
            'description' => 'Returns all drawn service zone polygons with coordinates, bounds, and active counts. Supports `?id=`, `?is_active=1|0`, `?search=`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Zones fetched', ['success' => true, 'message' => 'Service zones fetched successfully.', 'data' => ['summary' => ['total_zones' => 1, 'active_zones' => 1], 'zones' => []]]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/zones/add' => [
        'post' => [
            'tags' => ['Admin App - Service Zones'],
            'operationId' => 'addAdminZone',
            'summary' => 'Create Drawn Service Zone (Admin)',
            'description' => 'Admin draws a polygon (`>= 3` `{lat, lng}` points) to define where GoJatra services operate.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                [
                    'name' => ['type' => 'string'],
                    'city' => ['type' => 'string'],
                    'state' => ['type' => 'string'],
                    'coordinates' => ['type' => 'array', 'items' => ['type' => 'object']],
                    'is_active' => ['type' => 'boolean'],
                ],
                ['name', 'coordinates'],
                [
                    'name' => 'Kolkata Central & Salt Lake',
                    'city' => 'Kolkata',
                    'state' => 'West Bengal',
                    'coordinates' => [
                        ['lat' => 22.62, 'lng' => 88.34],
                        ['lat' => 22.62, 'lng' => 88.49],
                        ['lat' => 22.50, 'lng' => 88.49],
                        ['lat' => 22.50, 'lng' => 88.34],
                    ],
                    'is_active' => true,
                ]
            ),
            'responses' => [
                '201' => $jsonRes('Zone created', ['success' => true, 'message' => 'Service zone created successfully.', 'data' => ['id' => 1, 'zone_code' => 'ZONE-123ABC']]),
                '401' => $err401,
                '422' => $err422,
            ],
        ],
    ],
    '/admin/api/zones/edit' => [
        'put' => [
            'tags' => ['Admin App - Service Zones'],
            'operationId' => 'editAdminZone',
            'summary' => 'Edit Drawn Service Zone (Admin)',
            'description' => 'Updates zone name, city, active state, or drawn polygon `coordinates`. Supports `PUT` or `POST`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['id' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'is_active' => ['type' => 'boolean']],
                ['id'],
                ['id' => 1, 'name' => 'Kolkata Metro Zone', 'is_active' => true]
            ),
            'responses' => [
                '200' => $jsonRes('Zone updated', ['success' => true, 'message' => 'Service zone updated successfully.', 'data' => ['id' => 1]]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/zones/delete' => [
        'delete' => [
            'tags' => ['Admin App - Service Zones'],
            'operationId' => 'deleteAdminZone',
            'summary' => 'Delete Service Zone (Admin)',
            'description' => 'Deletes a service zone by `id`. Supports `DELETE` or `POST`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(['id' => ['type' => 'integer']], ['id'], ['id' => 1]),
            'responses' => [
                '200' => $jsonRes('Zone deleted', ['success' => true, 'message' => 'Service zone deleted successfully.', 'data' => ['id' => 1]]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/zones/check' => [
        'post' => [
            'tags' => ['Admin App - Service Zones'],
            'operationId' => 'checkAdminZonePoint',
            'summary' => 'Test Coordinates Against Active Zones (Admin)',
            'description' => 'Checks whether a `{lat, lng}` coordinate falls inside any active drawn polygon.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(['lat' => ['type' => 'number'], 'lng' => ['type' => 'number']], ['lat', 'lng'], ['lat' => 22.5726, 'lng' => 88.3639]),
            'responses' => [
                '200' => $jsonRes('Point checked', ['success' => true, 'message' => 'Location is inside an active service zone.', 'data' => ['service_available' => true]]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/user/maps/zones' => [
        'get' => [
            'tags' => ['User App - Maps & Zones'],
            'operationId' => 'getUserActiveZones',
            'summary' => 'Fetch Active Service Zones',
            'description' => 'Returns active service zone polygons configured by Admin.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Zones fetched', ['success' => true, 'message' => 'Active service zones fetched.', 'data' => ['zones_count' => 1, 'zones' => []]]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/user/maps/check_zone' => [
        'post' => [
            'tags' => ['User App - Maps & Zones'],
            'operationId' => 'checkUserZone',
            'summary' => 'Verify Pickup & Drop in Service Zone',
            'description' => 'Checks whether pickup is inside an active zone (`service_available: true`). If drop is inside a zone -> `trip_scope: "local"`; if drop is outside all zones -> `trip_scope: "outstation"`. Rate limited (40/min).',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['pickup_lat' => ['type' => 'number'], 'pickup_lng' => ['type' => 'number'], 'drop_lat' => ['type' => 'number'], 'drop_lng' => ['type' => 'number']],
                ['pickup_lat', 'pickup_lng'],
                ['pickup_lat' => 22.5726, 'pickup_lng' => 88.3639, 'drop_lat' => 22.5535, 'drop_lng' => 88.3523]
            ),
            'responses' => [
                '200' => $jsonRes('Zone checked', ['success' => true, 'message' => 'Service is available in your selected area.', 'data' => ['service_available' => true]]),
                '401' => $err401,
                '429' => $err429,
            ],
        ],
    ],
    '/app/api/user/maps/places_autocomplete' => [
        'get' => [
            'tags' => ['User App - Maps & Zones'],
            'operationId' => 'userMapsPlacesAutocomplete',
            'summary' => 'Google Places Search Autocomplete (Secure Proxy)',
            'description' => 'JWT + 429 rate-limited (30/min) + cached proxy to Google Places Autocomplete (`?input=...&lat=...&lng=...&sessiontoken=...`). Server keeps API key secret.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Predictions fetched', ['success' => true, 'message' => 'Places fetched successfully.', 'data' => ['predictions' => [], 'cached' => false]]),
                '401' => $err401,
                '429' => $err429,
            ],
        ],
    ],
    '/app/api/user/maps/place_details' => [
        'get' => [
            'tags' => ['User App - Maps & Zones'],
            'operationId' => 'userMapsPlaceDetails',
            'summary' => 'Google Place Details + Zone Check (Secure Proxy)',
            'description' => 'Resolves `place_id` to coordinates + formatted address and checks `in_service_zone`. Rate limited (20/min) + 24h cached.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Place resolved', ['success' => true, 'message' => 'Place details fetched successfully.', 'data' => ['place_id' => 'ChIJ...', 'lat' => 22.5726, 'lng' => 88.3639, 'in_service_zone' => true]]),
                '401' => $err401,
                '429' => $err429,
            ],
        ],
    ],
    '/app/api/user/maps/geocode' => [
        'get' => [
            'tags' => ['User App - Maps & Zones'],
            'operationId' => 'userMapsGeocode',
            'summary' => 'Google Reverse / Forward Geocode + Zone Check',
            'description' => 'Resolves `?lat=...&lng=...` or `?address=...` via Google Geocoding API (cached + 25/min rate limited) and checks `in_service_zone`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Geocode resolved', ['success' => true, 'message' => 'Geocode resolved successfully.', 'data' => ['formatted_address' => '...', 'lat' => 22.5726, 'lng' => 88.3639, 'in_service_zone' => true]]),
                '401' => $err401,
                '429' => $err429,
            ],
        ],
    ],
    '/app/api/user/maps/directions' => [
        'post' => [
            'tags' => ['User App - Maps & Zones'],
            'operationId' => 'userMapsDirections',
            'summary' => 'Google Route Directions + Polyline + Zone Gate',
            'description' => 'Verifies pickup is inside an active zone (drop outside zone returns `trip_scope: "outstation"`), then fetches driving distance, duration, encoded polyline, and decoded `{lat, lng}` route points.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['pickup_lat' => ['type' => 'number'], 'pickup_lng' => ['type' => 'number'], 'drop_lat' => ['type' => 'number'], 'drop_lng' => ['type' => 'number']],
                ['pickup_lat', 'pickup_lng', 'drop_lat', 'drop_lng'],
                ['pickup_lat' => 22.5726, 'pickup_lng' => 88.3639, 'drop_lat' => 22.5535, 'drop_lng' => 88.3523]
            ),
            'responses' => [
                '200' => $jsonRes('Route calculated', ['success' => true, 'message' => 'Route calculated successfully.', 'data' => ['distance_km' => 4.2, 'duration_minutes' => 14, 'polyline' => '...', 'points' => []]]),
                '401' => $err401,
                '422' => $err422,
                '429' => $err429,
            ],
        ],
    ],
];
