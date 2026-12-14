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
            'summary' => 'Approve / Reject / Block Rider or Review Single Document',
            'description' => 'Admin action on a rider (`approve`, `reject`, `block`, `unblock`) or individual document (`approve_doc`, `reject_doc`, `delete_doc` with `doc_id` or `doc_type`). `approve` requires selfie and all 4 required docs to be approved (or `approve_all_docs: true`).',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['rider_id' => ['type' => 'integer'], 'action' => ['type' => 'string'], 'reason' => ['type' => 'string'], 'doc_id' => ['type' => 'integer'], 'doc_type' => ['type' => 'string'], 'rejected_docs' => ['type' => 'array'], 'rejected_doc_ids' => ['type' => 'array'], 'approve_all_docs' => ['type' => 'boolean']],
                ['rider_id', 'action'],
                ['rider_id' => 2, 'action' => 'reject_doc', 'doc_type' => 'dl', 'reason' => 'Driving Licence expired or invalid']
            ),
            'responses' => [
                '200' => $jsonRes('Action applied', ['success' => true, 'message' => 'Document rejected successfully.', 'data' => ['rider_id' => 2, 'action' => 'reject_doc', 'reason' => 'Driving Licence expired or invalid']]),
                '401' => $err401,
                '422' => $err422,
            ],
        ],
    ],
    '/admin/api/riders/delete_document' => [
        'delete' => [
            'tags' => ['Admin App - Riders'],
            'operationId' => 'deleteAdminRiderDocument',
            'summary' => 'Delete Specific Rider Document (Admin)',
            'description' => 'Deletes a specific document (`doc_id` or `doc_type` including `selfie`) for a rider and removes its file. Supports `DELETE` or `POST`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['rider_id' => ['type' => 'integer'], 'doc_id' => ['type' => 'integer'], 'doc_type' => ['type' => 'string'], 'reason' => ['type' => 'string']],
                ['rider_id'],
                ['rider_id' => 2, 'doc_type' => 'dl', 'reason' => 'Blurry image removed by admin']
            ),
            'responses' => [
                '200' => $jsonRes('Document deleted', ['success' => true, 'message' => 'Document deleted successfully.']),
                '401' => $err401,
                '404' => $jsonRes('Not found', ['success' => false, 'message' => 'Document not found for this rider.', 'data' => null]),
            ],
        ],
    ],
    '/admin/api/riders/upload_document' => [
        'post' => [
            'tags' => ['Admin App - Riders'],
            'operationId' => 'uploadAdminRiderDocument',
            'summary' => 'Upload / Replace Rider Document from Admin',
            'description' => 'Uploads or replaces a specific rider document (`selfie|dl|rc|id_proof|insurance|other`) with optional `side` (`front|back`), `doc_id`, `status` (`approved|pending`), and `auto_approve`. Supports multipart file upload or `file_url`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['rider_id' => ['type' => 'integer'], 'doc_type' => ['type' => 'string'], 'side' => ['type' => 'string'], 'doc_id' => ['type' => 'integer'], 'doc_label' => ['type' => 'string'], 'doc_number' => ['type' => 'string'], 'expiry_date' => ['type' => 'string'], 'status' => ['type' => 'string'], 'auto_approve' => ['type' => 'boolean'], 'file_url' => ['type' => 'string']],
                ['rider_id', 'doc_type'],
                ['rider_id' => 2, 'doc_type' => 'dl', 'side' => 'front', 'status' => 'approved', 'file_url' => 'uploads/riders/2/dl_front.jpg']
            ),
            'responses' => [
                '200' => $jsonRes('Document uploaded', ['success' => true, 'message' => 'Document uploaded successfully by admin.']),
                '401' => $err401,
                '422' => $err422,
            ],
        ],
    ],
    '/admin/api/vehicles/list' => [
        'get' => [
            'tags' => ['Admin App - Vehicles'],
            'operationId' => 'getAdminVehicleCategories',
            'summary' => 'Fetch Vehicle Categories (Admin)',
            'description' => 'Fetches all vehicle categories with `description` and `is_coming_soon` flag. Supports `?id=` and `?include_inactive=1`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Categories fetched', ['success' => true, 'message' => 'Vehicle categories fetched successfully.', 'data' => [['id' => 1, 'name' => 'Go Bike', 'slug' => 'bike', 'description' => 'Quick 2-wheeler rides', 'capacity' => 1, 'is_coming_soon' => false, 'is_active' => true]]]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/vehicles/add' => [
        'post' => [
            'tags' => ['Admin App - Vehicles'],
            'operationId' => 'addAdminVehicleCategory',
            'summary' => 'Add Vehicle Category (Admin)',
            'description' => 'Creates a new vehicle category with `name`, `description`, `capacity`, and optional `is_coming_soon` flag.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['name' => ['type' => 'string'], 'description' => ['type' => 'string'], 'icon' => ['type' => 'string'], 'capacity' => ['type' => 'integer'], 'is_coming_soon' => ['type' => 'boolean']],
                ['name', 'description', 'icon'],
                ['name' => 'Go XL', 'slug' => 'xl', 'description' => 'Spacious SUV rides for up to 6 passengers', 'icon' => 'uploads/vehicles/go_xl.png', 'capacity' => 6, 'is_coming_soon' => true]
            ),
            'responses' => [
                '201' => $jsonRes('Category added', ['success' => true, 'message' => 'Vehicle category added successfully.', 'data' => ['id' => 5, 'name' => 'Go XL', 'slug' => 'xl', 'description' => 'Spacious SUV rides for up to 6 passengers', 'is_coming_soon' => true]]),
                '401' => $err401,
                '409' => $jsonRes('Slug conflict', ['success' => false, 'message' => 'A vehicle category with this slug already exists.', 'data' => null]),
            ],
        ],
    ],
    '/admin/api/vehicles/edit' => [
        'put' => [
            'tags' => ['Admin App - Vehicles'],
            'operationId' => 'editAdminVehicleCategory',
            'summary' => 'Edit Vehicle Category (Admin)',
            'description' => 'Updates vehicle category `name`, `description`, `capacity`, `is_coming_soon`, or `is_active` by `id`. Supports `PUT` or `POST`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['id' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'description' => ['type' => 'string'], 'is_coming_soon' => ['type' => 'boolean']],
                ['id'],
                ['id' => 3, 'description' => 'Comfortable AC cab rides', 'is_coming_soon' => false]
            ),
            'responses' => [
                '200' => $jsonRes('Category updated', ['success' => true, 'message' => 'Vehicle category updated successfully.', 'data' => ['id' => 3, 'name' => 'Go Cab', 'description' => 'Comfortable AC cab rides']]),
                '401' => $err401,
                '404' => $jsonRes('Not found', ['success' => false, 'message' => 'Vehicle category not found.', 'data' => null]),
            ],
        ],
    ],
    '/admin/api/vehicles/delete' => [
        'delete' => [
            'tags' => ['Admin App - Vehicles'],
            'operationId' => 'deleteAdminVehicleCategory',
            'summary' => 'Delete Vehicle Category (Admin)',
            'description' => 'Deletes a vehicle category by `id` (JSON body or `?id=`). Supports `DELETE` or `POST`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(['id' => ['type' => 'integer']], ['id'], ['id' => 5]),
            'responses' => [
                '200' => $jsonRes('Category deleted', ['success' => true, 'message' => 'Vehicle category deleted successfully.', 'data' => ['id' => 5]]),
                '401' => $err401,
                '404' => $jsonRes('Not found', ['success' => false, 'message' => 'Vehicle category not found.', 'data' => null]),
            ],
        ],
    ],
];
