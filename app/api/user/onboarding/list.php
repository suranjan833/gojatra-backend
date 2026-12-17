<?php
/**
 * User App Fetch Onboarding Screens API (User App Only)
 * Endpoint: GET /app/api/user/onboarding/list
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/onboarding_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

try {
    $screens = fetchOnboardingScreens($pdo, false, $_GET);
    sendResponse(true, 'Onboarding screens fetched successfully.', $screens);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
