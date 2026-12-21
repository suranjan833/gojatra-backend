<?php
/**
 * OpenAPI 3.0.3 Specification Entrypoint for Scalar API Reference
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$err401 = [
    'description' => 'Unauthorized — Missing, invalid, or revoked JWT token',
    'content' => ['application/json' => ['example' => [
        'success' => false,
        'message' => 'Invalid, expired or revoked token.',
        'data' => null,
        'timestamp' => '2026-12-07T15:20:00+05:30',
    ]]],
];

$err422 = [
    'description' => 'Validation Failed',
    'content' => ['application/json' => ['example' => [
        'success' => false,
        'message' => 'Validation failed.',
        'data' => null,
        'errors' => ['phone' => ['The phone field is required.']],
        'timestamp' => '2026-12-07T15:20:00+05:30',
    ]]],
];

$err429 = [
    'description' => 'Too Many Requests — Rate limit exceeded',
    'content' => ['application/json' => ['example' => [
        'success' => false,
        'message' => 'Too many requests. Please wait 45 seconds.',
        'data' => ['retry_after_seconds' => 45],
        'timestamp' => '2026-12-07T15:20:00+05:30',
    ]]],
];

$jsonBody = fn(array $props, array $required, array $example) => [
    'required' => true,
    'content' => ['application/json' => [
        'schema' => ['type' => 'object', 'required' => $required, 'properties' => $props],
        'example' => $example,
    ]],
];

$jsonRes = fn(string $desc, array $example) => [
    'description' => $desc,
    'content' => ['application/json' => ['example' => $example]],
];

$intro = <<<MD
## Introduction

Welcome to the **GoJatra Ride-Hailing Backend API** documentation. This REST API powers the **Customer App**, **Rider/Captain App**, and **Admin Panel** using Core PHP and MySQL.

### Customer Onboarding Flow
1. **`POST /app/api/user/auth/check_user`** — Enter phone number. Returns `is_registered` (`true`/`false`) + a 4-digit Dev OTP.
2. **Existing User (`is_registered: true`)** — Call **`POST /app/api/user/auth/verify_otp`** to receive a JWT token and enter the Home screen.
3. **New User (`is_registered: false`)** — Call **`POST /app/api/user/auth/register`** with `name`, `email`, `phone`, and `otp` to verify phone, create wallet, and receive a JWT token.

### Authentication (JWT Bearer)
Protected endpoints require the `Authorization` header:
```
Authorization: Bearer <your_jwt_token>
```

### Rate Limiting (`429 Too Many Requests`)
| Endpoint | Limit | Window |
|---|---|---|
| `check_user` | 5 requests | 60 seconds |
| `resend_otp` | 3 requests | 120 seconds |
| `verify_otp` | 5 attempts | 300 seconds |
| `register` | 5 attempts | 600 seconds |

### Standard JSON Response Envelope
```json
{
  "success": true,
  "message": "Action message",
  "data": {},
  "timestamp": "2026-12-07T15:20:00+05:30"
}
```
MD;

$userPaths         = require __DIR__ . '/paths_user.php';
$riderPaths        = require __DIR__ . '/paths_rider.php';
$adminPaths        = require __DIR__ . '/paths_admin.php';
$adminManagePaths  = require __DIR__ . '/paths_admin_manage.php';
$subscriptionPaths = require __DIR__ . '/paths_subscriptions.php';
$offerPaths        = require __DIR__ . '/paths_offers.php';
$mapsZonePaths     = require __DIR__ . '/paths_maps_zones.php';
$faresRidesPaths   = require __DIR__ . '/paths_fares_rides.php';

$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$isLocal = str_contains($host, 'localhost') || str_contains($host, '127.0.0.1');
$servers = $isLocal
    ? [
        ['url' => 'http://localhost/gojatra/back-end', 'description' => 'Local XAMPP Server'],
        ['url' => 'https://api.gojatra.in', 'description' => 'API Production Server'],
        ['url' => 'https://admin.gojatra.in', 'description' => 'Admin Subdomain Server'],
        ['url' => 'https://gojatra.in', 'description' => 'Main Domain Server'],
    ]
    : [
        ['url' => 'https://' . $host, 'description' => 'Current Server'],
        ['url' => 'https://api.gojatra.in', 'description' => 'API Production Server'],
        ['url' => 'https://admin.gojatra.in', 'description' => 'Admin Subdomain Server'],
        ['url' => 'https://gojatra.in', 'description' => 'Main Domain Server'],
        ['url' => 'http://localhost/gojatra/back-end', 'description' => 'Local XAMPP Server'],
    ];

$spec = [
    'openapi' => '3.0.3',
    'info' => [
        'title' => 'GoJatra Ride-Hailing API',
        'version' => '1.0.0',
        'description' => $intro,
    ],
    'servers' => $servers,
    'tags' => [
        ['name' => 'User App - Onboarding', 'description' => 'Phone check, Dev OTP generation/verification, and customer registration'],
        ['name' => 'User App - Auth & Session', 'description' => 'Password login, JWT token refresh, and token revocation'],
        ['name' => 'User App - Profile', 'description' => 'Customer profile, emergency contact, wallet balance, and saved places'],
        ['name' => 'User App - Terms', 'description' => 'Fetch active Terms & Conditions for the mobile app'],
        ['name' => 'User App - Offers', 'description' => 'Fetch active offers/promos and avail discounts by price'],
        ['name' => 'User App - Maps & Zones', 'description' => 'Secure Google Places search, reverse geocode, directions, and service zone validation'],
        ['name' => 'User App - Rides & Booking', 'description' => 'Dynamic fare estimation (Admin rules + GST), ride booking, live status, and cancel'],
        ['name' => 'Rider App - Onboarding', 'description' => 'Rider phone check, OTP verification, and profile/vehicle setup'],
        ['name' => 'Rider App - KYC', 'description' => 'Incremental selfie/document upload, progress resume, and final submit'],
        ['name' => 'Rider App - Dashboard', 'description' => 'Real-time rider stats, KYC status, and online/offline toggle'],
        ['name' => 'Rider App - Subscriptions', 'description' => 'Browse, purchase, and check active rider subscriptions'],
        ['name' => 'Rider App - Offers', 'description' => 'Fetch active rider offers/promos and avail discounts by price'],
        ['name' => 'Rider App - Rides', 'description' => 'Fetch nearby ride requests, accept rides, verify OTP, and complete trips'],
        ['name' => 'Admin App - Auth', 'description' => 'Administrator login and profile management'],
        ['name' => 'Admin App - Onboarding', 'description' => 'Create, edit, delete, and list User App onboarding screens'],
        ['name' => 'Admin App - Terms', 'description' => 'Add and fetch Terms & Conditions from the admin panel'],
        ['name' => 'Admin App - Users', 'description' => 'Fetch all customer users with wallet, ride counts, and saved addresses'],
        ['name' => 'Admin App - Riders', 'description' => 'Fetch riders with documents and approve, reject with reason, or block'],
        ['name' => 'Admin App - Vehicles', 'description' => 'Add, edit, delete vehicle categories, fare rates, and coming soon status'],
        ['name' => 'Admin App - Subscriptions', 'description' => 'Create, edit, delete subscription plans and view rider subscribers'],
        ['name' => 'Admin App - Offers', 'description' => 'Create, edit, delete offers/promos for user and rider and view redemptions'],
        ['name' => 'Admin App - Service Zones', 'description' => 'Draw, manage, and test polygon service zones with lat/lng coordinates'],
        ['name' => 'Admin App - Dynamic Fares & Rides', 'description' => 'Configure dynamic vehicle base fare, time-slot per-km rates, GST%, and monitor bookings'],
    ],
    'components' => [
        'securitySchemes' => [
            'BearerAuth' => ['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'JWT'],
        ],
    ],
    'paths' => array_merge($userPaths, $riderPaths, $adminPaths, $adminManagePaths, $subscriptionPaths, $offerPaths, $mapsZonePaths, $faresRidesPaths),
];

echo json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
