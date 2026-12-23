<?php
/**
 * Rider Current, Queued & Past Subscriptions API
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
    $subState = getRiderSubscriptionState($pdo, $riderId);

    $stmt = $pdo->prepare('
        SELECT rs.*, sp.plan_code, vc.name AS vehicle_name
        FROM rider_subscriptions rs
        LEFT JOIN subscription_plans sp ON rs.plan_id = sp.id
        LEFT JOIN vehicle_categories vc ON rs.vehicle_type = vc.slug
        WHERE rs.rider_id = ? AND (rs.status != "active" OR rs.expires_at <= NOW())
        ORDER BY rs.id DESC
        LIMIT 20
    ');
    $stmt->execute([$riderId]);

    $history = array_map('formatRiderSubscriptionItem', $stmt->fetchAll());

    sendResponse(true, 'Rider subscription details fetched.', [
        'is_subscribed'           => $subState['has_active_subscription'],
        'is_free_trial_active'    => !empty($subState['is_free_trial_active']),
        'trial_status'            => $subState['trial_status'] ?? null,
        'subscription_status'     => $subState['subscription_status'],
        'active_subscription'     => $subState['active_subscription'],
        'queued_subscriptions'    => $subState['queued_subscriptions'],
        'queued_count'            => $subState['queued_count'],
        'max_queued_passes'       => $subState['max_queued_passes'] ?? MAX_QUEUED_SUBSCRIPTIONS,
        'can_queue_more'          => $subState['can_queue_more'] ?? true,
        'overall_expires_at'      => $subState['overall_expires_at'],
        'total_remaining_seconds' => $subState['total_remaining_seconds'],
        'total_remaining_days'    => $subState['total_remaining_days'],
        'expiring_soon'           => $subState['expiring_soon'],
        'expiry_warning_seconds'  => $subState['expiry_warning_seconds'],
        'has_ongoing_ride'        => $subState['has_ongoing_ride'],
        'can_accept_new_rides'    => $subState['can_accept_new_rides'],
        'history'                 => $history,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
