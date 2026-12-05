<?php
/**
 * Shared Rate Limiter Component (Prevents API abuse with HTTP 429 Too Many Requests)
 */

namespace Shared;

use PDO;

class RateLimiter
{

    public static function getClientIp(): string
    {
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            return trim($_SERVER['HTTP_CF_CONNECTING_IP']);
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            return trim($ips[0]);
        }
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            return trim($_SERVER['HTTP_CLIENT_IP']);
        }
        return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }

    /**
     * Check rate limit. Triggers HTTP 429 response if limit is exceeded.
     *
     * @param string $action       Action name (e.g. 'check_user', 'verify_otp', 'register')
     * @param string $identifier   Client phone number or IP
     * @param int    $maxAttempts  Maximum requests allowed within the window
     * @param int    $decaySeconds Time window in seconds
     */
    public static function check(string $action, string $identifier, int $maxAttempts = 5, int $decaySeconds = 60): void
    {
        $ip = self::getClientIp();
        $rateKey = hash('sha256', "{$action}:{$identifier}:{$ip}");
        $now = time();

        try {
            $db = Database::getConnection();

            // Fetch active rate limit record
            $stmt = $db->prepare('
                SELECT hits, UNIX_TIMESTAMP(reset_at) as reset_timestamp
                FROM api_rate_limits
                WHERE rate_key = ?
                LIMIT 1
            ');
            $stmt->execute([$rateKey]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($record && (int) $record['reset_timestamp'] > $now) {
                $hits = (int) $record['hits'];
                $resetTime = (int) $record['reset_timestamp'];

                if ($hits >= $maxAttempts) {
                    $retryAfter = max(1, $resetTime - $now);
                    Response::tooManyRequests(
                        "Too many requests for {$action}. Please wait {$retryAfter} seconds before trying again.",
                        $retryAfter
                    );
                }

                // Increment hits
                $upStmt = $db->prepare('UPDATE api_rate_limits SET hits = hits + 1 WHERE rate_key = ?');
                $upStmt->execute([$rateKey]);
            } else {
                // Insert or reset window
                $resetAt = date('Y-m-d H:i:s', $now + $decaySeconds);
                $insStmt = $db->prepare('
                    INSERT INTO api_rate_limits (rate_key, hits, reset_at)
                    VALUES (?, 1, ?)
                    ON DUPLICATE KEY UPDATE hits = 1, reset_at = VALUES(reset_at)
                ');
                $insStmt->execute([$rateKey, $resetAt]);
            }
        } catch (\Exception $e) {
            // Fail open on rate limiter storage errors so valid users are not blocked
            error_log("RateLimiter error: " . $e->getMessage());
        }
    }
}
