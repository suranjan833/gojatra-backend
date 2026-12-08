<?php
/**
 * OpenAPI Paths: Admin Panel
 */

return [
    '/admin/api/auth/login' => [
        'post' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'adminLogin',
            'summary' => 'Admin OTP Login (Send or Verify Dev OTP)',
            'description' => 'OTP-based admin login. Call with `phone` (or `username`) without `otp` to generate a 4-digit Dev OTP valid for 10 minutes; call again with `otp` (or call `/admin/api/auth/verify_otp`) to verify and receive an `admin` role JWT token.',
            'requestBody' => $jsonBody(
                ['phone' => ['type' => 'string'], 'username' => ['type' => 'string'], 'otp' => ['type' => 'string']],
                [],
                ['phone' => '9000000000', 'otp' => '4829']
            ),
            'responses' => [
                '200' => $jsonRes('Dev OTP sent or Admin login successful', [
                    'success' => true,
                    'message' => 'Admin login successful.',
                    'data' => [
                        'admin' => ['id' => 1, 'name' => 'Admin', 'email' => 'admin@gojatra.com', 'phone' => '9000000000', 'role' => 'admin', 'status' => 'active'],
                        'token' => 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...',
                    ],
                    'timestamp' => '2026-12-07T15:20:00+05:30',
                ]),
                '400' => $jsonRes('Invalid or expired OTP', ['success' => false, 'message' => 'Invalid or expired OTP. Please try again.', 'data' => null]),
                '404' => $jsonRes('Admin not found', ['success' => false, 'message' => 'Admin account not found.', 'data' => null]),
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
