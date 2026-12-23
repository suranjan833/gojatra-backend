<?php
/**
 * User App Active Ad Banners List API
 * Endpoint: GET /app/api/user/ads/list?city=Kolkata&placement=home_banner
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/ads_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

try {
    $ads = fetchAdBanners($pdo, false, $_GET);
    sendResponse(true, 'Ad banners fetched successfully.', [
        'ads'   => $ads,
        'count' => count($ads),
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
