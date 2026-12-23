<?php
/**
 * User App Ad Banner Impression / Click Tracking API
 * Endpoint: POST /app/api/user/ads/track
 * Body: {"ad_id": 1, "event": "impression"|"click"}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/ads_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$input = getJsonInput();
$adId  = (int)($input['ad_id'] ?? $input['id'] ?? 0);
$event = strtolower(trim((string)($input['event'] ?? 'impression')));

if ($adId <= 0 || !in_array($event, ['impression', 'click'], true)) {
    sendResponse(false, 'Valid ad_id and event (impression|click) are required.', null, 422);
}

try {
    $updated = trackAdEvent($pdo, $adId, $event);
    if ($updated === null) {
        sendResponse(false, 'Ad banner not found.', null, 404);
    }
    sendResponse(true, 'Ad event recorded.', [
        'ad_id'             => $updated['id'],
        'impressions_count' => $updated['impressions_count'],
        'clicks_count'      => $updated['clicks_count'],
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
