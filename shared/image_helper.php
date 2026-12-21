<?php
/**
 * Shared Image Compression & Upload Helper (GD-based)
 */

function saveCompressedUpload(
    array $file,
    string $uploadDir,
    string $relativeDir,
    string $prefix,
    array $allowedExts = ['jpg', 'jpeg', 'png', 'webp'],
    int $maxDimension = 1600,
    int $quality = 85
): string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        sendResponse(false, 'File upload failed.', null, 400);
    }

    if (($file['size'] ?? 0) > 8 * 1024 * 1024) {
        sendResponse(false, 'File size must be under 8MB.', null, 422);
    }

    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExts, true)) {
        sendResponse(false, 'Allowed formats: ' . strtoupper(implode(', ', $allowedExts)) . '.', null, 422);
    }

    $uploadDir = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR;
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    $relativeDir = trim($relativeDir, '/') . '/';
    $baseName = $prefix . '_' . time() . '_' . bin2hex(random_bytes(4));

    // Non-raster files (PDF, SVG) or servers without GD: store directly
    if (in_array($ext, ['pdf', 'svg'], true) || !extension_loaded('gd')) {
        $fileName = $baseName . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $uploadDir . $fileName)) {
            sendResponse(false, 'Could not save uploaded file.', null, 500);
        }
        return $relativeDir . $fileName;
    }

    $tmpPath = $file['tmp_name'];
    $img = match ($ext) {
        'jpg', 'jpeg' => @imagecreatefromjpeg($tmpPath),
        'png'         => @imagecreatefrompng($tmpPath),
        'webp'        => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpPath) : false,
        default       => false,
    };

    if (!$img) {
        $fileName = $baseName . '.' . $ext;
        if (!move_uploaded_file($tmpPath, $uploadDir . $fileName)) {
            sendResponse(false, 'Could not save uploaded image.', null, 500);
        }
        return $relativeDir . $fileName;
    }

    // Fix EXIF orientation on JPEG phone photos
    if (in_array($ext, ['jpg', 'jpeg'], true) && function_exists('exif_read_data')) {
        $exif = @exif_read_data($tmpPath);
        $orientation = (int)($exif['Orientation'] ?? 1);
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle !== 0 && function_exists('imagerotate')) {
            $rotated = @imagerotate($img, $angle, 0);
            if ($rotated) {
                imagedestroy($img);
                $img = $rotated;
            }
        }
    }

    $origW = imagesx($img);
    $origH = imagesy($img);
    if ($origW > $maxDimension || $origH > $maxDimension) {
        $ratio = min($maxDimension / $origW, $maxDimension / $origH);
        $newW  = max(1, (int)round($origW * $ratio));
        $newH  = max(1, (int)round($origH * $ratio));

        $resized = imagecreatetruecolor($newW, $newH);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
        imagefilledrectangle($resized, 0, 0, $newW, $newH, $transparent);
        imagecopyresampled($resized, $img, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
        imagedestroy($img);
        $img = $resized;
    }

    // Prefer WebP for smallest size (supports transparency too), fallback to JPEG
    if (function_exists('imagewebp')) {
        imagepalettetotruecolor($img);
        imagealphablending($img, true);
        imagesavealpha($img, true);
        $fileName = $baseName . '.webp';
        $saved = @imagewebp($img, $uploadDir . $fileName, $quality);
    } else {
        $fileName = $baseName . '.jpg';
        $saved = @imagejpeg($img, $uploadDir . $fileName, $quality);
    }

    imagedestroy($img);

    if (!$saved) {
        sendResponse(false, 'Could not compress and save image.', null, 500);
    }

    return $relativeDir . $fileName;
}
