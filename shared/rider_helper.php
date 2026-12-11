<?php
/**
 * Shared Rider Helper (KYC Progress Calculation & File Uploads)
 */

const REQUIRED_RIDER_DOCS = ['dl', 'rc', 'id_proof', 'insurance'];

function getRiderProgress(PDO $pdo, int $userId): array {
    $stmt = $pdo->prepare('
        SELECT u.id, u.name, u.phone, u.email, u.status, u.emergency_contact,
               rp.dob, rp.vehicle_type, rp.vehicle_number, rp.vehicle_model,
               rp.vehicle_color, rp.selfie_path, rp.is_online, rp.is_verified,
               rp.kyc_status, rp.rejection_reason, rp.block_reason, rp.rating, rp.total_rides
        FROM users u
        LEFT JOIN rider_profiles rp ON u.id = rp.user_id
        WHERE u.id = ? AND u.role = "rider"
        LIMIT 1
    ');
    $stmt->execute([$userId]);
    $rider = $stmt->fetch();

    if (!$rider) {
        return [];
    }

    $docStmt = $pdo->prepare('
        SELECT id, doc_type, doc_label, doc_number, file_path, expiry_date, status, rejection_reason, updated_at
        FROM rider_documents
        WHERE user_id = ?
        ORDER BY id DESC
    ');
    $docStmt->execute([$userId]);
    $allDocs = $docStmt->fetchAll();

    $submittedMap = [];
    $formattedDocs = [];
    foreach ($allDocs as $doc) {
        $doc['id'] = (int)$doc['id'];
        $formattedDocs[] = $doc;
        if (!isset($submittedMap[$doc['doc_type']])) {
            $submittedMap[$doc['doc_type']] = $doc;
        }
    }

    $hasProfile = !empty($rider['vehicle_type']) && !empty($rider['vehicle_number']);
    $hasSelfie  = !empty($rider['selfie_path']);

    $requiredStatus = [];
    $missing = [];
    $rejectedDocs = [];
    $completedItems = 0;
    $totalItems = 6; // 1 (profile) + 1 (selfie) + 4 (required docs)

    if ($hasProfile) {
        $completedItems++;
    } else {
        $missing[] = 'profile';
    }

    if ($hasSelfie) {
        $completedItems++;
    } else {
        $missing[] = 'selfie';
    }

    foreach (REQUIRED_RIDER_DOCS as $reqType) {
        $isUploaded = isset($submittedMap[$reqType]);
        $docStatus  = $isUploaded ? $submittedMap[$reqType]['status'] : 'missing';
        $docReason  = $isUploaded ? $submittedMap[$reqType]['rejection_reason'] : null;

        $requiredStatus[$reqType] = [
            'uploaded'         => $isUploaded,
            'status'           => $docStatus,
            'file_path'        => $isUploaded ? $submittedMap[$reqType]['file_path'] : null,
            'rejection_reason' => $docReason,
        ];

        if ($docStatus === 'rejected') {
            $rejectedDocs[] = $reqType;
        }

        if ($isUploaded && $docStatus !== 'rejected') {
            $completedItems++;
        } elseif (!$isUploaded) {
            $missing[] = $reqType;
        }
    }

    $kycStatus = $rider['kyc_status'] ?? 'incomplete';
    if ($rider['status'] === 'suspended' || $kycStatus === 'blocked') {
        $nextStep = 'blocked';
    } elseif ($kycStatus === 'approved') {
        $nextStep = 'dashboard';
    } elseif ($kycStatus === 'pending_approval') {
        $nextStep = 'pending_approval';
    } elseif ($kycStatus === 'rejected') {
        $nextStep = 'rejected';
    } elseif (!$hasProfile) {
        $nextStep = 'signup';
    } else {
        $nextStep = 'kyc_submission';
    }

    return [
        'user_id'            => (int)$rider['id'],
        'name'               => $rider['name'],
        'phone'              => $rider['phone'],
        'account_status'     => $rider['status'],
        'kyc_status'         => $kycStatus,
        'is_verified'        => (bool)$rider['is_verified'],
        'next_step'          => $nextStep,
        'completion_percent' => (int)round(($completedItems / $totalItems) * 100),
        'has_profile'        => $hasProfile,
        'has_selfie'         => $hasSelfie,
        'selfie_path'        => $rider['selfie_path'],
        'required_docs'      => $requiredStatus,
        'missing_items'      => $missing,
        'rejected_docs'      => $rejectedDocs,
        'submitted_docs'     => $formattedDocs,
        'rejection_reason'   => $rider['rejection_reason'],
        'block_reason'       => $rider['block_reason'],
    ];
}

function saveRiderUploadedFile(array $file, int $userId, string $prefix): string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        sendResponse(false, 'File upload failed.', null, 400);
    }

    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        sendResponse(false, 'File size must be under 5MB.', null, 422);
    }

    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
    if (!in_array($ext, $allowed, true)) {
        sendResponse(false, 'Only JPG, PNG, WEBP, or PDF files are allowed.', null, 422);
    }

    $uploadDir = __DIR__ . '/../uploads/riders/' . $userId . '/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $fileName = $prefix . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $targetPath = $uploadDir . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        sendResponse(false, 'Could not save uploaded file.', null, 500);
    }

    return 'uploads/riders/' . $userId . '/' . $fileName;
}
