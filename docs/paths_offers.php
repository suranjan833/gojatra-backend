<?php
/**
 * OpenAPI Paths: Offers & Promos (Admin, User App & Rider App)
 */

return [
    '/admin/api/offers/list' => [
        'get' => [
            'tags' => ['Admin App - Offers'],
            'operationId' => 'getAdminOffers',
            'summary' => 'Fetch Offers & Promos (Admin)',
            'description' => 'Returns all offers/promos with `effective_status` (`active`, `expired`, `scheduled`, `inactive`), `is_expired`, and summary counts (`active_offers`, `expired_offers`). Supports `?id=`, `?target_role=user|rider|all`, `?status=active|inactive|expired|scheduled`, `?search=`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Offers fetched', [
                    'success' => true,
                    'message' => 'Offers fetched successfully.',
                    'data' => [
                        'summary' => ['total_offers' => 2, 'active_offers' => 2, 'user_offers' => 1, 'rider_offers' => 1],
                        'offers' => [['id' => 1, 'code' => 'FIRST75', 'title' => '₹75 off your first ride', 'target_role' => 'user', 'discount_type' => 'flat', 'discount_value' => 75, 'min_amount' => 100, 'status' => 'active']],
                    ],
                ]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/offers/add' => [
        'post' => [
            'tags' => ['Admin App - Offers'],
            'operationId' => 'addAdminOffer',
            'summary' => 'Create Offer / Promo (Admin)',
            'description' => 'Admin creates an offer/promo for `user`, `rider`, or `all` with price rules (`min_amount`, optional `max_amount`, `discount_type`: `flat` or `percentage`, `max_discount` / `upto` cap on maximum discount regardless of ride fare, plus optional `bonus_days` / `bonus_amount` for rider subscriptions).',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                [
                    'code' => ['type' => 'string'],
                    'title' => ['type' => 'string'],
                    'subtitle' => ['type' => 'string'],
                    'tag' => ['type' => 'string'],
                    'target_role' => ['type' => 'string'],
                    'vehicle_type' => ['type' => 'string'],
                    'discount_type' => ['type' => 'string'],
                    'discount_value' => ['type' => 'number'],
                    'max_discount' => ['type' => 'number'],
                    'bonus_days' => ['type' => 'integer'],
                    'bonus_amount' => ['type' => 'number'],
                    'min_amount' => ['type' => 'number'],
                    'max_amount' => ['type' => 'number'],
                    'usage_limit_per_user' => ['type' => 'integer'],
                    'total_usage_limit' => ['type' => 'integer'],
                    'starts_at' => ['type' => 'string'],
                    'expires_at' => ['type' => 'string'],
                    'status' => ['type' => 'string'],
                ],
                ['code', 'title', 'target_role', 'discount_type', 'discount_value'],
                ['code' => 'CABSAVE20', 'title' => 'Save 20% on cab rides', 'subtitle' => 'Min ride ₹150, max discount ₹100', 'tag' => 'CAB OFFER', 'target_role' => 'user', 'vehicle_type' => 'cab', 'discount_type' => 'percentage', 'discount_value' => 20, 'max_discount' => 100, 'min_amount' => 150, 'usage_limit_per_user' => 3, 'status' => 'active']
            ),
            'responses' => [
                '201' => $jsonRes('Offer created', ['success' => true, 'message' => 'Offer/promo created successfully.', 'data' => ['id' => 1, 'code' => 'CABSAVE20']]),
                '401' => $err401,
                '422' => $err422,
            ],
        ],
    ],
    '/admin/api/offers/edit' => [
        'put' => [
            'tags' => ['Admin App - Offers'],
            'operationId' => 'editAdminOffer',
            'summary' => 'Edit Offer / Promo (Admin)',
            'description' => 'Updates an offer/promo by `id`. Supports `PUT` or `POST`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['id' => ['type' => 'integer'], 'title' => ['type' => 'string'], 'min_amount' => ['type' => 'number'], 'status' => ['type' => 'string']],
                ['id'],
                ['id' => 1, 'min_amount' => 120, 'status' => 'active']
            ),
            'responses' => [
                '200' => $jsonRes('Offer updated', ['success' => true, 'message' => 'Offer/promo updated successfully.', 'data' => ['id' => 1]]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/offers/delete' => [
        'delete' => [
            'tags' => ['Admin App - Offers'],
            'operationId' => 'deleteAdminOffer',
            'summary' => 'Delete Offer / Promo (Admin)',
            'description' => 'Deletes an offer/promo by `id`. Supports `DELETE` or `POST`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(['id' => ['type' => 'integer']], ['id'], ['id' => 1]),
            'responses' => [
                '200' => $jsonRes('Offer deleted', ['success' => true, 'message' => 'Offer/promo deleted successfully.', 'data' => ['id' => 1]]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/offers/redemptions' => [
        'get' => [
            'tags' => ['Admin App - Offers'],
            'operationId' => 'getAdminOfferRedemptions',
            'summary' => 'Fetch Offer Redemptions (Admin)',
            'description' => 'Shows which users/riders availed offers, original price, discount amount, and final price. Supports `?offer_id=` and `?user_role=user|rider`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Redemptions fetched', ['success' => true, 'message' => 'Offer redemptions fetched successfully.', 'data' => ['redemptions' => []]]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/user/offers/list' => [
        'get' => [
            'tags' => ['User App - Offers'],
            'operationId' => 'getUserOffers',
            'summary' => 'Fetch Active Offers for User',
            'description' => 'Fetches active offers for `user` (and `all`). Pass optional `?amount=200&vehicle_type=cab` to get `price_check` (`is_eligible`, `discount_amount`, `final_amount`).',
            'responses' => [
                '200' => $jsonRes('User offers fetched', ['success' => true, 'message' => 'Offers fetched successfully.', 'data' => ['role' => 'user', 'amount' => 200, 'offers' => []]]),
            ],
        ],
    ],
    '/app/api/user/offers/apply' => [
        'post' => [
            'tags' => ['User App - Offers'],
            'operationId' => 'applyUserOffer',
            'summary' => 'Avail / Apply Promo by Price (User)',
            'description' => 'Checks price eligibility (`min_amount`/`max_amount`), calculates discount, and applies/records redemption (set `preview_only: true` to only preview discount).',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['code' => ['type' => 'string'], 'amount' => ['type' => 'number'], 'vehicle_type' => ['type' => 'string'], 'reference_id' => ['type' => 'string'], 'preview_only' => ['type' => 'boolean']],
                ['code', 'amount'],
                ['code' => 'CABSAVE20', 'amount' => 200, 'vehicle_type' => 'cab', 'preview_only' => false]
            ),
            'responses' => [
                '200' => $jsonRes('Offer applied', ['success' => true, 'message' => 'Offer applied successfully.', 'data' => ['code' => 'CABSAVE20', 'original_amount' => 200, 'discount_amount' => 40, 'final_amount' => 160]]),
                '401' => $err401,
                '422' => $err422,
            ],
        ],
    ],
    '/app/api/rider/offers/list' => [
        'get' => [
            'tags' => ['Rider App - Offers'],
            'operationId' => 'getRiderOffers',
            'summary' => 'Fetch Active Offers for Rider',
            'description' => 'Fetches active offers for `rider` (and `all`). Pass optional `?amount=499&vehicle_type=bike` for `price_check`.',
            'responses' => [
                '200' => $jsonRes('Rider offers fetched', ['success' => true, 'message' => 'Offers fetched successfully.', 'data' => ['role' => 'rider', 'amount' => 499, 'offers' => []]]),
            ],
        ],
    ],
    '/app/api/rider/offers/apply' => [
        'post' => [
            'tags' => ['Rider App - Offers'],
            'operationId' => 'applyRiderOffer',
            'summary' => 'Avail / Apply Promo by Price (Rider)',
            'description' => 'Checks price eligibility (`min_amount`/`max_amount`), calculates discount, and applies/records redemption for rider.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['code' => ['type' => 'string'], 'amount' => ['type' => 'number'], 'vehicle_type' => ['type' => 'string'], 'reference_id' => ['type' => 'string'], 'preview_only' => ['type' => 'boolean']],
                ['code', 'amount'],
                ['code' => 'RIDER50', 'amount' => 499, 'vehicle_type' => 'bike', 'preview_only' => false]
            ),
            'responses' => [
                '200' => $jsonRes('Offer applied', ['success' => true, 'message' => 'Offer applied successfully.', 'data' => ['code' => 'RIDER50', 'original_amount' => 499, 'discount_amount' => 50, 'final_amount' => 449]]),
                '401' => $err401,
                '422' => $err422,
            ],
        ],
    ],
];
