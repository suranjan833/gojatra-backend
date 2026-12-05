<?php
/**
 * Shared JWT Utility Component (Core PHP HS256 Implementation)
 */

namespace Shared;

class JWT {
    /**
     * Base64Url Encode
     */
    public static function base64UrlEncode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Base64Url Decode
     */
    public static function base64UrlDecode(string $data): string {
        return base64_decode(strtr($data, '-_', '+/'));
    }

    /**
     * Generate signed JWT token
     */
    public static function encode(array $payload, ?int $expirySeconds = null): string {
        $config = require __DIR__ . '/../config/database.php';
        $jwtConfig = $config['jwt'];

        $header = ['typ' => 'JWT', 'alg' => 'HS256'];
        $now = time();
        $ttl = $expirySeconds ?? (int)($jwtConfig['expiry_sec'] ?? 86400 * 30);

        $tokenPayload = array_merge([
            'iss' => $jwtConfig['issuer'] ?? 'gojatra-backend',
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $ttl,
            'jti' => bin2hex(random_bytes(16)), // Unique JWT ID
        ], $payload);

        $base64Header  = self::base64UrlEncode(json_encode($header, JSON_UNESCAPED_SLASHES));
        $base64Payload = self::base64UrlEncode(json_encode($tokenPayload, JSON_UNESCAPED_SLASHES));

        $signature = hash_hmac('sha256', "{$base64Header}.{$base64Payload}", $jwtConfig['secret'], true);
        $base64Signature = self::base64UrlEncode($signature);

        return "{$base64Header}.{$base64Payload}.{$base64Signature}";
    }

    /**
     * Verify signature and decode JWT payload
     */
    public static function decode(string $token): ?array {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$base64Header, $base64Payload, $base64Signature] = $parts;

        $config = require __DIR__ . '/../config/database.php';
        $secret = $config['jwt']['secret'];

        // Verify HS256 signature
        $expectedSignature = self::base64UrlEncode(
            hash_hmac('sha256', "{$base64Header}.{$base64Payload}", $secret, true)
        );

        if (!hash_equals($expectedSignature, $base64Signature)) {
            return null;
        }

        $payload = json_decode(self::base64UrlDecode($base64Payload), true);
        if (!is_array($payload)) {
            return null;
        }

        $now = time();

        // Check expiration
        if (isset($payload['exp']) && $payload['exp'] < $now) {
            return null;
        }

        // Check not-before
        if (isset($payload['nbf']) && $payload['nbf'] > $now) {
            return null;
        }

        return $payload;
    }

    /**
     * Calculate SHA-256 hash of token for safe storage/blacklisting
     */
    public static function hashToken(string $token): string {
        return hash('sha256', $token);
    }
}
