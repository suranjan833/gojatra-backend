<?php
/**
 * Admin Pincode Geo-fence Controls API
 * Endpoint: GET / POST / DELETE /admin/api/cities/pincodes
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/city_helper.php';

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST', 'PUT', 'DELETE'], true)) {
    sendResponse(false, 'Method not allowed.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

try {
    ensurePincodesTable($pdo);

    if ($method === 'GET') {
        $city = trim((string)($_GET['city'] ?? ''));
        if ($city !== '') {
            $stmt = $pdo->prepare('SELECT * FROM service_pincodes WHERE LOWER(city) = LOWER(?) ORDER BY pincode ASC');
            $stmt->execute([$city]);
        } else {
            $stmt = $pdo->query('SELECT * FROM service_pincodes ORDER BY city ASC, pincode ASC');
        }
        $rows = array_map('formatPincodeRow', $stmt->fetchAll());
        sendResponse(true, 'Pincodes fetched successfully.', ['pincodes' => $rows]);
    }

    $input = getJsonInput();

    if ($method === 'DELETE') {
        $id = (int)($input['id'] ?? $_GET['id'] ?? 0);
        if ($id <= 0) {
            sendResponse(false, 'Valid pincode id is required.', null, 422);
        }
        $pdo->prepare('DELETE FROM service_pincodes WHERE id = ?')->execute([$id]);
        sendResponse(true, 'Pincode removed successfully.', ['id' => $id]);
    }

    $city     = trim((string)($input['city'] ?? ''));
    $pincode  = preg_replace('/\D+/', '', trim((string)($input['pincode'] ?? '')));
    $areaName = trim((string)($input['area_name'] ?? ''));
    $isActive = isset($input['is_active']) ? (int)filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN) : 1;

    if ($city === '' || !preg_match('/^\d{6}$/', $pincode)) {
        sendResponse(false, 'Valid city and 6-digit pincode are required.', null, 422);
    }

    $pdo->prepare('
        INSERT INTO service_pincodes (city, pincode, area_name, is_active, created_by)
        VALUES (?, ?, NULLIF(?, ""), ?, ?)
        ON DUPLICATE KEY UPDATE
            area_name = COALESCE(NULLIF(VALUES(area_name), ""), area_name),
            is_active = VALUES(is_active)
    ')->execute([$city, $pincode, $areaName, $isActive, $adminId]);

    $fetch = $pdo->prepare('SELECT * FROM service_pincodes WHERE city = ? AND pincode = ? LIMIT 1');
    $fetch->execute([$city, $pincode]);

    sendResponse(true, "Pincode {$pincode} updated successfully.", formatPincodeRow($fetch->fetch()));
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
