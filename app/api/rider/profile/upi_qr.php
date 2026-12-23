<?php
/**
 * Rider App: Manage Captain's Direct UPI ID & Payment QR Code
 * Endpoint: GET  /app/api/rider/profile/upi_qr
 *           POST /app/api/rider/profile/upi_qr (multipart file 'qr' / 'file' or JSON { upi_id })
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/rider_helper.php';
require_once __DIR__ . '/../../../../shared/image_helper.php';

$auth    = authenticate($pdo, 'rider');
$riderId = (int)$auth['user_id'];
$method  = $_SERVER['REQUEST_METHOD'];

ensureRiderUpiQrColumns($pdo);

if ($method === 'GET') {
    $stmt = $pdo->prepare('SELECT upi_id, upi_qr_path FROM rider_profiles WHERE user_id = ? LIMIT 1');
    $stmt->execute([$riderId]);
    $row = $stmt->fetch() ?: [];

    sendResponse(true, 'UPI QR details fetched.', [
        'upi_id'     => $row['upi_id'] ?? '',
        'upi_qr_url' => buildRiderAssetUrl($row['upi_qr_path'] ?? null),
    ]);
}

if ($method === 'POST') {
    $input = getJsonInput();
    $upiId = trim((string)($input['upi_id'] ?? ''));

    $uploaded = $_FILES['qr'] ?? $_FILES['file'] ?? $_FILES['image'] ?? null;
    $hasFile  = $uploaded && !empty($uploaded['tmp_name']);

    if (!$hasFile && $upiId === '') {
        sendResponse(false, 'Please upload a UPI QR image or enter your UPI ID.', null, 422);
    }

    $stmt = $pdo->prepare('SELECT upi_id, upi_qr_path FROM rider_profiles WHERE user_id = ? LIMIT 1');
    $stmt->execute([$riderId]);
    $existing = $stmt->fetch() ?: [];

    $savedPath = $existing['upi_qr_path'] ?? null;
    if ($hasFile) {
        $newPath = saveCompressedUpload(
            $uploaded,
            __DIR__ . '/../../../../uploads/riders/upi_qr/',
            'uploads/riders/upi_qr',
            'qr_' . $riderId,
            ['jpg', 'jpeg', 'png', 'webp'],
            1000,
            88
        );
        if (!empty($savedPath) && $savedPath !== $newPath) {
            deleteRiderUploadedFile($savedPath);
        }
        $savedPath = $newPath;
    }

    $finalUpi = $upiId !== '' ? $upiId : (string)($existing['upi_id'] ?? '');
    $pdo->prepare('UPDATE rider_profiles SET upi_id = NULLIF(?, ""), upi_qr_path = ? WHERE user_id = ?')
        ->execute([$finalUpi, $savedPath, $riderId]);

    sendResponse(true, 'Captain UPI QR saved successfully.', [
        'upi_id'     => $finalUpi,
        'upi_qr_url' => buildRiderAssetUrl($savedPath),
    ]);
}

sendResponse(false, 'Method not allowed.', null, 405);
