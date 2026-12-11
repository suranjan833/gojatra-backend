<?php
/**
 * App Fetch Dynamic Vehicle Categories API (Public for User & Rider Apps)
 * Endpoint: GET /app/api/vehicles/list
 * Optional query param: ?exclude_coming_soon=1
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/vehicle_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

try {
    $categories = fetchVehicleCategories($pdo, false, $_GET);
    sendResponse(true, 'Vehicle categories fetched successfully.', $categories);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
