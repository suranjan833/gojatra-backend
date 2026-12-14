<?php
/**
 * Rider Current & Past Subscriptions API
 * Endpoint: GET /app/api/rider/subscriptions/my_subscription
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/subscription_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];

try {
    syncExpiredSubscriptions($pdo);

    $stmt = $pdo->prepare('
        SELECT rs.*, sp.plan_code, vc.name AS vehicle_name
        FROM rider_subscriptions rs
        LEFT JOIN subscription_plans sp ON rs.plan_id = sp.id
        LEFT JOIN vehicle_categories vc ON rs.vehicle_type = vc.slug
        WHERE rs.rider_id = ?
        ORDER BY rs.id DESC
        LIMIT 20
    ');
    $stmt->execute([$riderId]);

    $active  = null;
    $history = [];

    foreach ($stmt->fetchAll() as $row) {
        $remSec = $row['status'] === 'active' ? max(0, strtotime($row['expires_at']) - time()) : 0;
        $item = [
            'id'                => (int)$row['id'],
            'subscription_code' => $row['subscription_code'],
            'plan_id'           => (int)$row['plan_id'],
            'plan_code'         => $row['plan_code'],
            'vehicle_type'      => $row['vehicle_type'],
            'vehicle_name'      => $row['vehicle_name'] ?? ucfirst($row['vehicle_type']),
            'amount_paid'       => (float)$row['amount_paid'],
            'payment_mode'      => $row['payment_mode'],
            'txn_reference'     => $row['txn_reference'],
            'duration_days'     => (int)$row['duration_days'],
            'starts_at'         => $row['starts_at'],
            'expires_at'        => $row['expires_at'],
            'remaining_seconds' => $remSec,
            'remaining_days'    => $row['status'] === 'active' ? (int)ceil($remSec / 86400) : 0,
            'status'            => $row['status'],
        ];

        if ($active === null && $row['status'] === 'active') {
            $active = $item;
        } else {
            $history[] = $item;
        }
    }

    sendResponse(true, 'Rider subscription details fetched.', [
        'is_subscribed'       => $active !== null,
        'active_subscription' => $active,
        'history'             => $history,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
