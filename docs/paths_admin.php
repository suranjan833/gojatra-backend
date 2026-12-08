<?php
/**
 * OpenAPI Paths: Admin Panel
 */

return [
    '/admin/api/auth/send_otp' => [
        'post' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'adminSendOtp',
            'summary' => 'Admin Send Dev OTP (Email or Phone)',
            'description' => 'Looks up an admin by email or phone and generates a 4-digit Dev OTP. Rate limited to 5 requests per 60 seconds.',
            'requestBody' => $jsonBody(
                ['identifier' => ['type' => 'string']],
                ['identifier'],
                ['identifier' => 'admin@gojatra.com']
            ),
            'responses' => [
                '200' => $jsonRes('Admin Dev OTP generated', [
                    'success' => true,
                    'message' => 'Admin Dev OTP generated successfully.',
                    'data' => ['identifier' => 'admin@gojatra.com', 'otp' => '4829', 'admin' => ['id' => 1, 'name' => 'Admin', 'email' => 'admin@gojatra.com', 'phone' => '9000000000']],
                ]),
                '404' => $jsonRes('Admin not found', ['success' => false, 'message' => 'Admin account not found with this email or phone.', 'data' => null]),
                '429' => $err429,
            ],
        ],
    ],
    '/admin/api/auth/verify_otp' => [
        'post' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'adminVerifyOtp',
            'summary' => 'Admin Verify Dev OTP (Email or Phone)',
            'description' => 'Verifies the 4-digit Dev OTP for the admin email or phone and returns an `admin` JWT token.',
            'requestBody' => $jsonBody(
                ['identifier' => ['type' => 'string'], 'otp' => ['type' => 'string']],
                ['identifier', 'otp'],
                ['identifier' => 'admin@gojatra.com', 'otp' => '4829']
            ),
            'responses' => [
                '200' => $jsonRes('Admin OTP verified', [
                    'success' => true,
                    'message' => 'Admin OTP verified. Login successful.',
                    'data' => ['admin' => ['id' => 1, 'name' => 'Admin', 'email' => 'admin@gojatra.com', 'role' => 'admin'], 'token' => 'eyJ...'],
                ]),
                '400' => $jsonRes('Invalid OTP', ['success' => false, 'message' => 'Invalid or expired OTP. Please try again.', 'data' => null]),
                '429' => $err429,
            ],
        ],
    ],
    '/admin/api/auth/login' => [
        'post' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'adminLogin',
            'summary' => 'Admin Login (Step 1: Email/Phone + Password -> Dev OTP)',
            'description' => 'Step 1: Verifies admin email or phone and password, then generates a 4-digit Dev OTP. Verify via `/admin/api/auth/verify_otp` to get the JWT token.',
            'requestBody' => $jsonBody(
                ['username' => ['type' => 'string'], 'password' => ['type' => 'string']],
                ['username', 'password'],
                ['username' => 'admin@gojatra.com', 'password' => 'Admin@123']
            ),
            'responses' => [
                '200' => $jsonRes('Credentials verified & Dev OTP generated', [
                    'success' => true,
                    'message' => 'Credentials verified. Please verify OTP to complete login.',
                    'data' => [
                        'otp_required' => true,
                        'identifier' => 'admin@gojatra.com',
                        'phone' => '9000000000',
                        'otp' => '4829',
                    ],
                    'timestamp' => '2026-12-08T16:55:00+05:30',
                ]),
                '401' => $jsonRes('Invalid credentials', ['success' => false, 'message' => 'Invalid admin credentials.', 'data' => null]),
                '429' => $err429,
            ],
        ],
    ],
    '/admin/api/auth/verify_otp' => [
        'post' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'verifyAdminOtp',
            'summary' => 'Verify Admin OTP',
            'description' => 'Verifies the 4-digit Dev OTP for an admin account (`phone` or `username`) and returns an `admin` role JWT token. Rate limited to 5 attempts per 300 seconds.',
            'requestBody' => $jsonBody(
                ['phone' => ['type' => 'string'], 'username' => ['type' => 'string'], 'otp' => ['type' => 'string']],
                ['otp'],
                ['phone' => '9000000000', 'otp' => '4829']
            ),
            'responses' => [
                '200' => $jsonRes('Admin login successful', [
                    'success' => true,
                    'message' => 'Admin login successful.',
                    'data' => [
                        'admin' => ['id' => 1, 'name' => 'Admin', 'email' => 'admin@gojatra.com', 'phone' => '9000000000', 'role' => 'admin', 'status' => 'active'],
                        'token' => 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...',
                    ],
                ]),
                '400' => $jsonRes('Invalid or expired OTP', ['success' => false, 'message' => 'Invalid or expired OTP. Please try again.', 'data' => null]),
                '429' => $err429,
            ],
        ],
    ],
    '/admin/api/auth/resend_otp' => [
        'post' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'resendAdminOtp',
            'summary' => 'Resend Admin Dev OTP',
            'description' => 'Invalidates previous unverified OTPs and generates a fresh 4-digit Dev OTP for the admin account. Rate limited to 3 requests per 120 seconds.',
            'requestBody' => $jsonBody(
                ['phone' => ['type' => 'string'], 'username' => ['type' => 'string']],
                [],
                ['phone' => '9000000000']
            ),
            'responses' => [
                '200' => $jsonRes('Fresh OTP sent', [
                    'success' => true,
                    'message' => 'A fresh OTP has been sent.',
                    'data' => ['phone' => '9000000000', 'otp' => '9173'],
                ]),
                '404' => $jsonRes('Admin not found', ['success' => false, 'message' => 'Admin account not found.', 'data' => null]),
                '429' => $err429,
            ],
        ],
    ],
    '/admin/api/auth/profile' => [
        'get' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'getAdminProfile',
            'summary' => 'Get Admin Profile',
            'description' => 'Returns the authenticated admin profile. Requires `role = admin` JWT token.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Admin profile retrieved', [
                    'success' => true,
                    'message' => 'Admin profile retrieved successfully.',
                    'data' => ['id' => 1, 'name' => 'Admin', 'email' => 'admin@gojatra.com', 'phone' => '9000000000', 'role' => 'admin', 'status' => 'active'],
                ]),
                '401' => $err401,
            ],
        ],
        'put' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'updateAdminProfile',
            'summary' => 'Update Admin Profile',
            'description' => 'Updates admin `name` or `email`. Requires `role = admin` JWT token.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['name' => ['type' => 'string'], 'email' => ['type' => 'string']],
                [],
                ['name' => 'Super Admin', 'email' => 'admin@gojatra.com']
            ),
            'responses' => [
                '200' => $jsonRes('Admin profile updated', ['success' => true, 'message' => 'Admin profile updated successfully.', 'data' => null]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/roles/list' => [
        'get' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'getAdminRoles',
            'summary' => 'Fetch Admin Roles & Permissions',
            'description' => 'Fetches all admin roles (Super Admin, Manager, Support) along with their assigned permissions. Admin only. Supports optional `?id=1`, `?slug=manager`, or `?include_inactive=1`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Admin roles fetched', [
                    'success' => true,
                    'message' => 'Admin roles fetched successfully.',
                    'data' => [
                        [
                            'id' => 1,
                            'name' => 'Super Admin',
                            'slug' => 'super_admin',
                            'description' => 'Full system access with all permissions',
                            'is_active' => true,
                            'permissions' => [
                                ['id' => 1, 'name' => 'View Users', 'slug' => 'users.view', 'module' => 'users'],
                                ['id' => 8, 'name' => 'Manage Roles & Permissions', 'slug' => 'roles.manage', 'module' => 'roles'],
                            ],
                        ],
                    ],
                ]),
                '401' => $err401,
            ],
        ],
    ],
];
