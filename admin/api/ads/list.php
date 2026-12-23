<?php
/**
 * Admin List Ad Banners API
 * Endpoint: GET /admin/api/ads/list
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/ads_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'admin');

try {
    $ads = fetchAdBanners($pdo, true, $_GET);
    sendResponse(true, 'Ad banners fetched successfully.', [
        'ads'   => $ads,
        'count' => count($ads),
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
