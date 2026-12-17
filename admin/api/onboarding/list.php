<?php
/**
 * Admin Fetch User Onboarding Screens API
 * Endpoint: GET /admin/api/onboarding/list
 * Optional query params: ?id=1, ?include_inactive=1
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/onboarding_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'admin');

try {
    $screens = fetchOnboardingScreens($pdo, true, $_GET);
    sendResponse(true, 'Onboarding screens fetched successfully.', $screens);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
