<?php
/**
 * Admin Offer Redemptions List API
 * Endpoint: GET /admin/api/offers/redemptions
 * Optional query params: ?offer_id=1, ?user_role=user|rider
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'admin');

try {
    $where  = [];
    $params = [];

    if (!empty($_GET['offer_id'])) {
        $where[]  = 'r.offer_id = ?';
        $params[] = (int)$_GET['offer_id'];
    }
    if (!empty($_GET['user_role']) && in_array($_GET['user_role'], ['user', 'rider'], true)) {
        $where[]  = 'r.user_role = ?';
        $params[] = $_GET['user_role'];
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare("
        SELECT r.*,
               op.code AS promo_code,
               op.title AS offer_title,
               op.vehicle_type AS offer_vehicle_type,
               u.name AS user_name,
               u.phone AS user_phone,
               rd.id AS ride_id,
               rd.vehicle_type AS ride_vehicle_type,
               rd.payment_mode AS payment_mode,
               rd.status AS ride_status,
               rd.pickup_address AS pickup_address
        FROM offer_redemptions r
        JOIN offers_promos op ON r.offer_id = op.id
        JOIN users u ON r.user_id = u.id
        LEFT JOIN rides rd ON r.reference_id IS NOT NULL AND r.reference_id = rd.ride_code
        $whereSql
        ORDER BY r.id DESC
        LIMIT 100
    ");
    $stmt->execute($params);

    $rows = array_map(function ($row) {
        $row['id']              = (int)$row['id'];
        $row['offer_id']        = (int)$row['offer_id'];
        $row['user_id']         = (int)$row['user_id'];
        $row['ride_id']         = isset($row['ride_id']) ? (int)$row['ride_id'] : null;
        $row['original_amount'] = (float)$row['original_amount'];
        $row['discount_amount'] = (float)$row['discount_amount'];
        $row['final_amount']    = (float)$row['final_amount'];
        return $row;
    }, $stmt->fetchAll());

    sendResponse(true, 'Offer redemptions fetched successfully.', ['redemptions' => $rows]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
