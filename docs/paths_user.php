<?php
/**
 * OpenAPI Paths: User App (Customer / Passenger)
 */

return [
    '/app/api/user/onboarding/list' => [
        'get' => [
            'tags' => ['User App - Onboarding'],
            'operationId' => 'getUserOnboardingScreens',
            'summary' => 'Fetch Onboarding Screens (User App)',
            'description' => 'Fetches active onboarding slides (`image`, `image_url`, `title`, `description`, `sort_order`) for the User App (public, no token required).',
            'responses' => [
                '200' => $jsonRes('Onboarding screens fetched', [
                    'success' => true,
                    'message' => 'Onboarding screens fetched successfully.',
                    'data' => [
                        [
                            'id' => 1,
                            'title' => 'Move through the city, effortlessly.',
                            'description' => 'Quick bike rides with verified captains and upfront fares.',
                            'image' => 'uploads/onboarding/onb_1797519058_a1b2c3d4.png',
                            'image_url' => 'https://api.gojatra.in/uploads/onboarding/onb_1797519058_a1b2c3d4.png',
                            'sort_order' => 1,
                            'is_active' => true,
                        ],
                    ],
                ]),
            ],
        ],
    ],
    '/app/api/user/auth/check_user' => [
        'post' => [
            'tags' => ['User App - Onboarding'],
            'operationId' => 'checkUserByPhone',
            'summary' => 'Check User & Send Dev OTP',
            'description' => 'Checks whether the phone number is already registered (`is_registered: true/false`) and generates a random 4-digit Dev OTP valid for 10 minutes. Rate limited to 5 requests per 60 seconds.',
            'requestBody' => $jsonBody(
                ['phone' => ['type' => 'string', 'example' => '9876543210']],
                ['phone'],
                ['phone' => '9876543210']
            ),
            'responses' => [
                '200' => $jsonRes('Phone checked & Dev OTP generated', [
                    'success' => true,
                    'message' => 'User not registered. Please redirect to registration page.',
                    'data' => ['is_registered' => false, 'phone' => '9876543210', 'otp' => '4829'],
                    'timestamp' => '2026-12-07T15:20:00+05:30',
                ]),
                '422' => $err422,
                '429' => $err429,
            ],
        ],
    ],
    '/app/api/user/auth/resend_otp' => [
        'post' => [
            'tags' => ['User App - Onboarding'],
            'operationId' => 'resendUserOtp',
            'summary' => 'Resend Dev OTP',
            'description' => 'Invalidates previous unverified OTPs and generates a fresh 4-digit Dev OTP. Rate limited to 3 requests per 120 seconds.',
            'requestBody' => $jsonBody(
                ['phone' => ['type' => 'string', 'example' => '9876543210']],
                ['phone'],
                ['phone' => '9876543210']
            ),
            'responses' => [
                '200' => $jsonRes('Fresh OTP sent', [
                    'success' => true,
                    'message' => 'A fresh OTP has been sent.',
                    'data' => ['phone' => '9876543210', 'otp' => '9173'],
                    'timestamp' => '2026-12-07T15:20:00+05:30',
                ]),
                '422' => $err422,
                '429' => $err429,
            ],
        ],
    ],
    '/app/api/user/auth/verify_otp' => [
        'post' => [
            'tags' => ['User App - Onboarding'],
            'operationId' => 'verifyUserOtp',
            'summary' => 'Verify OTP (Login to Home)',
            'description' => 'Verifies the 4-digit OTP. Existing users receive a JWT token immediately to proceed to the Home screen; new users receive `phone_verified: true` to proceed to Registration. Rate limited to 5 attempts per 300 seconds.',
            'requestBody' => $jsonBody(
                ['phone' => ['type' => 'string'], 'otp' => ['type' => 'string']],
                ['phone', 'otp'],
                ['phone' => '9876543210', 'otp' => '4829']
            ),
            'responses' => [
                '200' => $jsonRes('OTP verified & JWT issued', [
                    'success' => true,
                    'message' => 'OTP verified. Welcome back!',
                    'data' => [
                        'is_registered' => true,
                        'user' => ['id' => 1, 'name' => 'Rahul Sharma', 'email' => 'rahul@example.com', 'phone' => '9876543210', 'role' => 'user', 'wallet_balance' => 0.0],
                        'token' => 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...',
                    ],
                    'timestamp' => '2026-12-07T15:20:00+05:30',
                ]),
                '400' => $jsonRes('Invalid or expired OTP', ['success' => false, 'message' => 'Invalid or expired OTP. Please try again.', 'data' => null]),
                '429' => $err429,
            ],
        ],
    ],
    '/app/api/user/auth/register' => [
        'post' => [
            'tags' => ['User App - Onboarding'],
            'operationId' => 'registerUser',
            'summary' => 'Register User (with OTP Verification)',
            'description' => 'Verifies the OTP for the phone number, creates the user account, initializes a `0.00` wallet inside a MySQL transaction, and returns a JWT token. Rate limited to 5 attempts per 600 seconds.',
            'requestBody' => $jsonBody(
                [
                    'name' => ['type' => 'string'],
                    'email' => ['type' => 'string', 'format' => 'email'],
                    'phone' => ['type' => 'string'],
                    'otp' => ['type' => 'string'],
                    'emergency_contact' => ['type' => 'string'],
                ],
                ['name', 'email', 'phone', 'otp'],
                ['name' => 'Rahul Sharma', 'email' => 'rahul.sharma@example.com', 'phone' => '9876543210', 'otp' => '4829', 'emergency_contact' => '9876543299']
            ),
            'responses' => [
                '201' => $jsonRes('User registered & JWT issued', [
                    'success' => true,
                    'message' => 'Registration successful. Phone number verified!',
                    'data' => [
                        'is_registered' => true,
                        'user' => ['id' => 1, 'name' => 'Rahul Sharma', 'email' => 'rahul.sharma@example.com', 'phone' => '9876543210', 'role' => 'user', 'status' => 'active', 'wallet_balance' => 0.0],
                        'token' => 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...',
                    ],
                    'timestamp' => '2026-12-07T15:20:00+05:30',
                ]),
                '400' => $jsonRes('Invalid or expired OTP', ['success' => false, 'message' => 'Invalid or expired OTP. Please verify your phone number.', 'data' => null]),
                '409' => $jsonRes('Phone or email already exists', ['success' => false, 'message' => 'This phone number is already registered.', 'data' => null]),
                '429' => $err429,
            ],
        ],
    ],
    '/app/api/user/auth/login' => [
        'post' => [
            'tags' => ['User App - Auth & Session'],
            'operationId' => 'loginUserWithPassword',
            'summary' => 'Password Login (Fallback)',
            'description' => 'Authenticates a customer using phone number and password (if set) and returns a JWT token.',
            'requestBody' => $jsonBody(
                ['phone' => ['type' => 'string'], 'password' => ['type' => 'string']],
                ['phone', 'password'],
                ['phone' => '9876543210', 'password' => 'password123']
            ),
            'responses' => [
                '200' => $jsonRes('Login successful', ['success' => true, 'message' => 'User login successful.', 'data' => ['user' => ['id' => 1, 'name' => 'Rahul Sharma', 'phone' => '9876543210', 'role' => 'user', 'wallet_balance' => 0.0], 'token' => 'eyJ...']]),
                '401' => $jsonRes('Invalid credentials', ['success' => false, 'message' => 'Invalid mobile number or password.', 'data' => null]),
            ],
        ],
    ],
    '/app/api/user/auth/refresh' => [
        'post' => [
            'tags' => ['User App - Auth & Session'],
            'operationId' => 'refreshUserToken',
            'summary' => 'Refresh JWT Token',
            'description' => 'Revokes the current JWT token and issues a fresh one.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Token refreshed', ['success' => true, 'message' => 'Token refreshed successfully.', 'data' => ['token' => 'eyJ...']]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/user/auth/logout' => [
        'post' => [
            'tags' => ['User App - Auth & Session'],
            'operationId' => 'logoutUser',
            'summary' => 'Logout (Revoke JWT)',
            'description' => 'Blacklists the active Bearer token in `revoked_tokens` so it can no longer be used.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Logged out', ['success' => true, 'message' => 'User logged out successfully. Token revoked.', 'data' => null]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/user/auth/profile' => [
        'get' => [
            'tags' => ['User App - Profile'],
            'operationId' => 'getUserProfile',
            'summary' => 'Get Customer Profile',
            'description' => 'Returns the authenticated customer profile, wallet balance, and saved addresses.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Profile retrieved', ['success' => true, 'message' => 'User profile retrieved successfully.', 'data' => ['id' => 1, 'name' => 'Rahul Sharma', 'email' => 'rahul@example.com', 'phone' => '9876543210', 'wallet_balance' => 0.0, 'saved_addresses' => []]]),
                '401' => $err401,
            ],
        ],
        'put' => [
            'tags' => ['User App - Profile'],
            'operationId' => 'updateUserProfile',
            'summary' => 'Update Customer Profile',
            'description' => 'Updates `name`, `email`, `profile_photo`, or `emergency_contact` for the authenticated user.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['name' => ['type' => 'string'], 'email' => ['type' => 'string'], 'emergency_contact' => ['type' => 'string']],
                [],
                ['name' => 'Rahul S. Sharma', 'emergency_contact' => '9123456780']
            ),
            'responses' => [
                '200' => $jsonRes('Profile updated', ['success' => true, 'message' => 'User profile updated successfully.', 'data' => null]),
                '401' => $err401,
                '409' => $jsonRes('Email conflict', ['success' => false, 'message' => 'This email is already in use by another account.', 'data' => null]),
            ],
        ],
    ],
    '/app/api/user/terms/get_terms' => [
        'get' => [
            'tags' => ['User App - Terms'],
            'operationId' => 'getAppTermsAndConditions',
            'summary' => 'Fetch Terms & Conditions (App)',
            'description' => 'Fetches Terms & Conditions for ALL (public, no token required). Supports optional `?id=1`.',
            'responses' => [
                '200' => $jsonRes('Terms fetched', [
                    'success' => true,
                    'message' => 'Terms and conditions fetched successfully.',
                    'data' => [
                        [
                            'id' => 1,
                            'title' => 'GoJatra Terms & Conditions',
                            'content' => 'By using GoJatra services...',
                        ],
                    ],
                ]),
            ],
        ],
    ],
];
