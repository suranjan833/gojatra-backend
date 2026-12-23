<?php
/**
 * Admin Fetch All Ride Bookings API
 * Endpoint: GET /admin/api/rides/list
 * Optional: ?status=searching|accepted|in_progress|completed|cancelled, ?trip_scope=local|outstation, ?vehicle_type=
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/review_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'admin');

try {
    ensureReviewSchema($pdo);
    $where  = [];
    $params = [];

    if (!empty($_GET['status'])) {
        $where[]  = 'r.status = ?';
        $params[] = trim((string)$_GET['status']);
    }
    if (!empty($_GET['trip_scope']) && in_array($_GET['trip_scope'], ['local', 'outstation'], true)) {
        $where[]  = 'r.trip_scope = ?';
        $params[] = $_GET['trip_scope'];
    }
    if (!empty($_GET['vehicle_type'])) {
        $where[]  = 'r.vehicle_type = ?';
        $params[] = trim((string)$_GET['vehicle_type']);
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare("
        SELECT r.*,
               cu.name AS customer_name, cu.phone AS customer_phone, COALESCE(cu.rating, 5.00) AS customer_rating,
               ru.name AS rider_name, ru.phone AS rider_phone,
               rr_u.rating AS user_given_rating, rr_u.review AS user_given_review, rr_u.tags AS user_given_tags,
               rr_r.rating AS rider_given_rating, rr_r.review AS rider_given_review, rr_r.tags AS rider_given_tags
        FROM rides r
        JOIN users cu ON r.user_id = cu.id
        LEFT JOIN users ru ON r.rider_id = ru.id
        LEFT JOIN ride_reviews rr_u ON rr_u.ride_id = r.id AND rr_u.reviewer_role = 'user'
        LEFT JOIN ride_reviews rr_r ON rr_r.ride_id = r.id AND rr_r.reviewer_role = 'rider'
        $whereSql
        ORDER BY r.id DESC
        LIMIT 100
    ");
    $stmt->execute($params);

    $rides = array_map(function ($row) {
        $row['id']                  = (int)$row['id'];
        $row['user_id']             = (int)$row['user_id'];
        $row['rider_id']            = $row['rider_id'] !== null ? (int)$row['rider_id'] : null;
        $row['distance_km']         = (float)$row['distance_km'];
        $row['estimated_fare']      = (float)$row['estimated_fare'];
        $row['final_fare']          = $row['final_fare'] !== null ? (float)$row['final_fare'] : null;
        $row['customer_rating']     = (float)($row['customer_rating'] ?? 5.00);
        $row['user_given_rating']   = $row['user_given_rating'] !== null ? (int)$row['user_given_rating'] : null;
        $row['rider_given_rating']  = $row['rider_given_rating'] !== null ? (int)$row['rider_given_rating'] : null;
        return $row;
    }, $stmt->fetchAll());

    sendResponse(true, 'Rides fetched successfully.', ['rides' => $rides]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
