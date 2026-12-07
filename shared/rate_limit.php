<?php
/**
 * Simple 429 Rate Limiter Helper
 */

function checkRateLimit(PDO $pdo, string $action, string $identifier, int $maxAttempts = 5, int $seconds = 60): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $rateKey = hash('sha256', "$action:$identifier:$ip");
    $now = time();

    try {
        $stmt = $pdo->prepare('SELECT hits, UNIX_TIMESTAMP(reset_at) AS reset_ts FROM api_rate_limits WHERE rate_key = ? LIMIT 1');
        $stmt->execute([$rateKey]);
        $row = $stmt->fetch();

        if ($row && (int)$row['reset_ts'] > $now) {
            if ((int)$row['hits'] >= $maxAttempts) {
                $wait = max(1, (int)$row['reset_ts'] - $now);
                header("Retry-After: $wait");
                sendResponse(false, "Too many requests. Please wait $wait seconds.", ['retry_after_seconds' => $wait], 429);
            }
            $pdo->prepare('UPDATE api_rate_limits SET hits = hits + 1 WHERE rate_key = ?')->execute([$rateKey]);
        } else {
            $resetAt = date('Y-m-d H:i:s', $now + $seconds);
            $pdo->prepare('
                INSERT INTO api_rate_limits (rate_key, hits, reset_at)
                VALUES (?, 1, ?)
                ON DUPLICATE KEY UPDATE hits = 1, reset_at = VALUES(reset_at)
            ')->execute([$rateKey, $resetAt]);
        }
    } catch (PDOException $e) {
        // Skip if rate limit table is unavailable
    }
}
