<?php
/**
 * Admin Ratings & Reviews Moderation API
 * Endpoint: GET    /admin/api/reviews/list  (?role=user|rider&rating=5&search=...)
 *           DELETE /admin/api/reviews/list  {"id": 1}
 *           POST   /admin/api/reviews/list  {"action": "delete", "id": 1}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/review_helper.php';

$method = $_SERVER['REQUEST_METHOD'];
authenticate($pdo, 'admin');

try {
    ensureReviewSchema($pdo);

    if ($method === 'DELETE' || ($method === 'POST' && strtolower((string)(getJsonInput()['action'] ?? '')) === 'delete')) {
        $input = getJsonInput();
        $id = (int)($input['id'] ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            sendResponse(false, 'Valid review id is required.', null, 422);
        }

        $rowStmt = $pdo->prepare('SELECT id, reviewee_id, reviewee_role FROM ride_reviews WHERE id = ? LIMIT 1');
        $rowStmt->execute([$id]);
        $target = $rowStmt->fetch();
        if (!$target) {
            sendResponse(false, 'Review not found.', null, 404);
        }

        $pdo->prepare('DELETE FROM ride_reviews WHERE id = ?')->execute([$id]);
        recalculateDynamicRatings($pdo, (int)$target['reviewee_id'], (string)$target['reviewee_role']);

        sendResponse(true, 'Review deleted and dynamic rating recalculated.');
    }

    if ($method !== 'GET') {
        sendResponse(false, 'Method not allowed.', null, 405);
    }

    $where  = [];
    $params = [];

    $roleFilter = strtolower(trim((string)($_GET['role'] ?? '')));
    if (in_array($roleFilter, ['user', 'rider'], true)) {
        $where[]  = 'rr.reviewee_role = ?';
        $params[] = $roleFilter;
    }

    if (!empty($_GET['rating']) && is_numeric($_GET['rating'])) {
        $where[]  = 'rr.rating = ?';
        $params[] = (int)$_GET['rating'];
    }

    if (!empty($_GET['search'])) {
        $q = '%' . trim((string)$_GET['search']) . '%';
        $where[]  = '(rr.review LIKE ? OR rr.tags LIKE ? OR r.ride_code LIKE ? OR rev_u.name LIKE ? OR tgt_u.name LIKE ?)';
        array_push($params, $q, $q, $q, $q, $q);
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare("
        SELECT rr.*,
               r.ride_code, r.vehicle_type, r.pickup_address, r.drop_address, r.estimated_fare, r.final_fare,
               rev_u.name AS reviewer_name, rev_u.phone AS reviewer_phone,
               tgt_u.name AS reviewee_name, tgt_u.phone AS reviewee_phone, tgt_u.rating AS reviewee_current_rating
        FROM ride_reviews rr
        LEFT JOIN rides r ON rr.ride_id = r.id
        LEFT JOIN users rev_u ON rr.reviewer_id = rev_u.id
        LEFT JOIN users tgt_u ON rr.reviewee_id = tgt_u.id
        $whereSql
        ORDER BY rr.id DESC
        LIMIT 200
    ");
    $stmt->execute($params);

    $reviews = array_map(function ($row) {
        return [
            'id'                      => (int)$row['id'],
            'ride_id'                 => (int)$row['ride_id'],
            'ride_code'               => (string)($row['ride_code'] ?? ('GJ-' . $row['ride_id'])),
            'vehicle_type'            => (string)($row['vehicle_type'] ?? ''),
            'pickup_address'          => (string)($row['pickup_address'] ?? ''),
            'drop_address'            => (string)($row['drop_address'] ?? ''),
            'fare'                    => (float)($row['final_fare'] ?? $row['estimated_fare'] ?? 0),
            'reviewer_id'             => (int)$row['reviewer_id'],
            'reviewer_role'           => (string)$row['reviewer_role'],
            'reviewer_name'           => (string)($row['reviewer_name'] ?? 'Unknown'),
            'reviewer_phone'          => (string)($row['reviewer_phone'] ?? ''),
            'reviewee_id'             => (int)$row['reviewee_id'],
            'reviewee_role'           => (string)$row['reviewee_role'],
            'reviewee_name'           => (string)($row['reviewee_name'] ?? 'Unknown'),
            'reviewee_phone'          => (string)($row['reviewee_phone'] ?? ''),
            'reviewee_current_rating' => (float)($row['reviewee_current_rating'] ?? 5.0),
            'rating'                  => (int)$row['rating'],
            'review'                  => (string)($row['review'] ?? ''),
            'tags'                    => (string)($row['tags'] ?? ''),
            'created_at'              => (string)($row['created_at'] ?? ''),
        ];
    }, $stmt->fetchAll());

    $summaryStmt = $pdo->query('
        SELECT
            COUNT(*) AS total_reviews,
            ROUND(COALESCE(AVG(rating), 5.00), 2) AS overall_avg,
            SUM(CASE WHEN reviewee_role = "rider" THEN 1 ELSE 0 END) AS captain_reviews,
            ROUND(COALESCE(AVG(CASE WHEN reviewee_role = "rider" THEN rating END), 5.00), 2) AS captain_avg,
            SUM(CASE WHEN reviewee_role = "user" THEN 1 ELSE 0 END) AS customer_reviews,
            ROUND(COALESCE(AVG(CASE WHEN reviewee_role = "user" THEN rating END), 5.00), 2) AS customer_avg
        FROM ride_reviews
    ');
    $sum = $summaryStmt ? $summaryStmt->fetch() : [];

    sendResponse(true, 'Reviews fetched successfully.', [
        'summary' => [
            'total_reviews'    => (int)($sum['total_reviews'] ?? 0),
            'overall_avg'      => (float)($sum['overall_avg'] ?? 5.00),
            'captain_reviews'  => (int)($sum['captain_reviews'] ?? 0),
            'captain_avg'      => (float)($sum['captain_avg'] ?? 5.00),
            'customer_reviews' => (int)($sum['customer_reviews'] ?? 0),
            'customer_avg'     => (float)($sum['customer_avg'] ?? 5.00),
        ],
        'reviews' => $reviews,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
