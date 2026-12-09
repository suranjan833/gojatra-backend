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
$docLabel   = trim((string)($input['doc_label'] ?? $input['label'] ?? ''));
$docNumber  = trim((string)($input['doc_number'] ?? ''));
$expiryDate = trim((string)($input['expiry_date'] ?? ''));
$fileUrl    = trim((string)($input['file_url'] ?? $input['file_path'] ?? ''));

$allowedTypes = ['selfie', 'dl', 'rc', 'id_proof', 'insurance', 'other'];
if (!in_array($docType, $allowedTypes, true)) {
    sendResponse(false, 'Invalid type. Use selfie, dl, rc, id_proof, insurance, or other.', null, 422);
}

// Check if rider_profiles row exists (must finish profile step first)
$profStmt = $pdo->prepare('SELECT id FROM rider_profiles WHERE user_id = ? LIMIT 1');
$profStmt->execute([$riderId]);
if (!$profStmt->fetch()) {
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
        $pdo->prepare('UPDATE rider_profiles SET selfie_path = ? WHERE user_id = ?')->execute([$savedPath, $riderId]);
        sendResponse(true, 'Live selfie uploaded successfully.', [
            'selfie_path' => $savedPath,
            'progress'    => getRiderProgress($pdo, $riderId),
        ]);
    }

    $defaultLabels = [
        'dl'        => 'Driving Licence',
        'rc'        => 'Vehicle Registration (RC)',
        'id_proof'  => 'Aadhaar / PAN Card',
        'insurance' => 'Vehicle Insurance',
        'other'     => 'Other Document',
    ];
    $finalLabel = $docLabel !== '' ? $docLabel : $defaultLabels[$docType];

    // Replace existing doc for required types (keep multiple for 'other')
    if ($docType !== 'other') {
        $existing = $pdo->prepare('SELECT id FROM rider_documents WHERE user_id = ? AND doc_type = ? LIMIT 1');
        $existing->execute([$riderId, $docType]);
        $row = $existing->fetch();

        if ($row) {
            $pdo->prepare('
                UPDATE rider_documents
                SET doc_label = ?, doc_number = NULLIF(?, ""), file_path = ?,
                    expiry_date = NULLIF(?, ""), status = "pending", rejection_reason = NULL
                WHERE id = ?
            ')->execute([$finalLabel, $docNumber, $savedPath, $expiryDate, (int)$row['id']]);
        } else {
            $pdo->prepare('
                INSERT INTO rider_documents (user_id, doc_type, doc_label, doc_number, file_path, expiry_date, status)
                VALUES (?, ?, ?, NULLIF(?, ""), ?, NULLIF(?, ""), "pending")
            ')->execute([$riderId, $docType, $finalLabel, $docNumber, $savedPath, $expiryDate]);
        }

        // Sync DL / RC numbers on rider_profiles if provided
        if ($docType === 'dl' && $docNumber !== '') {
            $pdo->prepare('UPDATE rider_profiles SET license_number = ? WHERE user_id = ?')->execute([$docNumber, $riderId]);
        } elseif ($docType === 'rc' && $docNumber !== '') {
            $pdo->prepare('UPDATE rider_profiles SET rc_number = ? WHERE user_id = ?')->execute([$docNumber, $riderId]);
        }
    } else {
        $pdo->prepare('
            INSERT INTO rider_documents (user_id, doc_type, doc_label, doc_number, file_path, expiry_date, status)
            VALUES (?, "other", ?, NULLIF(?, ""), ?, NULLIF(?, ""), "pending")
        ')->execute([$riderId, $finalLabel, $docNumber, $savedPath, $expiryDate]);
    }

    sendResponse(true, "$finalLabel uploaded successfully.", [
        'doc_type'  => $docType,
        'file_path' => $savedPath,
        'progress'  => getRiderProgress($pdo, $riderId),
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
