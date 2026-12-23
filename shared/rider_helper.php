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

    $docsByType = [];
    $formattedDocs = [];
    foreach ($allDocs as $doc) {
        $doc['id'] = (int)$doc['id'];
        $doc['is_verified'] = ($doc['status'] === 'approved');
        $formattedDocs[] = $doc;
        $docsByType[$doc['doc_type']][] = $doc;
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
        $typeRows   = $docsByType[$reqType] ?? [];
        $isUploaded = !empty($typeRows);

        $frontPath = null;
        $backPath  = null;
        $docStatus = 'missing';
        $docReason = null;
        $latestDoc = $isUploaded ? $typeRows[0] : null;

        if ($isUploaded) {
            $hasRejected = false;
            $allApproved = true;
            foreach ($typeRows as $row) {
                $labelLower = strtolower((string)($row['doc_label'] ?? ''));
                if (str_contains($labelLower, 'front') && $frontPath === null) {
                    $frontPath = $row['file_path'];
                } elseif (str_contains($labelLower, 'back') && $backPath === null) {
                    $backPath = $row['file_path'];
                } elseif ($frontPath === null) {
                    $frontPath = $row['file_path'];
                }

                if ($row['status'] === 'rejected') {
                    $hasRejected = true;
                    if ($docReason === null && !empty($row['rejection_reason'])) {
                        $docReason = $row['rejection_reason'];
                    }
                }
                if ($row['status'] !== 'approved') {
                    $allApproved = false;
                }
            }
            $docStatus = $hasRejected ? 'rejected' : ($allApproved ? 'approved' : 'pending');
        }

        $requiredStatus[$reqType] = [
            'id'               => $latestDoc ? (int)$latestDoc['id'] : null,
            'uploaded'         => $isUploaded,
            'status'           => $docStatus,
            'is_verified'      => ($docStatus === 'approved'),
            'doc_label'        => $latestDoc['doc_label'] ?? null,
            'doc_number'       => $latestDoc['doc_number'] ?? null,
            'expiry_date'      => $latestDoc['expiry_date'] ?? null,
            'file_path'        => $latestDoc['file_path'] ?? null,
            'front_path'       => $frontPath,
            'back_path'        => $backPath,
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

require_once __DIR__ . '/image_helper.php';

function saveRiderUploadedFile(array $file, int $userId, string $prefix): string {
    return saveCompressedUpload(
        $file,
        __DIR__ . '/../uploads/riders/' . $userId . '/',
        'uploads/riders/' . $userId,
        $prefix,
        ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        1400,
        78
    );
}

function deleteRiderUploadedFile(?string $relativePath): void {
    $path = trim((string)$relativePath);
    if ($path === '' || str_contains($path, '..')) {
        return;
    }
    $normalized = ltrim(str_replace('\\', '/', $path), '/');
    if (!str_starts_with($normalized, 'uploads/riders/')) {
        return;
    }
    $fullPath = realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

function getRiderKycReviewSummary(PDO $pdo, int $userId): array {
    $profStmt = $pdo->prepare('SELECT selfie_path FROM rider_profiles WHERE user_id = ? LIMIT 1');
    $profStmt->execute([$userId]);
    $profile = $profStmt->fetch();
    $hasSelfie = !empty($profile['selfie_path']);

    $docStmt = $pdo->prepare('
        SELECT id, doc_type, doc_label, status, rejection_reason
        FROM rider_documents
        WHERE user_id = ?
        ORDER BY id DESC
    ');
    $docStmt->execute([$userId]);
    $docs = $docStmt->fetchAll();

    $uploadedRequired = [];
    $approvedCount = 0;
    $pendingDocs = [];
    $rejectedDocs = [];

    foreach ($docs as $doc) {
        $type = (string)$doc['doc_type'];
        if (in_array($type, REQUIRED_RIDER_DOCS, true)) {
            $uploadedRequired[$type] = true;
        }
        $item = [
            'id'        => (int)$doc['id'],
            'doc_type'  => $type,
            'doc_label' => $doc['doc_label'],
            'status'    => $doc['status'],
        ];
        if ($doc['status'] === 'approved') {
            $approvedCount++;
        } elseif ($doc['status'] === 'rejected') {
            $rejectedDocs[] = $item;
        } else {
            $pendingDocs[] = $item;
        }
    }

    $missingRequired = [];
    foreach (REQUIRED_RIDER_DOCS as $reqType) {
        if (empty($uploadedRequired[$reqType])) {
            $missingRequired[] = $reqType;
        }
    }

    $allRequiredUploaded = empty($missingRequired);
    $allDocsApproved = $hasSelfie && $allRequiredUploaded && empty($pendingDocs) && empty($rejectedDocs);

    return [
        'has_selfie'            => $hasSelfie,
        'total_docs'            => count($docs),
        'approved_docs'         => $approvedCount,
        'pending_docs'          => $pendingDocs,
        'rejected_docs'         => $rejectedDocs,
        'missing_required_docs' => $missingRequired,
        'all_required_uploaded' => $allRequiredUploaded,
        'all_docs_approved'     => $allDocsApproved,
    ];
}

function upsertRiderDocument(
    PDO $pdo,
    int $riderId,
    string $docType,
    string $docLabel,
    string $docNumber,
    string $savedPath,
    string $expiryDate,
    string $side = '',
    string $status = 'pending',
    ?int $docId = null
): int {
    $defaultLabels = [
        'dl'        => 'Driving Licence',
        'rc'        => 'Vehicle Registration (RC)',
        'id_proof'  => 'Aadhaar / PAN Card',
        'insurance' => 'Vehicle Insurance',
        'other'     => 'Other Document',
    ];
    $finalLabel = $docLabel !== '' ? $docLabel : ($defaultLabels[$docType] ?? 'Document');

    if ($side === 'front' && !str_contains(strtolower($finalLabel), 'front')) {
        $finalLabel .= ' (Front Side)';
    } elseif ($side === 'back' && !str_contains(strtolower($finalLabel), 'back')) {
        $finalLabel .= ' (Back Side)';
    }

    $targetRow = null;
    if ($docId !== null && $docId > 0) {
        $stmt = $pdo->prepare('SELECT id, file_path FROM rider_documents WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$docId, $riderId]);
        $targetRow = $stmt->fetch() ?: null;
    } elseif ($docType !== 'other') {
        if ($side === 'front' || $side === 'back') {
            $stmt = $pdo->prepare('
                SELECT id, file_path FROM rider_documents
                WHERE user_id = ? AND doc_type = ? AND LOWER(doc_label) LIKE ?
                LIMIT 1
            ');
            $stmt->execute([$riderId, $docType, '%' . $side . '%']);
            $targetRow = $stmt->fetch() ?: null;

            if (!$targetRow && $side === 'front') {
                $legacyStmt = $pdo->prepare('
                    SELECT id, file_path FROM rider_documents
                    WHERE user_id = ? AND doc_type = ? AND LOWER(doc_label) NOT LIKE "%front%" AND LOWER(doc_label) NOT LIKE "%back%"
                    LIMIT 1
                ');
                $legacyStmt->execute([$riderId, $docType]);
                $targetRow = $legacyStmt->fetch() ?: null;
            }
        } else {
            $stmt = $pdo->prepare('SELECT id, file_path FROM rider_documents WHERE user_id = ? AND doc_type = ? LIMIT 1');
            $stmt->execute([$riderId, $docType]);
            $targetRow = $stmt->fetch() ?: null;
        }
    }

    if ($targetRow) {
        if (!empty($targetRow['file_path']) && $targetRow['file_path'] !== $savedPath) {
            deleteRiderUploadedFile($targetRow['file_path']);
        }
        $pdo->prepare('
            UPDATE rider_documents
            SET doc_label = ?, doc_number = NULLIF(?, ""), file_path = ?,
                expiry_date = NULLIF(?, ""), status = ?, rejection_reason = NULL
            WHERE id = ?
        ')->execute([$finalLabel, $docNumber, $savedPath, $expiryDate, $status, (int)$targetRow['id']]);
        $savedId = (int)$targetRow['id'];
    } else {
        $pdo->prepare('
            INSERT INTO rider_documents (user_id, doc_type, doc_label, doc_number, file_path, expiry_date, status)
            VALUES (?, ?, ?, NULLIF(?, ""), ?, NULLIF(?, ""), ?)
        ')->execute([$riderId, $docType, $finalLabel, $docNumber, $savedPath, $expiryDate, $status]);
        $savedId = (int)$pdo->lastInsertId();
    }

    if ($docType === 'dl' && $docNumber !== '') {
        $pdo->prepare('UPDATE rider_profiles SET license_number = ? WHERE user_id = ?')->execute([$docNumber, $riderId]);
    } elseif ($docType === 'rc' && $docNumber !== '') {
        $pdo->prepare('UPDATE rider_profiles SET rc_number = ? WHERE user_id = ?')->execute([$docNumber, $riderId]);
    }

    return $savedId;
}

function ensureRiderUpiQrColumns(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $cols = $pdo->query('SHOW COLUMNS FROM rider_profiles')->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('upi_id', $cols, true)) {
            $pdo->exec('ALTER TABLE rider_profiles ADD COLUMN upi_id VARCHAR(120) DEFAULT NULL');
        }
        if (!in_array('upi_qr_path', $cols, true)) {
            $pdo->exec('ALTER TABLE rider_profiles ADD COLUMN upi_qr_path VARCHAR(500) DEFAULT NULL');
        }
    } catch (Throwable $ignored) {
    }
}

function buildRiderAssetUrl(?string $path): ?string
{
    $trimmed = trim((string)$path);
    if ($trimmed === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $trimmed)) {
        return $trimmed;
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? '';
    $clean  = ltrim(str_replace('\\', '/', $trimmed), '/');
    if ($host === '') {
        return $clean;
    }
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $basePrefix = '';
    foreach (['/admin/api/', '/app/api/'] as $marker) {
        $pos = strpos($scriptName, $marker);
        if ($pos !== false) {
            $basePrefix = substr($scriptName, 0, $pos);
            break;
        }
    }
    return $scheme . '://' . $host . $basePrefix . '/' . $clean;
}
