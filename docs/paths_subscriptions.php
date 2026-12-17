<?php
/**
 * OpenAPI Paths: Subscriptions (Admin & Rider)
 */

return [
    '/admin/api/subscriptions/list' => [
        'get' => [
            'tags' => ['Admin App - Subscriptions'],
            'operationId' => 'getAdminSubscriptions',
            'summary' => 'Fetch Subscriptions (Admin)',
            'description' => 'Returns summary counts (`active_plans`, `total_plans`, `vehicle_types_count`) and subscription plans including `from_date`, `to_date`, `start_time`, and `end_time`. Supports `?search=`, `?vehicle_type=`, `?status=active|inactive`, `?id=`, `?from_date=`, `?to_date=`, `?start_time=`, `?end_time=`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Plans fetched', [
                    'success' => true,
                    'message' => 'Subscription plans fetched successfully.',
                    'data' => [
                        'summary' => ['active_plans' => 4, 'total_plans' => 6, 'vehicle_types_count' => 5],
                        'plans' => [['id' => 1, 'plan_code' => 'SUB-A1B2C3', 'vehicle_type' => 'bike', 'vehicle_name' => 'Go Bike', 'amount' => 499, 'duration_value' => 30, 'duration_unit' => 'days', 'from_date' => '2026-12-11', 'to_date' => '2026-12-31', 'start_time' => '09:00:00', 'end_time' => '23:30:00', 'status' => 'active', 'subscribers_count' => 12]],
                    ],
                ]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/subscriptions/add' => [
        'post' => [
            'tags' => ['Admin App - Subscriptions'],
            'operationId' => 'addAdminSubscription',
            'summary' => 'Create Subscription (Admin)',
            'description' => 'Creates a subscription plan (`vehicle_type` e.g. `bike`, `auto`, `sedan`, `ac_sedan`, `prime`, `amount`, `from_date`, and `to_date`). `start_time` and `end_time` are optional; if `end_time` is omitted, it expires automatically at 12:00 AM midnight after `to_date` ends.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['vehicle_type' => ['type' => 'string'], 'amount' => ['type' => 'number'], 'from_date' => ['type' => 'string'], 'to_date' => ['type' => 'string'], 'start_time' => ['type' => 'string'], 'end_time' => ['type' => 'string'], 'duration_value' => ['type' => 'integer'], 'duration_unit' => ['type' => 'string'], 'status' => ['type' => 'string']],
                ['vehicle_type', 'amount', 'from_date', 'to_date'],
                ['vehicle_type' => 'bike', 'amount' => 499, 'from_date' => '2026-12-11', 'to_date' => '2026-12-31', 'start_time' => '09:00', 'end_time' => '', 'duration_value' => 21, 'duration_unit' => 'days', 'status' => 'active']
            ),
            'responses' => [
                '201' => $jsonRes('Plan created', ['success' => true, 'message' => 'Subscription plan created successfully.', 'data' => ['id' => 1, 'plan_code' => 'SUB-A1B2C3', 'vehicle_type' => 'bike', 'amount' => 499, 'status' => 'active']]),
                '401' => $err401,
                '422' => $err422,
            ],
        ],
    ],
    '/admin/api/subscriptions/edit' => [
        'put' => [
            'tags' => ['Admin App - Subscriptions'],
            'operationId' => 'editAdminSubscription',
            'summary' => 'Edit Subscription (Admin)',
            'description' => 'Updates a subscription plan by `id`. Supports `PUT` or `POST`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['id' => ['type' => 'integer'], 'amount' => ['type' => 'number'], 'duration_value' => ['type' => 'integer'], 'status' => ['type' => 'string']],
                ['id'],
                ['id' => 1, 'amount' => 549, 'status' => 'active']
            ),
            'responses' => [
                '200' => $jsonRes('Plan updated', ['success' => true, 'message' => 'Subscription plan updated successfully.', 'data' => ['id' => 1, 'amount' => 549]]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/subscriptions/delete' => [
        'delete' => [
            'tags' => ['Admin App - Subscriptions'],
            'operationId' => 'deleteAdminSubscription',
            'summary' => 'Delete Subscription (Admin)',
            'description' => 'Deletes a subscription plan by `id`. Supports `DELETE` or `POST`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(['id' => ['type' => 'integer']], ['id'], ['id' => 1]),
            'responses' => [
                '200' => $jsonRes('Plan deleted', ['success' => true, 'message' => 'Subscription plan deleted successfully.', 'data' => ['id' => 1]]),
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/subscriptions/subscribers' => [
        'get' => [
            'tags' => ['Admin App - Subscriptions'],
            'operationId' => 'getAdminSubscribers',
            'summary' => 'Fetch Riders Who Took Subscriptions (Admin)',
            'description' => 'Shows all riders who purchased subscriptions (`rider`, `plan`, `starts_at`, `expires_at`, `amount_paid`, `status`) + revenue summary. Supports `?rider_id=`, `?plan_id=`, `?vehicle_type=`, `?status=`, `?search=`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Subscribers fetched', ['success' => true, 'message' => 'Subscribers fetched successfully.', 'data' => ['summary' => ['total_subscriptions' => 1, 'active_subscriptions' => 1, 'total_revenue' => 499], 'subscribers' => []]]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/rider/subscriptions/plans' => [
        'get' => [
            'tags' => ['Rider App - Subscriptions'],
            'operationId' => 'getRiderSubscriptionPlans',
            'summary' => 'Fetch Available Subscription Plans (Rider)',
            'description' => 'Returns active subscription plans matching the rider vehicle type (or `?vehicle_type=all`) plus current `active_subscription`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Plans fetched', ['success' => true, 'message' => 'Subscription plans fetched successfully.', 'data' => ['rider_vehicle_type' => 'bike', 'active_subscription' => null, 'plans' => []]]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/rider/subscriptions/subscribe' => [
        'post' => [
            'tags' => ['Rider App - Subscriptions'],
            'operationId' => 'subscribeRiderPlan',
            'summary' => 'Take / Purchase Subscription (Rider)',
            'description' => 'Rider subscribes to a plan (`plan_id`, `payment_mode`, optional `promo_code`, `from_date`, `to_date`, `start_time`, `end_time`, `days`). Passing `promo_code` applies price discount, `bonus_days`, or `bonus_amount` (wallet bonus).',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(
                ['plan_id' => ['type' => 'integer'], 'payment_mode' => ['type' => 'string'], 'promo_code' => ['type' => 'string'], 'from_date' => ['type' => 'string'], 'to_date' => ['type' => 'string'], 'start_time' => ['type' => 'string'], 'end_time' => ['type' => 'string']],
                ['plan_id'],
                ['plan_id' => 1, 'payment_mode' => 'upi', 'promo_code' => 'RIDEREXTRA5', 'from_date' => '2026-12-11', 'to_date' => '2026-12-31']
            ),
            'responses' => [
                '201' => $jsonRes('Subscription activated', ['success' => true, 'message' => 'Subscription activated successfully.', 'data' => ['subscription_code' => 'RSUB-1234ABCD', 'expires_at' => '2027-01-01 00:00:00', 'status' => 'active']]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/rider/subscriptions/my_subscription' => [
        'get' => [
            'tags' => ['Rider App - Subscriptions'],
            'operationId' => 'getMyRiderSubscription',
            'summary' => 'Get My Active Subscription & History (Rider)',
            'description' => 'Returns whether the rider has an active subscription (`is_subscribed`), `active_subscription` with `remaining_seconds`, and past `history`.',
            'security' => [['BearerAuth' => []]],
            'responses' => [
                '200' => $jsonRes('Subscription fetched', ['success' => true, 'message' => 'Rider subscription details fetched.', 'data' => ['is_subscribed' => true, 'active_subscription' => ['status' => 'active', 'expires_at' => '2027-01-01 00:00:00'], 'history' => []]]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/rider/subscriptions/create_order' => [
        'post' => [
            'tags' => ['Rider App - Subscriptions'],
            'operationId' => 'createCashfreeSubscriptionOrder',
            'summary' => 'Create Cashfree Subscription Payment Order (Rider)',
            'description' => 'Creates a Cashfree PG order for the selected `plan_id` and returns `order_id`, `payment_session_id`, and `environment`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(['plan_id' => ['type' => 'integer']], ['plan_id'], ['plan_id' => 1]),
            'responses' => [
                '201' => $jsonRes('Order created', ['success' => true, 'message' => 'Cashfree payment order created.', 'data' => ['order_id' => 'CF_SUB_2_1700000000_ABC123', 'payment_session_id' => 'session_...', 'environment' => 'SANDBOX']]),
                '401' => $err401,
            ],
        ],
    ],
    '/app/api/rider/subscriptions/verify_payment' => [
        'post' => [
            'tags' => ['Rider App - Subscriptions'],
            'operationId' => 'verifyCashfreeSubscriptionPayment',
            'summary' => 'Verify Cashfree Payment & Activate Subscription (Rider)',
            'description' => 'Verifies `order_id` directly with Cashfree PG API and activates the subscription if `PAID`.',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(['order_id' => ['type' => 'string']], ['order_id'], ['order_id' => 'CF_SUB_2_1700000000_ABC123']),
            'responses' => [
                '200' => $jsonRes('Payment verified', ['success' => true, 'message' => 'Payment verified & subscription activated successfully.', 'data' => ['is_subscribed' => true]]),
                '400' => $err422,
                '401' => $err401,
            ],
        ],
    ],
    '/admin/api/subscriptions/manage_subscriber' => [
        'post' => [
            'tags' => ['Admin App - Subscriptions'],
            'operationId' => 'manageAdminSubscriber',
            'summary' => 'Manually Activate or Cancel Rider Subscription (Admin)',
            'description' => 'Admin can manually `activate` a plan for a rider or `cancel` an active subscription (also sets `is_online = 0`).',
            'security' => [['BearerAuth' => []]],
            'requestBody' => $jsonBody(['rider_id' => ['type' => 'integer'], 'action' => ['type' => 'string'], 'plan_id' => ['type' => 'integer']], ['rider_id', 'action'], ['rider_id' => 2, 'action' => 'activate', 'plan_id' => 1]),
            'responses' => [
                '200' => $jsonRes('Updated', ['success' => true, 'message' => 'Rider subscription cancelled and duty set offline.']),
                '401' => $err401,
            ],
        ],
    ],
];
