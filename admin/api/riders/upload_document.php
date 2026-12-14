<?php
/**
 * Admin Upload / Replace Rider KYC Document API (Admin Only)
 * Endpoint: POST /admin/api/riders/upload_document
 * Form-data or JSON: rider_id, type|doc_type (selfie|dl|rc|id_proof|insurance|other),
 *   optional: doc_id, side (front|back), doc_label, doc_number, expiry_date, status (approved|pending), auto_approve (bool),
 *   file|image|document OR file_url
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/rider_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

$input       = getJsonInput();
$riderId     = (int)($input['rider_id'] ?? 0);
$docId       = isset($input['doc_id']) ? (int)$input['doc_id'] : null;
$docType     = trim((string)($input['type'] ?? $input['doc_type'] ?? ''));
$side        = strtolower(trim((string)($input['side'] ?? '')));
$docLabel    = trim((string)($input['doc_label'] ?? $input['label'] ?? ''));
$docNumber   = trim((string)($input['doc_number'] ?? ''));
$expiryDate  = trim((string)($input['expiry_date'] ?? ''));
$docStatus   = trim((string)($input['status'] ?? 'approved'));
$autoApprove = filter_var($input['auto_approve'] ?? false, FILTER_VALIDATE_BOOLEAN);
$fileUrl     = trim((string)($input['file_url'] ?? $input['file_path'] ?? ''));

$allowedTypes = ['selfie', 'dl', 'rc', 'id_proof', 'insurance', 'other'];
$errors = [];
if ($riderId <= 0) {
    $errors['rider_id'][] = 'Valid rider_id is required.';
}
if (!in_array($docType, $allowedTypes, true)) {
    $errors['doc_type'][] = 'Invalid type. Use selfie, dl, rc, id_proof, insurance, or other.';
}
if (!in_array($docStatus, ['approved', 'pending'], true)) {
    $errors['status'][] = 'Status must be approved or pending.';
}
if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

try {
    $stmt = $pdo->prepare('
        SELECT u.id, u.status, rp.id AS profile_id, rp.selfie_path, rp.kyc_status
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

    $uploadedFile = $_FILES['file'] ?? $_FILES['image'] ?? $_FILES['document'] ?? null;
    if ($uploadedFile && !empty($uploadedFile['tmp_name'])) {
        $savedPath = saveRiderUploadedFile($uploadedFile, $riderId, $docType);
    } elseif ($fileUrl !== '') {
        $savedPath = $fileUrl;
    } else {
        sendResponse(false, 'Please upload a file or provide file_url.', null, 422);
    }

    if ($docType === 'selfie') {
        if (!empty($rider['selfie_path']) && $rider['selfie_path'] !== $savedPath) {
            deleteRiderUploadedFile($rider['selfie_path']);
        }
        $pdo->prepare('UPDATE rider_profiles SET selfie_path = ? WHERE user_id = ?')->execute([$savedPath, $riderId]);
        $savedId = null;
    } else {
        $savedId = upsertRiderDocument(
            $pdo,
            $riderId,
            $docType,
            $docLabel,
            $docNumber,
            $savedPath,
            $expiryDate,
            $side,
            $docStatus,
            $docId
        );
    }

    $summary = getRiderKycReviewSummary($pdo, $riderId);
    if ($autoApprove && $summary['all_docs_approved'] && $rider['status'] !== 'suspended') {
        $pdo->prepare('
            UPDATE rider_profiles
            SET kyc_status = "approved", is_verified = 1, rejection_reason = NULL,
                block_reason = NULL, reviewed_by = ?, reviewed_at = NOW()
            WHERE user_id = ?
        ')->execute([$adminId, $riderId]);
        $pdo->prepare('UPDATE users SET status = "active" WHERE id = ?')->execute([$riderId]);
    }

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

    sendResponse(true, 'Document uploaded successfully by admin.', [
        'rider_id'    => $riderId,
        'doc_id'      => $savedId,
        'doc_type'    => $docType,
        'side'        => $side !== '' ? $side : null,
        'file_path'   => $savedPath,
        'status'      => $docStatus,
        'doc_summary' => $summary,
        'documents'   => $docs,
        'progress'    => getRiderProgress($pdo, $riderId),
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
