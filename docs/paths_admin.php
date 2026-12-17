<?php
/**
 * OpenAPI Paths: Admin Panel
 */

return [
    '/admin/api/auth/login' => [
        'post' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'adminLoginStep1',
            'summary' => '1. Admin Login (Email/Phone + Password -> Dev OTP)',
            'description' => 'Step 1: Admin enters email/phone (`username`) and `password`. Returns a 4-digit Dev OTP to verify in Step 3.',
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
                    'timestamp' => '2026-12-08T17:55:00+05:30',
                ]),
                '401' => $jsonRes('Invalid credentials', ['success' => false, 'message' => 'Invalid admin credentials.', 'data' => null]),
                '429' => $err429,
            ],
        ],
    ],
    '/admin/api/auth/resend_otp' => [
        'post' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'adminResendOtp',
            'summary' => '2. Admin Resend OTP (Optional)',
            'description' => 'Step 2 (Optional): Invalidates previous unverified OTPs and generates a fresh 4-digit Dev OTP. Rate limited to 3 requests per 120 seconds.',
            'requestBody' => $jsonBody(
                ['username' => ['type' => 'string']],
                ['username'],
                ['username' => 'admin@gojatra.com']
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
    '/admin/api/auth/verify_otp' => [
        'post' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'adminVerifyOtp',
            'summary' => '3. Admin Verify OTP (Complete Login -> JWT)',
            'description' => 'Step 3: Verifies the 4-digit Dev OTP for the admin (`username` or `phone`) and returns the `admin` JWT token.',
            'requestBody' => $jsonBody(
                ['username' => ['type' => 'string'], 'otp' => ['type' => 'string']],
                ['username', 'otp'],
                ['username' => 'admin@gojatra.com', 'otp' => '4829']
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
    '/admin/api/auth/profile' => [
        'get' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'getAdminProfile',
            'summary' => '4. Get Admin Profile',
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
            'summary' => '5. Fetch Admin Roles & Permissions',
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
    '/admin/api/terms/add' => [
        'post' => [
            'tags' => ['Admin App - Terms'],
            'operationId' => 'addTermsAndConditions',
            'summary' => 'Add Terms & Conditions (Admin)',
            'description' => 'Creates a new Terms & Conditions entry (applies for ALL users & riders). Requires `role = admin` JWT token.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                [
                    'title' => ['type' => 'string'],
                    'content' => ['type' => 'string'],
                ],
                ['title', 'content'],
                [
                    'title' => 'GoJatra Terms & Conditions',
                    'content' => 'By using GoJatra services, you agree to comply with all platform rules and safety guidelines.',
                ]
            ),
            'responses' => [
                '201' => $jsonRes('Terms added', [
                    'success' => true,
                    'message' => 'Terms and conditions added successfully.',
                    'data' => [
                        'id' => 1,
                        'title' => 'GoJatra Terms & Conditions',
                        'content' => 'By using GoJatra services...',
                        'created_by' => 1,
                    ],
                ]),
                '401' => $err401,
                '422' => $err422,
            ],
        ],
    ],
    '/admin/api/terms/edit' => [
        'put' => [
            'tags' => ['Admin App - Terms'],
            'operationId' => 'editTermsAndConditions',
            'summary' => 'Edit Terms & Conditions (Admin)',
            'description' => 'Updates `title` and/or `content` for a Terms & Conditions record by `id`. Supports `PUT` or `POST`. Requires `role = admin` JWT token.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                [
                    'id' => ['type' => 'integer'],
                    'title' => ['type' => 'string'],
                    'content' => ['type' => 'string'],
                ],
                ['id'],
                [
                    'id' => 1,
                    'title' => 'Updated GoJatra Terms',
                    'content' => 'Updated terms and safety guidelines for all GoJatra users and riders.',
                ]
            ),
            'responses' => [
                '200' => $jsonRes('Terms updated', [
                    'success' => true,
                    'message' => 'Terms and conditions updated successfully.',
                    'data' => ['id' => 1, 'title' => 'Updated GoJatra Terms', 'content' => 'Updated terms...'],
                ]),
                '401' => $err401,
                '404' => $jsonRes('Not found', ['success' => false, 'message' => 'Terms and conditions not found.', 'data' => null]),
            ],
        ],
    ],
    '/admin/api/terms/delete' => [
        'delete' => [
            'tags' => ['Admin App - Terms'],
            'operationId' => 'deleteTermsAndConditions',
            'summary' => 'Delete Terms & Conditions (Admin)',
            'description' => 'Deletes a Terms & Conditions record by `id` (via JSON body or `?id=`). Supports `DELETE` or `POST`. Requires `role = admin` JWT token.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(['id' => ['type' => 'integer']], ['id'], ['id' => 1]),
            'responses' => [
                '200' => $jsonRes('Terms deleted', ['success' => true, 'message' => 'Terms and conditions deleted successfully.', 'data' => ['id' => 1]]),
                '401' => $err401,
                '404' => $jsonRes('Not found', ['success' => false, 'message' => 'Terms and conditions not found.', 'data' => null]),
            ],
        ],
    ],
    '/admin/api/terms/show_term' => [
        'get' => [
            'tags' => ['Admin App - Terms'],
            'operationId' => 'listAdminTermsAndConditions',
            'summary' => 'Fetch Terms & Conditions (Public)',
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
    '/admin/api/auth/forget_password' => [
        'post' => [
            'tags' => ['Admin App - Auth'],
            'operationId' => 'adminForgetPassword',
            'summary' => '6. Admin Change / Forget Password',
            'description' => 'Verifies `user_id` and `current_password` for an admin account, then updates the password to `new_password` (also accepts `change_password`). Rate limited to 5 attempts per 300 seconds.',
            'requestBody' => $jsonBody(
                [
                    'user_id' => ['type' => 'integer'],
                    'current_password' => ['type' => 'string'],
                    'new_password' => ['type' => 'string'],
                ],
                ['user_id', 'current_password', 'new_password'],
                ['user_id' => 1, 'current_password' => 'Admin@123', 'new_password' => 'NewAdmin@123']
            ),
            'responses' => [
                '200' => $jsonRes('Password changed', ['success' => true, 'message' => 'Password changed successfully.', 'data' => null]),
                '401' => $jsonRes('Wrong current password', ['success' => false, 'message' => 'Current password is incorrect.', 'data' => null]),
                '404' => $jsonRes('Admin not found', ['success' => false, 'message' => 'Admin account not found.', 'data' => null]),
                '422' => $err422,
                '429' => $err429,
            ],
        ],
    ],
    '/admin/api/onboarding/list' => [
        'get' => [
            'tags' => ['Admin App - Onboarding'],
            'operationId' => 'listAdminOnboardingScreens',
            'summary' => 'Fetch Onboarding Screens (Admin)',
            'description' => 'Fetches User App onboarding screens for Admin. Supports optional `?id=1` and `?include_inactive=1`.',
            'security' => [['BearerAuth' => []]],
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
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/onboarding/add' => [
        'post' => [
            'tags' => ['Admin App - Onboarding'],
            'operationId' => 'addAdminOnboardingScreen',
            'summary' => 'Create Onboarding Screen (Admin)',
            'description' => 'Creates a User App onboarding screen with `title`, `description`, and `image` (supports `multipart/form-data` file upload or JSON `image` URL).',
            'security' => [['BearerAuth' => []]],
            'requestBody' => [
                'required' => true,
                'content' => [
                    'multipart/form-data' => [
                        'schema' => [
                            'type' => 'object',
                            'required' => ['title', 'description', 'image'],
                            'properties' => [
                                'title' => ['type' => 'string'],
                                'description' => ['type' => 'string'],
                                'image' => ['type' => 'string', 'format' => 'binary'],
                                'sort_order' => ['type' => 'integer'],
                                'is_active' => ['type' => 'boolean'],
                            ],
                        ],
                    ],
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'required' => ['title', 'description', 'image'],
                            'properties' => [
                                'title' => ['type' => 'string'],
                                'description' => ['type' => 'string'],
                                'image' => ['type' => 'string'],
                                'sort_order' => ['type' => 'integer'],
                                'is_active' => ['type' => 'boolean'],
                            ],
                        ],
                        'example' => [
                            'title' => 'Move through the city, effortlessly.',
                            'description' => 'Quick bike rides with verified captains and upfront fares.',
                            'image' => 'https://api.gojatra.in/uploads/onboarding/slide1.png',
                            'sort_order' => 1,
                            'is_active' => true,
                        ],
                    ],
                ],
            ],
            'responses' => [
                '201' => $jsonRes('Onboarding screen created', ['success' => true, 'message' => 'Onboarding screen added successfully.', 'data' => ['id' => 1, 'title' => 'Move through the city, effortlessly.']]),
                '401' => $err401,
                '422' => $err422,
            ],
        ],
    ],
    '/admin/api/onboarding/edit' => [
        'post' => [
            'tags' => ['Admin App - Onboarding'],
            'operationId' => 'editAdminOnboardingScreen',
            'summary' => 'Edit Onboarding Screen (Admin)',
            'description' => 'Updates a User App onboarding screen by `id`. Supports `POST` (including `multipart/form-data` for replacing image) or `PUT` (JSON).',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                [
                    'id' => ['type' => 'integer'],
                    'title' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'image' => ['type' => 'string'],
                    'sort_order' => ['type' => 'integer'],
                    'is_active' => ['type' => 'boolean'],
                ],
                ['id'],
                ['id' => 1, 'title' => 'Move through the city, effortlessly.', 'description' => 'Quick bike rides with verified captains and upfront fares.', 'sort_order' => 1, 'is_active' => true]
            ),
            'responses' => [
                '200' => $jsonRes('Onboarding screen updated', ['success' => true, 'message' => 'Onboarding screen updated successfully.', 'data' => ['id' => 1]]),
                '401' => $err401,
                '404' => $jsonRes('Not found', ['success' => false, 'message' => 'Onboarding screen not found.', 'data' => null]),
            ],
        ],
    ],
    '/admin/api/onboarding/delete' => [
        'delete' => [
            'tags' => ['Admin App - Onboarding'],
            'operationId' => 'deleteAdminOnboardingScreen',
            'summary' => 'Delete Onboarding Screen (Admin)',
            'description' => 'Deletes a User App onboarding screen by `id` (JSON body or `?id=`) and removes its uploaded image file if stored locally. Supports `DELETE` or `POST`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(['id' => ['type' => 'integer']], ['id'], ['id' => 1]),
            'responses' => [
                '200' => $jsonRes('Onboarding screen deleted', ['success' => true, 'message' => 'Onboarding screen deleted successfully.', 'data' => ['id' => 1]]),
                '401' => $err401,
                '404' => $jsonRes('Not found', ['success' => false, 'message' => 'Onboarding screen not found.', 'data' => null]),
            ],
        ],
    ],
];
