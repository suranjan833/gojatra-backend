<?php
/**
 * Rider KYC Document & Selfie Upload API (Supports incremental uploads)
 * Endpoint: POST /app/api/rider/kyc/upload
 * Form-data or JSON: type (selfie|dl|rc|id_proof|insurance|other), file/image OR file_url
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rider_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];

$input      = getJsonInput();
$docType    = trim((string)($input['type'] ?? $input['doc_type'] ?? ''));
$side       = strtolower(trim((string)($input['side'] ?? '')));
$docLabel   = trim((string)($input['doc_label'] ?? $input['label'] ?? ''));
$docNumber  = trim((string)($input['doc_number'] ?? ''));
$expiryDate = trim((string)($input['expiry_date'] ?? ''));
$fileUrl    = trim((string)($input['file_url'] ?? $input['file_path'] ?? ''));

$allowedTypes = ['selfie', 'dl', 'rc', 'id_proof', 'insurance', 'other'];
if (!in_array($docType, $allowedTypes, true)) {
    sendResponse(false, 'Invalid type. Use selfie, dl, rc, id_proof, insurance, or other.', null, 422);
}

// Check if rider_profiles row exists (must finish profile step first)
$profStmt = $pdo->prepare('SELECT id, kyc_status, selfie_path FROM rider_profiles WHERE user_id = ? LIMIT 1');
$profStmt->execute([$riderId]);
$profileRow = $profStmt->fetch();
if (!$profileRow) {
    sendResponse(false, 'Please complete your rider profile details before uploading KYC.', null, 400);
}

// Determine uploaded file path (multipart upload or direct file_url for dev testing)
$uploadedFile = $_FILES['file'] ?? $_FILES['image'] ?? $_FILES['document'] ?? null;
if ($uploadedFile && !empty($uploadedFile['tmp_name'])) {
    $savedPath = saveRiderUploadedFile($uploadedFile, $riderId, $docType);
} elseif ($fileUrl !== '') {
    $savedPath = $fileUrl;
} else {
    sendResponse(false, 'Please upload a file or provide file_url.', null, 422);
}

try {
    if ($docType === 'selfie') {
        if (!empty($profileRow['selfie_path']) && $profileRow['selfie_path'] !== $savedPath) {
            deleteRiderUploadedFile($profileRow['selfie_path']);
        }
        $pdo->prepare('UPDATE rider_profiles SET selfie_path = ? WHERE user_id = ?')->execute([$savedPath, $riderId]);
        sendResponse(true, 'Live selfie uploaded successfully.', [
            'selfie_path' => $savedPath,
            'progress'    => getRiderProgress($pdo, $riderId),
        ]);
    }

    $savedId = upsertRiderDocument(
        $pdo,
        $riderId,
        $docType,
        $docLabel,
        $docNumber,
        $savedPath,
        $expiryDate,
        $side,
        'pending'
    );

    if (($profileRow['kyc_status'] ?? '') === 'approved') {
        $pdo->prepare('UPDATE rider_profiles SET kyc_status = "pending_approval", is_verified = 0, is_online = 0 WHERE user_id = ?')
            ->execute([$riderId]);
        $pdo->prepare('UPDATE users SET status = "pending_approval" WHERE id = ? AND role = "rider"')
            ->execute([$riderId]);
    }

    sendResponse(true, 'Document uploaded successfully.', [
        'doc_id'    => $savedId,
        'doc_type'  => $docType,
        'side'      => $side !== '' ? $side : null,
        'file_path' => $savedPath,
        'progress'  => getRiderProgress($pdo, $riderId),
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
