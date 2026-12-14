<?php
/**
 * Admin Rider Review API (Approve / Reject with Reason / Block / Unblock)
 * Endpoint: POST /admin/api/riders/review
 * Body: {"rider_id": 2, "action": "approve|reject|block|unblock", "reason": "..."}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    authenticate($pdo, 'admin');
    sendResponse(true, 'Standard rider rejection/block reasons.', [
        'rejection_reasons' => [
            'Blurry or unreadable document image',
            'Driving Licence expired or invalid',
            'Vehicle RC does not match vehicle number',
            'Live selfie does not match ID proof',
            'Vehicle insurance policy expired',
            'Invalid or mismatched Aadhaar / PAN card',
        ],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use GET or POST.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

$input        = getJsonInput();
$riderId      = (int)($input['rider_id'] ?? 0);
$action       = trim((string)($input['action'] ?? ''));
$reason       = trim((string)($input['reason'] ?? ''));
$rejectedDocs = is_array($input['rejected_docs'] ?? null) ? $input['rejected_docs'] : [];

$allowedActions = ['approve', 'reject', 'block', 'unblock'];
$errors = [];
if ($riderId <= 0) {
    $errors['rider_id'][] = 'Valid rider_id is required.';
}
if (!in_array($action, $allowedActions, true)) {
    $errors['action'][] = 'Action must be one of: approve, reject, block, unblock.';
}
if (in_array($action, ['reject', 'block'], true) && $reason === '') {
    $errors['reason'][] = 'Reason is required when rejecting or blocking a rider.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    $stmt = $pdo->prepare('
        SELECT u.id, u.status, rp.id AS profile_id, rp.is_verified, rp.kyc_status
        FROM users u
        LEFT JOIN rider_profiles rp ON u.id = rp.user_id
        WHERE u.id = ? AND u.role = "rider"
        LIMIT 1
    ');
    $stmt->execute([$riderId]);
    $rider = $stmt->fetch();

    if (!$rider) {
        sendResponse(false, 'Rider not found.', null, 404);
    }
    if (empty($rider['profile_id'])) {
        sendResponse(false, 'Rider has not completed profile setup yet.', null, 400);
    }

    $pdo->beginTransaction();

    if ($action === 'approve') {
        $pdo->prepare('
            UPDATE rider_profiles
            SET kyc_status = "approved", is_verified = 1, rejection_reason = NULL,
                block_reason = NULL, reviewed_by = ?, reviewed_at = NOW()
            WHERE user_id = ?
        ')->execute([$adminId, $riderId]);

        $pdo->prepare('UPDATE users SET status = "active" WHERE id = ?')->execute([$riderId]);
        $pdo->prepare('UPDATE rider_documents SET status = "approved", rejection_reason = NULL WHERE user_id = ?')->execute([$riderId]);

        $msg = 'Rider approved successfully.';
    } elseif ($action === 'reject') {
        $pdo->prepare('
            UPDATE rider_profiles
            SET kyc_status = "rejected", is_verified = 0, is_online = 0,
                rejection_reason = ?, reviewed_by = ?, reviewed_at = NOW()
            WHERE user_id = ?
        ')->execute([$reason, $adminId, $riderId]);

        $pdo->prepare('UPDATE users SET status = "pending_approval" WHERE id = ?')->execute([$riderId]);

        $validTypes = ['dl', 'rc', 'id_proof', 'insurance', 'other'];
        $targetDocs = array_values(array_intersect($rejectedDocs, $validTypes));

        if (!empty($targetDocs)) {
            $placeholders = implode(',', array_fill(0, count($targetDocs), '?'));
            $params = array_merge([$reason, $riderId], $targetDocs);
            $pdo->prepare("UPDATE rider_documents SET status = 'rejected', rejection_reason = ? WHERE user_id = ? AND doc_type IN ($placeholders)")
                ->execute($params);
        } else {
            $pdo->prepare('UPDATE rider_documents SET status = "rejected", rejection_reason = ? WHERE user_id = ? AND status = "pending"')
                ->execute([$reason, $riderId]);
        }

        if (in_array('selfie', $rejectedDocs, true)) {
            $pdo->prepare('UPDATE rider_profiles SET selfie_path = NULL WHERE user_id = ?')->execute([$riderId]);
        }

        $msg = 'Rider application rejected.';
    } elseif ($action === 'block') {
        $pdo->prepare('
            UPDATE rider_profiles
            SET kyc_status = "blocked", is_online = 0,
                block_reason = ?, reviewed_by = ?, reviewed_at = NOW()
            WHERE user_id = ?
        ')->execute([$reason, $adminId, $riderId]);

        $pdo->prepare('UPDATE users SET status = "suspended" WHERE id = ?')->execute([$riderId]);

        $msg = 'Rider blocked successfully.';
    } else {
        // unblock: restore approved/active if previously verified or all required docs are approved
        $docStmt = $pdo->prepare('
            SELECT COUNT(DISTINCT doc_type)
            FROM rider_documents
            WHERE user_id = ? AND doc_type IN ("dl", "rc", "id_proof", "insurance") AND status = "approved"
        ');
        $docStmt->execute([$riderId]);
        $approvedRequiredCount = (int)$docStmt->fetchColumn();

        $wasVerified = ((int)$rider['is_verified'] === 1) || ($approvedRequiredCount >= 4);
        $newKyc = $wasVerified ? 'approved' : 'pending_approval';
        $newStatus = $wasVerified ? 'active' : 'pending_approval';
        $newVerified = $wasVerified ? 1 : 0;

        $pdo->prepare('
            UPDATE rider_profiles
            SET kyc_status = ?, is_verified = ?, block_reason = NULL, reviewed_by = ?, reviewed_at = NOW()
            WHERE user_id = ?
        ')->execute([$newKyc, $newVerified, $adminId, $riderId]);

        $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $riderId]);

        $msg = 'Rider unblocked successfully.';
    }

    $pdo->commit();

    sendResponse(true, $msg, [
        'rider_id' => $riderId,
        'action'   => $action,
        'reason'   => $reason !== '' ? $reason : null,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
