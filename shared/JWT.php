<?php
/**
 * Simple Core PHP JWT & Auth Helpers
 */

function base64UrlEncode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64UrlDecode(string $data): string {
    return base64_decode(strtr($data, '-_', '+/'));
}

function generateToken(array $payload): string {
    $config = require __DIR__ . '/../config/database.php';
    $jwt = $config['jwt'];

    $now = time();
    $fullPayload = array_merge([
        'iss' => $jwt['issuer'],
        'iat' => $now,
        'exp' => $now + $jwt['expiry_sec'],
        'jti' => bin2hex(random_bytes(16)),
    ], $payload);

    $header64  = base64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'HS256']));
    $payload64 = base64UrlEncode(json_encode($fullPayload));
    $sig64     = base64UrlEncode(hash_hmac('sha256', "$header64.$payload64", $jwt['secret'], true));

    return "$header64.$payload64.$sig64";
}

function verifyToken(PDO $pdo, string $token): ?array {
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return null;
    }

    [$header64, $payload64, $sig64] = $parts;
    $config = require __DIR__ . '/../config/database.php';
    $expectedSig = base64UrlEncode(hash_hmac('sha256', "$header64.$payload64", $config['jwt']['secret'], true));

    if (!hash_equals($expectedSig, $sig64)) {
        return null;
    }

    $payload = json_decode(base64UrlDecode($payload64), true);
    if (!$payload || ($payload['exp'] ?? 0) < time()) {
        return null;
    }

    // Check if token was revoked on logout
    $stmt = $pdo->prepare('SELECT id FROM revoked_tokens WHERE token_hash = ? LIMIT 1');
    $stmt->execute([hash('sha256', $token)]);
    if ($stmt->fetch()) {
        return null;
    }

    return $payload;
}

function getBearerToken(): ?string {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['Authorization'] ?? '';
    if (!$header && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $header = $headers['Authorization'] ?? '';
    }
    if (preg_match('/Bearer\s+(\S+)/i', $header, $matches)) {
        return $matches[1];
    }
    return null;
}

function authenticate(PDO $pdo, ?string $requiredRole = null): array {
    $token = getBearerToken();
    if (!$token) {
        sendResponse(false, 'Authentication token missing.', null, 401);
    }

    $user = verifyToken($pdo, $token);
    if (!$user) {
        sendResponse(false, 'Invalid, expired or revoked token.', null, 401);
    }

    if ($requiredRole !== null && ($user['role'] ?? '') !== $requiredRole) {
        sendResponse(false, 'Access forbidden.', null, 403);
    }

    return $user;
}

function revokeToken(PDO $pdo, string $token, int $userId): void {
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return;
    }
    $payload = json_decode(base64UrlDecode($parts[1]), true);
    $expiresAt = date('Y-m-d H:i:s', $payload['exp'] ?? (time() + 86400 * 30));

    $stmt = $pdo->prepare('INSERT IGNORE INTO revoked_tokens (token_hash, user_id, expires_at) VALUES (?, ?, ?)');
    $stmt->execute([hash('sha256', $token), $userId, $expiresAt]);
}
