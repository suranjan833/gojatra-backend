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
               u.phone AS user_phone
        FROM offer_redemptions r
        JOIN offers_promos op ON r.offer_id = op.id
        JOIN users u ON r.user_id = u.id
        $whereSql
        ORDER BY r.id DESC
        LIMIT 100
    ");
    $stmt->execute($params);
    $rawRows = $stmt->fetchAll();

    // Enrich with ride metadata safely (avoids cross-table collation mix or schema differences)
    $ridesByCode = [];
    $refCodes = array_values(array_unique(array_filter(array_map(
        fn($row) => trim((string)($row['reference_id'] ?? '')),
        $rawRows
    ))));
    if (!empty($refCodes)) {
        try {
            $placeholders = implode(',', array_fill(0, count($refCodes), '?'));
            $rideStmt = $pdo->prepare("SELECT * FROM rides WHERE ride_code IN ($placeholders)");
            $rideStmt->execute($refCodes);
            foreach ($rideStmt->fetchAll() as $rideRow) {
                $codeKey = trim((string)($rideRow['ride_code'] ?? ''));
                if ($codeKey !== '') {
                    $ridesByCode[$codeKey] = $rideRow;
                }
            }
        } catch (Throwable $ignored) {
            // Leave ride enrichment empty if rides schema differs
        }
    }

    $rows = array_map(function ($row) use ($ridesByCode) {
        $ref = trim((string)($row['reference_id'] ?? ''));
        $rd  = ($ref !== '' && isset($ridesByCode[$ref])) ? $ridesByCode[$ref] : null;

        $row['id']                = (int)$row['id'];
        $row['offer_id']          = (int)$row['offer_id'];
        $row['user_id']           = (int)$row['user_id'];
        $row['ride_id']           = $rd && isset($rd['id']) ? (int)$rd['id'] : null;
        $row['ride_vehicle_type'] = $rd['vehicle_type'] ?? null;
        $row['payment_mode']      = $rd['payment_mode'] ?? ($rd['payment_method'] ?? null);
        $row['ride_status']       = $rd['status'] ?? null;
        $row['pickup_address']    = $rd['pickup_address'] ?? null;
        $row['original_amount']   = (float)$row['original_amount'];
        $row['discount_amount']   = (float)$row['discount_amount'];
        $row['final_amount']      = (float)$row['final_amount'];
        return $row;
    }, $rawRows);

    sendResponse(true, 'Offer redemptions fetched successfully.', ['redemptions' => $rows]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
