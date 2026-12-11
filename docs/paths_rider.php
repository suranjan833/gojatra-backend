<?php
/**
 * OpenAPI Paths: Rider / Partner App
 */

return [
    '/app/api/vehicles/list' => [
        'get' => [
            'tags' => ['Rider App - Onboarding'],
            'operationId' => 'getAppVehicleCategories',
            'summary' => '0. Fetch Dynamic Vehicle Categories (Public)',
            'description' => 'Returns active vehicle categories (`Go Bike`, `Go Auto`, `Go Cab`, `Go Parcel`, etc.) with `description` and `is_coming_soon`. Optional `?exclude_coming_soon=1`.',
            'responses' => [
                '200' => $jsonRes('Categories fetched', ['success' => true, 'message' => 'Vehicle categories fetched successfully.', 'data' => [['id' => 1, 'name' => 'Go Bike', 'slug' => 'bike', 'description' => 'Quick 2-wheeler rides', 'is_coming_soon' => false]]]),
            ],
        ],
    ],
    '/app/api/rider/auth/check_rider' => [
        'post' => [
            'tags' => ['Rider App - Onboarding'],
            'operationId' => 'checkRiderByPhone',
            'summary' => '1. Check Rider & Send Dev OTP',
            'description' => 'Checks whether the rider phone exists (`is_registered`) and sends a 4-digit Dev OTP. If mid-registration, also returns `progress` (`next_step`, `missing_items`, `completion_percent`).',
            'requestBody' => $jsonBody(['phone' => ['type' => 'string']], ['phone'], ['phone' => '8334001120']),
            'responses' => [
                '200' => $jsonRes('Dev OTP sent', ['success' => true, 'message' => 'New rider. Verify OTP to start registration.', 'data' => ['is_registered' => false, 'phone' => '8334001120', 'otp' => '4829']]),
                '429' => $err429,
            ],
        ],
    ],
    '/app/api/rider/auth/verify_otp' => [
        'post' => [
            'tags' => ['Rider App - Onboarding'],
            'operationId' => 'verifyRiderOtp',
            'summary' => '2. Verify Rider OTP (Issue JWT & Resume Step)',
            'description' => 'Verifies the Dev OTP, creates base rider account if new, issues a `rider` JWT token, and returns `progress.next_step` (`signup` | `kyc_submission` | `pending_approval` | `dashboard` | `rejected` | `blocked`).',
            'requestBody' => $jsonBody(['phone' => ['type' => 'string'], 'otp' => ['type' => 'string']], ['phone', 'otp'], ['phone' => '8334001120', 'otp' => '4829']),
            'responses' => [
                '200' => $jsonRes('OTP verified & JWT issued', ['success' => true, 'message' => 'OTP verified successfully.', 'data' => ['token' => 'eyJ...', 'progress' => ['next_step' => 'signup', 'completion_percent' => 0]]]),
                '400' => $jsonRes('Invalid OTP', ['success' => false, 'message' => 'Invalid or expired OTP. Please try again.', 'data' => null]),
                '429' => $err429,
            ],
        ],
    ],
    '/app/api/rider/auth/register_profile' => [
        'post' => [
            'tags' => ['Rider App - Onboarding'],
            'operationId' => 'registerRiderProfile',
            'summary' => '3. Save Rider Profile & Vehicle Details',
            'description' => 'Saves `full_name`, `dob`, `emergency_contact`, `vehicle_type` (`bike|auto|cab|parcel`), and `vehicle_number`. Moves `next_step` to `kyc_submission`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                [
                    'full_name' => ['type' => 'string'],
                    'dob' => ['type' => 'string'],
                    'emergency_contact' => ['type' => 'string'],
                    'vehicle_type' => ['type' => 'string'],
                    'vehicle_number' => ['type' => 'string'],
                ],
                ['full_name', 'vehicle_type', 'vehicle_number'],
                ['full_name' => 'Subhashish Das', 'dob' => '15/08/1996', 'emergency_contact' => '9831098765', 'vehicle_type' => 'bike', 'vehicle_number' => 'WB 02 AJ 4492']
            ),
            'responses' => [
                '200' => $jsonRes('Profile saved', ['success' => true, 'message' => 'Rider profile saved. Please upload your KYC documents and selfie.', 'data' => ['progress' => ['next_step' => 'kyc_submission', 'completion_percent' => 17]]]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/rider/kyc/upload' => [
        'post' => [
            'tags' => ['Rider App - KYC'],
            'operationId' => 'uploadRiderKycDoc',
            'summary' => '4. Upload Selfie or Document (Incremental)',
            'description' => 'Uploads one item at a time (`selfie`, `dl`, `rc`, `id_proof`, `insurance`, or `other`). Supports `multipart/form-data` (`file`) or JSON (`file_url`) for testing. Saves immediately so closing the app never loses progress.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['type' => ['type' => 'string'], 'doc_number' => ['type' => 'string'], 'file_url' => ['type' => 'string']],
                ['type', 'file_url'],
                ['type' => 'dl', 'doc_number' => 'DL-WB-2018-0094821', 'file_url' => 'uploads/riders/demo/dl.jpg']
            ),
            'responses' => [
                '200' => $jsonRes('Document uploaded', ['success' => true, 'message' => 'Driving Licence uploaded successfully.', 'data' => ['doc_type' => 'dl', 'progress' => ['completion_percent' => 50, 'missing_items' => ['rc', 'id_proof', 'insurance']]]]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/rider/kyc/status' => [
        'get' => [
            'tags' => ['Rider App - KYC'],
            'operationId' => 'getRiderKycStatus',
            'summary' => '5. Check Registration & KYC Progress (Resume Flow)',
            'description' => 'Returns how much the rider has submitted (`completion_percent`, `has_profile`, `has_selfie`, `required_docs`, `missing_items`, `submitted_docs`, `next_step`). Accepts Bearer token or `?phone=8334001120`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Progress fetched', ['success' => true, 'message' => 'Rider registration progress fetched.', 'data' => ['next_step' => 'kyc_submission', 'completion_percent' => 50, 'missing_items' => ['rc', 'id_proof', 'insurance']]]),
            ],
        ],
    ],
    '/app/api/rider/kyc/submit' => [
        'post' => [
            'tags' => ['Rider App - KYC'],
            'operationId' => 'submitRiderKyc',
            'summary' => '6. Final Submit KYC for Admin Review',
            'description' => 'Verifies that profile, selfie, and all 4 required documents (`dl`, `rc`, `id_proof`, `insurance`) are uploaded and marks `kyc_status = pending_approval`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('KYC submitted', ['success' => true, 'message' => 'KYC submitted successfully. Your application is now under admin review.', 'data' => ['progress' => ['kyc_status' => 'pending_approval']]]),
                '422' => $jsonRes('Missing items', ['success' => false, 'message' => 'Please complete all required steps and documents before submitting.', 'data' => ['missing_items' => ['insurance']]]),
            ],
        ],
    ],
    '/app/api/rider/dashboard/home' => [
        'get' => [
            'tags' => ['Rider App - Dashboard'],
            'operationId' => 'getRiderDashboard',
            'summary' => 'Get Rider Live Dashboard',
            'description' => 'Returns real-time rider profile, KYC approval status, today earnings, completed trips, rating, wallet balance, and `kyc_progress`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Dashboard loaded', ['success' => true, 'message' => 'Rider dashboard loaded.', 'data' => ['profile' => ['kyc_status' => 'approved', 'is_online' => false], 'stats' => ['today_earnings' => 0.0, 'today_trips' => 0, 'wallet_balance' => 0.0, 'rating' => 5.0]]]),
                '401' => $err401,
            ],
        ],
        'post' => [
            'tags' => ['Rider App - Dashboard'],
            'operationId' => 'toggleRiderDuty',
            'summary' => 'Toggle Rider Online / Offline Duty',
            'description' => 'Toggles `is_online` (`true`/`false`). Blocked if rider KYC is not approved or account is suspended.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(['is_online' => ['type' => 'boolean']], ['is_online'], ['is_online' => true]),
            'responses' => [
                '200' => $jsonRes('Duty updated', ['success' => true, 'message' => 'You are now ONLINE.', 'data' => ['is_online' => true]]),
                '403' => $jsonRes('Not approved or blocked', ['success' => false, 'message' => 'You cannot go online until admin approves your KYC.', 'data' => ['kyc_status' => 'pending_approval']]),
            ],
        ],
    ],
    '/app/api/rider/dashboard/duty' => [
        'get' => [
            'tags' => ['Rider App - Dashboard'],
            'operationId' => 'getRiderDutyStatus',
            'summary' => 'Get Rider Duty On/Off Status',
            'description' => 'Returns current `is_online`, `kyc_status`, and coordinates.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Duty status fetched', ['success' => true, 'message' => 'Duty status fetched.', 'data' => ['is_online' => false, 'kyc_status' => 'approved']]),
                '401' => $err401,
            ],
        ],
        'post' => [
            'tags' => ['Rider App - Dashboard'],
            'operationId' => 'setRiderDutyOnOff',
            'summary' => 'Rider Duty On / Off',
            'description' => 'Turns rider duty ON or OFF (`is_online`: `true|false`), with optional `reason` (when going offline) and `lat`/`lng`. Requires approved KYC.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['is_online' => ['type' => 'boolean'], 'reason' => ['type' => 'string'], 'lat' => ['type' => 'number'], 'lng' => ['type' => 'number']],
                ['is_online'],
                ['is_online' => true, 'lat' => 22.5726, 'lng' => 88.3639]
            ),
            'responses' => [
                '200' => $jsonRes('Duty updated', ['success' => true, 'message' => 'Duty turned ON. You are now ONLINE.', 'data' => ['is_online' => true, 'offline_reason' => null, 'has_active_subscription' => true]]),
                '403' => $jsonRes('KYC not approved or blocked', ['success' => false, 'message' => 'You cannot go online until admin approves your KYC.', 'data' => ['kyc_status' => 'pending_approval']]),
            ],
        ],
    ],
];
