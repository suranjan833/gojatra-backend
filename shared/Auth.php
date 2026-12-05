<?php
/**
 * Shared Auth Component (JWT Auth Provider, Middleware Guard & Revocation)
 */

namespace Shared;

class Auth {
    /**
     * Generate JWT Token
     */
    public static function generateToken(array $payload, ?int $expirySeconds = null): string {
        return JWT::encode($payload, $expirySeconds);
    }

    /**
     * Verify JWT Token and check revocation blacklist
     */
    public static function verifyToken(string $token): ?array {
        $payload = JWT::decode($token);
        if (!$payload) {
            return null;
        }

        // Check if token has been revoked / blacklisted
        if (self::isTokenRevoked($token)) {
            return null;
        }

        return $payload;
    }

    /**
     * Extract Bearer Token from HTTP Request Headers
     */
    public static function getBearerToken(): ?string {
        $header = null;

        if (!empty($_SERVER['Authorization'])) {
            $header = trim($_SERVER['Authorization']);
        } elseif (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
            $header = trim($_SERVER['HTTP_AUTHORIZATION']);
        } elseif (function_exists('apache_request_headers')) {
            $requestHeaders = apache_request_headers();
            if (!empty($requestHeaders['Authorization'])) {
                $header = trim($requestHeaders['Authorization']);
            }
        }

        if ($header && preg_match('/Bearer\s+(\S+)/i', $header, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Middleware Guard: requires valid token and optional role check
     */
    public static function authenticate(?string $requiredRole = null): array {
        $token = self::getBearerToken();
        if (!$token) {
            Response::unauthorized('Authentication token missing. Please provide Authorization: Bearer <token>');
        }

        $user = self::verifyToken($token);
        if (!$user) {
            Response::unauthorized('Invalid, expired or revoked authentication token.');
        }

        if ($requiredRole !== null && ($user['role'] ?? '') !== $requiredRole) {
            Response::forbidden("Access forbidden: required role [{$requiredRole}].");
        }

        return $user;
    }

    /**
     * Revoke / Blacklist current token (on user logout)
     */
    public static function revokeToken(string $token, int $userId): bool {
        $payload = JWT::decode($token);
        if (!$payload) {
            return false;
        }

        $tokenHash = JWT::hashToken($token);
        $expiresAt = date('Y-m-d H:i:s', $payload['exp'] ?? (time() + 86400 * 30));

        try {
            $db = Database::getConnection();
            $stmt = $db->prepare('
                INSERT IGNORE INTO revoked_tokens (token_hash, user_id, expires_at)
                VALUES (?, ?, ?)
            ');
            return $stmt->execute([$tokenHash, $userId, $expiresAt]);
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Check if token is in blacklist
     */
    public static function isTokenRevoked(string $token): bool {
        $tokenHash = JWT::hashToken($token);

        try {
            $db = Database::getConnection();
            $stmt = $db->prepare('SELECT id FROM revoked_tokens WHERE token_hash = ? LIMIT 1');
            $stmt->execute([$tokenHash]);
            return (bool)$stmt->fetch();
        } catch (\Exception $e) {
            return false;
        }
    }
}
