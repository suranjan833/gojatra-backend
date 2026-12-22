<?php
/**
 * Admin Fetch Vehicle Categories API
 * Endpoint: GET /admin/api/vehicles/list
 * Optional query params: ?id=1, ?include_inactive=1, ?exclude_coming_soon=1
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/vehicle_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'admin');

try {
    $categories = fetchVehicleCategories($pdo, true, $_GET);
    sendResponse(true, 'Vehicle categories fetched successfully.', $categories);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
