<?php
/**
 * Admin Rider Review API (Rider & Per-Document Approve / Reject / Delete / Block / Unblock)
 * Endpoint: POST /admin/api/riders/review
 * Body:
 *   Rider-level: {"rider_id": 2, "action": "approve|reject|block|unblock", "reason": "...", "rejected_docs": ["dl"], "approve_all_docs": false}
 *   Doc-level:   {"rider_id": 2, "action": "approve_doc|reject_doc|delete_doc", "doc_id": 10, "doc_type": "dl", "reason": "..."}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/rider_helper.php';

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

$input          = getJsonInput();
$riderId        = (int)($input['rider_id'] ?? 0);
$action         = trim((string)($input['action'] ?? ''));
$reason         = trim((string)($input['reason'] ?? ''));
$docId          = (int)($input['doc_id'] ?? 0);
$docType        = trim((string)($input['doc_type'] ?? $input['type'] ?? ''));
$rejectedDocs   = is_array($input['rejected_docs'] ?? null) ? $input['rejected_docs'] : [];
$rejectedDocIds = is_array($input['rejected_doc_ids'] ?? null)
    ? array_values(array_filter(array_map('intval', $input['rejected_doc_ids']), fn($id) => $id > 0))
    : [];
$approveAllDocs = filter_var($input['approve_all_docs'] ?? false, FILTER_VALIDATE_BOOLEAN);

$allowedActions = ['approve', 'reject', 'block', 'unblock', 'approve_doc', 'reject_doc', 'delete_doc'];
$isDocAction    = in_array($action, ['approve_doc', 'reject_doc', 'delete_doc'], true);

$errors = [];
if ($riderId <= 0) {
    $errors['rider_id'][] = 'Valid rider_id is required.';
}
if (!in_array($action, $allowedActions, true)) {
    $errors['action'][] = 'Action must be one of: approve, reject, block, unblock, approve_doc, reject_doc, delete_doc.';
}
if (in_array($action, ['reject', 'block', 'reject_doc'], true) && $reason === '') {
    $errors['reason'][] = 'Reason is required when rejecting or blocking.';
}
if ($isDocAction && $docId <= 0 && $docType === '') {
    $errors['doc_id'][] = 'Either doc_id or doc_type is required for document actions.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    $stmt = $pdo->prepare('
        SELECT u.id, u.status, rp.id AS profile_id, rp.is_verified, rp.kyc_status, rp.selfie_path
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

    if ($action === 'approve_doc' || $action === 'reject_doc') {
        $targetRows = [];
        if ($docId > 0) {
            $dStmt = $pdo->prepare('SELECT id, doc_type, doc_label FROM rider_documents WHERE id = ? AND user_id = ? LIMIT 1');
            $dStmt->execute([$docId, $riderId]);
            $row = $dStmt->fetch();
            if ($row) {
                $targetRows[] = $row;
            }
        } else {
            $dStmt = $pdo->prepare('SELECT id, doc_type, doc_label FROM rider_documents WHERE user_id = ? AND doc_type = ?');
            $dStmt->execute([$riderId, $docType]);
            $targetRows = $dStmt->fetchAll();
        }

        if (empty($targetRows)) {
            sendResponse(false, 'Document not found for this rider.', null, 404);
        }

        $targetIds = array_column($targetRows, 'id');
        $placeholders = implode(',', array_fill(0, count($targetIds), '?'));

        $pdo->beginTransaction();

        if ($action === 'approve_doc') {
            $pdo->prepare("UPDATE rider_documents SET status = 'approved', rejection_reason = NULL WHERE id IN ($placeholders)")
                ->execute($targetIds);
            $msg = 'Document approved successfully.';
        } else {
            $params = array_merge([$reason], $targetIds);
            $pdo->prepare("UPDATE rider_documents SET status = 'rejected', rejection_reason = ? WHERE id IN ($placeholders)")
                ->execute($params);

            $pdo->prepare('
                UPDATE rider_profiles
                SET kyc_status = "rejected", is_verified = 0, is_online = 0,
                    rejection_reason = ?, reviewed_by = ?, reviewed_at = NOW()
                WHERE user_id = ?
            ')->execute([$reason, $adminId, $riderId]);
            $pdo->prepare('UPDATE users SET status = "pending_approval" WHERE id = ?')->execute([$riderId]);

            $msg = 'Document rejected successfully.';
        }

        $pdo->commit();

        $summary = getRiderKycReviewSummary($pdo, $riderId);
        $docsStmt = $pdo->prepare('
            SELECT id, doc_type, doc_label, doc_number, file_path, expiry_date, status, rejection_reason, created_at
            FROM rider_documents
            WHERE user_id = ?
            ORDER BY id DESC
        ');
        $docsStmt->execute([$riderId]);
        $docs = array_map(function ($d) {
            $d['id'] = (int)$d['id'];
            $d['is_verified'] = ($d['status'] === 'approved');
            return $d;
        }, $docsStmt->fetchAll());

        sendResponse(true, $msg, [
            'rider_id'    => $riderId,
            'action'      => $action,
            'doc_id'      => $docId > 0 ? $docId : null,
            'doc_type'    => $docType !== '' ? $docType : $targetRows[0]['doc_type'],
            'reason'      => $reason !== '' ? $reason : null,
            'doc_summary' => $summary,
            'documents'   => $docs,
        ]);
    }

    if ($action === 'delete_doc') {
        $pdo->beginTransaction();

        $deletedRequired = false;
        if ($docType === 'selfie') {
            if (empty($rider['selfie_path'])) {
                $pdo->rollBack();
                sendResponse(false, 'Rider selfie not found.', null, 404);
            }
            deleteRiderUploadedFile($rider['selfie_path']);
            $pdo->prepare('UPDATE rider_profiles SET selfie_path = NULL WHERE user_id = ?')->execute([$riderId]);
            $deletedRequired = true;
        } else {
            if ($docId > 0) {
                $dStmt = $pdo->prepare('SELECT id, doc_type, file_path FROM rider_documents WHERE id = ? AND user_id = ? LIMIT 1');
                $dStmt->execute([$docId, $riderId]);
                $rows = $dStmt->fetchAll();
            } else {
                $dStmt = $pdo->prepare('SELECT id, doc_type, file_path FROM rider_documents WHERE user_id = ? AND doc_type = ?');
                $dStmt->execute([$riderId, $docType]);
                $rows = $dStmt->fetchAll();
            }

            if (empty($rows)) {
                $pdo->rollBack();
                sendResponse(false, 'Document not found for this rider.', null, 404);
            }

            foreach ($rows as $row) {
                deleteRiderUploadedFile($row['file_path']);
                if (in_array($row['doc_type'], REQUIRED_RIDER_DOCS, true)) {
                    $deletedRequired = true;
                }
            }

            $ids = array_column($rows, 'id');
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $pdo->prepare("DELETE FROM rider_documents WHERE id IN ($placeholders)")->execute($ids);
        }

        if ($deletedRequired) {
            $newKyc = $reason !== '' ? 'rejected' : 'incomplete';
            $pdo->prepare('
                UPDATE rider_profiles
                SET kyc_status = ?, is_verified = 0, is_online = 0,
                    rejection_reason = NULLIF(?, ""), reviewed_by = ?, reviewed_at = NOW()
                WHERE user_id = ?
            ')->execute([$newKyc, $reason, $adminId, $riderId]);
            $pdo->prepare('UPDATE users SET status = "pending_approval" WHERE id = ?')->execute([$riderId]);
        }

        $pdo->commit();

        sendResponse(true, 'Document removed successfully.', [
            'rider_id'    => $riderId,
            'action'      => 'delete_doc',
            'doc_id'      => $docId > 0 ? $docId : null,
            'doc_type'    => $docType !== '' ? $docType : null,
            'doc_summary' => getRiderKycReviewSummary($pdo, $riderId),
        ]);
    }

    if ($action === 'approve') {
        $summary = getRiderKycReviewSummary($pdo, $riderId);
        if (!$summary['has_selfie'] || !$summary['all_required_uploaded']) {
            sendResponse(false, 'Cannot approve rider: selfie or required KYC documents are missing.', [
                'doc_summary' => $summary,
            ], 422);
        }
        if (!empty($summary['rejected_docs'])) {
            sendResponse(false, 'Cannot approve rider: rejected documents must be re-uploaded and approved first.', [
                'doc_summary' => $summary,
            ], 422);
        }
        if (!empty($summary['pending_docs']) && !$approveAllDocs) {
            sendResponse(false, 'Cannot approve rider: all documents must be reviewed and approved first (or pass approve_all_docs: true).', [
                'doc_summary' => $summary,
            ], 422);
        }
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

        if (!empty($rejectedDocIds)) {
            $placeholders = implode(',', array_fill(0, count($rejectedDocIds), '?'));
            $params = array_merge([$reason, $riderId], $rejectedDocIds);
            $pdo->prepare("UPDATE rider_documents SET status = 'rejected', rejection_reason = ? WHERE user_id = ? AND id IN ($placeholders)")
                ->execute($params);
        }
        if (!empty($targetDocs)) {
            $placeholders = implode(',', array_fill(0, count($targetDocs), '?'));
            $params = array_merge([$reason, $riderId], $targetDocs);
            $pdo->prepare("UPDATE rider_documents SET status = 'rejected', rejection_reason = ? WHERE user_id = ? AND doc_type IN ($placeholders)")
                ->execute($params);
        }
        if (empty($rejectedDocIds) && empty($targetDocs)) {
            $pdo->prepare('UPDATE rider_documents SET status = "rejected", rejection_reason = ? WHERE user_id = ? AND status = "pending"')
                ->execute([$reason, $riderId]);
        }

        if (in_array('selfie', $rejectedDocs, true)) {
            deleteRiderUploadedFile($rider['selfie_path']);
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
        'rider_id'    => $riderId,
        'action'      => $action,
        'reason'      => $reason !== '' ? $reason : null,
        'doc_summary' => getRiderKycReviewSummary($pdo, $riderId),
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
