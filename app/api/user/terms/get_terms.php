<?php
/**
 * App Fetch Terms & Conditions API (User / Rider App)
 * Endpoint: GET /app/api/user/terms/get
 * Optional query params: ?audience=user|rider|all, ?id=1
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/terms_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

try {
    $terms = fetchTermsAndConditions($pdo, false, $_GET);
    sendResponse(true, 'Terms and conditions fetched successfully.', $terms);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
