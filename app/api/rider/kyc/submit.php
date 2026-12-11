<?php
/**
 * Rider Final KYC Submit API (Sends application to Admin for approval)
 * Endpoint: POST /app/api/rider/kyc/submit
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rider_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];

$progress = getRiderProgress($pdo, $riderId);
if (empty($progress)) {
    sendResponse(false, 'Rider account not found.', null, 404);
}

if ($progress['account_status'] === 'suspended' || $progress['kyc_status'] === 'blocked') {
    sendResponse(false, 'Your rider account is blocked.', null, 403);
}

if (!empty($progress['missing_items']) || !empty($progress['rejected_docs'])) {
    sendResponse(false, 'Please upload all required or rejected documents before submitting.', [
        'missing_items'      => $progress['missing_items'],
        'rejected_docs'      => $progress['rejected_docs'] ?? [],
        'completion_percent' => $progress['completion_percent'],
    ], 422);
}

try {
    $pdo->beginTransaction();

    $pdo->prepare('
        UPDATE rider_profiles
        SET kyc_status = "pending_approval", is_verified = 0, rejection_reason = NULL
        WHERE user_id = ?
    ')->execute([$riderId]);

    $pdo->prepare('
        UPDATE users
        SET status = "pending_approval"
        WHERE id = ? AND role = "rider"
    ')->execute([$riderId]);

    $pdo->commit();

    sendResponse(true, 'KYC submitted successfully. Your application is now under admin review.', [
        'progress' => getRiderProgress($pdo, $riderId),
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
