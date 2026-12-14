<?php
/**
 * Purges incomplete rider signups that have not completed onboarding/KYC within 3 months.
 * Can be called automatically (throttled once per 24h) or run directly via CLI cron:
 *   php /path/to/backend/shared/cleanup_incomplete_signups.php
 */

require_once __DIR__ . '/rider_helper.php';

function deleteRiderUploadDirectory(int $userId): void {
    $baseDir = realpath(__DIR__ . '/..');
    if ($baseDir === false) {
        return;
    }
    $riderDir = $baseDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'riders' . DIRECTORY_SEPARATOR . $userId;
    if (!is_dir($riderDir)) {
        return;
    }
    $items = scandir($riderDir);
    if (is_array($items)) {
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $filePath = $riderDir . DIRECTORY_SEPARATOR . $item;
            if (is_file($filePath)) {
                @unlink($filePath);
            }
        }
    }
    @rmdir($riderDir);
}

function purgeExpiredIncompleteSignups(PDO $pdo, int $months = 3, ?int $onlyUserId = null): int {
    $months = max(1, $months);
    $sql = '
        SELECT u.id, u.phone, rp.selfie_path
        FROM users u
        LEFT JOIN rider_profiles rp ON u.id = rp.user_id
        WHERE u.role = "rider"
          AND u.status != "active"
          AND COALESCE(rp.is_verified, 0) = 0
          AND (rp.id IS NULL OR rp.kyc_status IN ("incomplete", "rejected"))
          AND u.created_at < DATE_SUB(NOW(), INTERVAL ' . (int)$months . ' MONTH)
          AND COALESCE(rp.updated_at, u.created_at) < DATE_SUB(NOW(), INTERVAL ' . (int)$months . ' MONTH)
          AND NOT EXISTS (
              SELECT 1 FROM rider_documents rd
              WHERE rd.user_id = u.id
                AND COALESCE(rd.updated_at, rd.created_at) >= DATE_SUB(NOW(), INTERVAL ' . (int)$months . ' MONTH)
          )
    ';
    $params = [];
    if ($onlyUserId !== null) {
        $sql .= ' AND u.id = ?';
        $params[] = $onlyUserId;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $expiredUsers = $stmt->fetchAll();

    if (empty($expiredUsers)) {
        return 0;
    }

    $deletedCount = 0;
    foreach ($expiredUsers as $user) {
        $userId = (int)$user['id'];
        $phone  = (string)($user['phone'] ?? '');

        try {
            $docStmt = $pdo->prepare('SELECT file_path FROM rider_documents WHERE user_id = ?');
            $docStmt->execute([$userId]);
            $docPaths = $docStmt->fetchAll(PDO::FETCH_COLUMN);

            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM rider_documents WHERE user_id = ?')->execute([$userId]);
            $pdo->prepare('DELETE FROM rider_profiles WHERE user_id = ?')->execute([$userId]);
            $pdo->prepare('DELETE FROM wallets WHERE user_id = ?')->execute([$userId]);
            if ($phone !== '') {
                $pdo->prepare('DELETE FROM user_otps WHERE phone = ?')->execute([$phone]);
            }
            $pdo->prepare('DELETE FROM users WHERE id = ? AND role = "rider"')->execute([$userId]);
            $pdo->commit();

            deleteRiderUploadedFile($user['selfie_path'] ?? null);
            foreach ($docPaths as $path) {
                deleteRiderUploadedFile($path);
            }
            deleteRiderUploadDirectory($userId);

            $deletedCount++;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }

    return $deletedCount;
}

function runPeriodicIncompleteSignupCleanup(PDO $pdo, int $months = 3): void {
    $lockFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gojtra_incomplete_signup_cleanup.lock';
    $now = time();
    if (is_file($lockFile)) {
        $lastRun = (int)@file_get_contents($lockFile);
        if ($lastRun > 0 && ($now - $lastRun) < 86400) {
            return;
        }
    }
    @file_put_contents($lockFile, (string)$now);
    purgeExpiredIncompleteSignups($pdo, $months);
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/bootstrap.php';
    $count = purgeExpiredIncompleteSignups($pdo, 3);
    echo "Purged $count expired incomplete rider signup(s).\n";
}
