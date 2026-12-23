<?php
/**
 * Rider Insurance & Coverage Details API
 * Endpoint: GET /app/api/rider/insurance/details
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/insurance_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];

try {
    $details = getRiderInsuranceDetails($pdo, $riderId);
    sendResponse(true, 'Insurance coverage fetched.', $details);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
