<?php
/**
 * Admin Delete Specific Rider Document API (Admin Only)
 * Endpoint: DELETE or POST /admin/api/riders/delete_document
 * Body or query: {"rider_id": 2, "doc_id": 10, "doc_type": "dl", "reason": "..."}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/rider_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['DELETE', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use DELETE or POST.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

$input   = getJsonInput();
$riderId = (int)($input['rider_id'] ?? $_GET['rider_id'] ?? 0);
$docId   = (int)($input['doc_id'] ?? $_GET['doc_id'] ?? 0);
$docType = trim((string)($input['doc_type'] ?? $input['type'] ?? $_GET['doc_type'] ?? ''));
$reason  = trim((string)($input['reason'] ?? $_GET['reason'] ?? ''));

$errors = [];
if ($riderId <= 0) {
    $errors['rider_id'][] = 'Valid rider_id is required.';
}
if ($docId <= 0 && $docType === '') {
    $errors['doc_id'][] = 'Either doc_id or doc_type is required.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    $stmt = $pdo->prepare('
        SELECT u.id, rp.id AS profile_id, rp.selfie_path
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

    if ($deletedRequired && !empty($rider['profile_id'])) {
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

    sendResponse(true, 'Document deleted successfully.', [
        'rider_id'    => $riderId,
        'doc_id'      => $docId > 0 ? $docId : null,
        'doc_type'    => $docType !== '' ? $docType : null,
        'doc_summary' => getRiderKycReviewSummary($pdo, $riderId),
        'documents'   => $docs,
        'progress'    => getRiderProgress($pdo, $riderId),
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
