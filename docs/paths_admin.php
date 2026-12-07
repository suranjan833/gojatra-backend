<?php
/**
 * OpenAPI Paths: Admin Panel
 */

return [
    '/admin/api/auth/login' => [
        'post' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'adminLogin',
            'summary' => 'Admin Login',
            'description' => 'Authenticates an administrator by email or phone and returns an `admin` role JWT token.',
            'requestBody' => $jsonBody(
                ['username' => ['type' => 'string'], 'password' => ['type' => 'string']],
                ['username', 'password'],
                ['username' => 'admin@gojatra.com', 'password' => 'adminPassword123']
            ),
            'responses' => [
                '200' => $jsonRes('Admin login successful', [
                    'success' => true,
                    'message' => 'Admin login successful.',
                    'data' => [
                        'admin' => ['id' => 1, 'name' => 'Admin', 'email' => 'admin@gojatra.com', 'phone' => '9000000000', 'role' => 'admin', 'status' => 'active'],
                        'token' => 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...',
                    ],
                    'timestamp' => '2026-12-07T15:20:00+05:30',
                ]),
                '401' => $jsonRes('Invalid credentials', ['success' => false, 'message' => 'Invalid admin credentials.', 'data' => null]),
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
];
