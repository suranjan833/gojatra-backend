<?php
/**
 * OpenAPI Paths: Admin Management (Users & Riders)
 */

return [
    '/admin/api/users/list' => [
        'get' => [
            'tags' => ['Admin App - Users'],
            'operationId' => 'getAdminUsersList',
            'summary' => 'Fetch All Users with Details',
            'description' => 'Fetches paginated customer users (`role = user`) with wallet balance, ride counts, and saved addresses. Admin only. Supports `?id=`, `?status=`, `?search=`, `?page=1&limit=20`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Users fetched', [
                    'success' => true,
                    'message' => 'Users fetched successfully.',
                    'data' => [
                        'users' => [[
                            'id' => 1,
                            'name' => 'Rahul Sharma',
                            'email' => 'rahul@example.com',
                            'phone' => '9876543210',
                            'role' => 'user',
                            'status' => 'active',
                            'emergency_contact' => '9876543299',
                            'wallet_balance' => 150.0,
                            'total_rides' => 5,
                            'completed_rides' => 4,
                            'saved_addresses' => [],
                            'created_at' => '2026-12-07 15:20:00',
                        ]],
                        'pagination' => ['total' => 1, 'page' => 1, 'limit' => 20, 'total_pages' => 1],
                    ],
                ]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/riders/list' => [
        'get' => [
            'tags' => ['Admin App - Riders'],
            'operationId' => 'getAdminRidersList',
            'summary' => 'Fetch Riders with Submitted Documents',
            'description' => 'Fetches paginated riders (`role = rider`) with profile, vehicle info, selfie, and all submitted KYC documents. Supports `?id=`, `?kyc_status=pending_approval|approved|rejected|blocked`, `?search=`, `?page=1&limit=20`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Riders fetched', [
                    'success' => true,
                    'message' => 'Riders fetched successfully.',
                    'data' => [
                        'riders' => [['id' => 2, 'name' => 'Subhashish Das', 'phone' => '8334001120', 'vehicle_type' => 'bike', 'vehicle_number' => 'WB 02 AJ 4492', 'kyc_status' => 'pending_approval', 'documents' => []]],
                        'pagination' => ['total' => 1, 'page' => 1, 'limit' => 20, 'total_pages' => 1],
                    ],
                ]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/riders/review' => [
        'get' => [
            'tags' => ['Admin App - Riders'],
            'operationId' => 'getAdminRejectionReasons',
            'summary' => 'Get Standard Rider Rejection Reasons',
            'description' => 'Returns selectable cancellation/rejection reasons for the admin review modal.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Reasons fetched', [
                    'success' => true,
                    'message' => 'Standard rider rejection/block reasons.',
                    'data' => ['rejection_reasons' => ['Blurry or unreadable document image', 'Driving Licence expired or invalid']],
                ]),
                '401' => $err401,
            ],
        ],
        'post' => [
            'tags' => ['Admin App - Riders'],
            'operationId' => 'reviewAdminRider',
            'summary' => 'Approve / Reject / Block Rider',
            'description' => 'Admin action on a rider: `approve`, `reject` (requires `reason`, optional `rejected_docs` array like `["dl","rc"]`), `block` (requires `reason`), or `unblock`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['rider_id' => ['type' => 'integer'], 'action' => ['type' => 'string'], 'reason' => ['type' => 'string'], 'rejected_docs' => ['type' => 'array']],
                ['rider_id', 'action'],
                ['rider_id' => 2, 'action' => 'reject', 'reason' => 'Driving Licence expired or invalid', 'rejected_docs' => ['dl']]
            ),
            'responses' => [
                '200' => $jsonRes('Action applied', ['success' => true, 'message' => 'Rider application rejected.', 'data' => ['rider_id' => 2, 'action' => 'reject', 'reason' => 'Driving Licence expired or invalid']]),
                '401' => $err401,
                '422' => $err422,
            ],
        ],
    ],
];
