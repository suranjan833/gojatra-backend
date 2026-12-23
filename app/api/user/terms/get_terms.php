<?php
/**
 * App Fetch Terms & Conditions API (For ALL)
 * Endpoint: GET /app/api/user/terms/get_terms
 * Optional query param: ?id=1
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/terms_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

try {
    $query = $_GET;
    if (empty($query['audience']) && empty($query['id'])) {
        $query['audience'] = 'user';
    }
    $terms = fetchTermsAndConditions($pdo, $query);
    sendResponse(true, 'Terms and conditions fetched successfully.', $terms);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
