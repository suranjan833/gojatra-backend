<?php
/**
 * Admin Fetch Terms & Conditions API
 * Endpoint: GET /admin/api/terms/list
 * Optional query params: ?id=1, ?audience=all|user|rider, ?include_inactive=1
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/terms_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'admin');

try {
    $terms = fetchTermsAndConditions($pdo, true, $_GET);
    sendResponse(true, 'Terms and conditions fetched successfully.', $terms);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
