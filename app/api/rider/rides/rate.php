<?php
/**
 * Rider App: Submit Rating & Review for Passenger after Ride Completion
 * Endpoint: POST /app/api/rider/rides/rate
 * Body: {"ride_id": 9, "rating": 5, "review": "Polite passenger", "tags": ["Punctual", "Respectful"]}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/review_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$auth    = authenticate($pdo, 'rider');
$riderId = (int)$auth['user_id'];
$input   = getJsonInput();

$rideId = (int)($input['ride_id'] ?? 0);
$rating = (int)($input['rating'] ?? 0);
$review = trim((string)($input['review'] ?? ''));
$tags   = formatReviewTagsInput($input['tags'] ?? '');

if ($rideId <= 0) {
    sendResponse(false, 'Valid ride_id is required.', null, 422);
}
if ($rating < 1 || $rating > 5) {
    sendResponse(false, 'Rating must be between 1 and 5 stars.', null, 422);
}

try {
    ensureReviewSchema($pdo);

    $stmt = $pdo->prepare('SELECT id, user_id, rider_id, status FROM rides WHERE id = ? AND rider_id = ? LIMIT 1');
    $stmt->execute([$rideId, $riderId]);
    $ride = $stmt->fetch();

    if (!$ride) {
        sendResponse(false, 'Assigned ride not found.', null, 404);
    }
    if (strtolower((string)$ride['status']) !== 'completed') {
        sendResponse(false, 'You can rate the passenger only after completing the trip.', null, 422);
    }
    $userId = (int)($ride['user_id'] ?? 0);
    if ($userId <= 0) {
        sendResponse(false, 'Passenger record not found.', null, 422);
    }

    $pdo->prepare('
        INSERT INTO ride_reviews (ride_id, reviewer_id, reviewer_role, reviewee_id, reviewee_role, rating, review, tags)
        VALUES (?, ?, "rider", ?, "user", ?, NULLIF(?, ""), NULLIF(?, ""))
        ON DUPLICATE KEY UPDATE
            rating = VALUES(rating),
            review = VALUES(review),
            tags   = VALUES(tags)
    ')->execute([$rideId, $riderId, $userId, $rating, $review, $tags]);

    $stats = recalculateDynamicRatings($pdo, $userId, 'user');

    sendResponse(true, 'Passenger rating saved!', [
        'ride_id'      => $rideId,
        'rating'       => $rating,
        'review'       => $review,
        'tags'         => $tags,
        'user_rating'  => $stats['average_rating'],
        'review_count' => $stats['review_count'],
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
