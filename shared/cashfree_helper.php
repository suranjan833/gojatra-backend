<?php
/**
 * Shared Cashfree Payment Gateway Helper for Rider Subscriptions
 */

function getCashfreeConfig(): array
{
    $cfgPath = __DIR__ . '/../config/cashfree.php';
    $fileCfg = is_file($cfgPath) ? (require $cfgPath) : [];
    if (!is_array($fileCfg)) {
        $fileCfg = [];
    }

    $env = strtolower(trim((string)($fileCfg['env'] ?? getenv('CASHFREE_ENV') ?: 'sandbox')));
    if (!in_array($env, ['sandbox', 'production'], true)) {
        $env = 'sandbox';
    }

    return [
        'app_id'      => trim((string)($fileCfg['app_id'] ?? getenv('CASHFREE_APP_ID') ?: '')),
        'secret_key'  => trim((string)($fileCfg['secret_key'] ?? getenv('CASHFREE_SECRET_KEY') ?: '')),
        'env'         => $env,
        'api_version' => trim((string)($fileCfg['api_version'] ?? '2023-08-01')),
        'base_url'    => $env === 'production'
            ? 'https://api.cashfree.com/pg'
            : 'https://sandbox.cashfree.com/pg',
    ];
}

function isCashfreeConfigured(?array $cfg = null): bool
{
    $cfg ??= getCashfreeConfig();
    return $cfg['app_id'] !== '' && $cfg['secret_key'] !== '';
}

function ensureCashfreeOrdersTable(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS cashfree_subscription_orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id VARCHAR(80) NOT NULL UNIQUE,
            rider_id INT NOT NULL,
            plan_id INT NOT NULL,
            vehicle_type VARCHAR(50) NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            duration_days INT NOT NULL,
            starts_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            payment_session_id VARCHAR(255) NULL,
            cf_order_id VARCHAR(80) NULL,
            cf_payment_id VARCHAR(80) NULL,
            payment_mode VARCHAR(30) NULL,
            status VARCHAR(20) NOT NULL DEFAULT "created",
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_cf_rider (rider_id),
            INDEX idx_cf_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ');
}

function cashfreeApiRequest(string $method, string $path, ?array $payload = null): array
{
    $cfg = getCashfreeConfig();
    if (!isCashfreeConfigured($cfg)) {
        return [
            'ok'     => false,
            'status' => 503,
            'data'   => null,
            'error'  => 'Cashfree credentials are not configured on server (config/cashfree.php).',
        ];
    }

    if (!function_exists('curl_init')) {
        return [
            'ok'     => false,
            'status' => 500,
            'data'   => null,
            'error'  => 'PHP cURL extension is required for Cashfree integration.',
        ];
    }

    $url = rtrim($cfg['base_url'], '/') . '/' . ltrim($path, '/');
    $ch = curl_init($url);
    $headers = [
        'Accept: application/json',
        'Content-Type: application/json',
        'x-api-version: ' . $cfg['api_version'],
        'x-client-id: ' . $cfg['app_id'],
        'x-client-secret: ' . $cfg['secret_key'],
    ];

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    $upperMethod = strtoupper($method);
    if ($upperMethod === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload ?? []));
    } elseif ($upperMethod !== 'GET') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $upperMethod);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }
    }

    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        return [
            'ok'     => false,
            'status' => 502,
            'data'   => null,
            'error'  => 'Failed to reach Cashfree API: ' . $curlErr,
        ];
    }

    $decoded = json_decode($raw, true);
    $isOk = $httpCode >= 200 && $httpCode < 300 && is_array($decoded);
    $errMsg = is_array($decoded) ? ($decoded['message'] ?? 'Cashfree request failed.') : 'Invalid Cashfree response.';

    return [
        'ok'     => $isOk,
        'status' => $httpCode,
        'data'   => is_array($decoded) ? $decoded : null,
        'error'  => $isOk ? null : $errMsg,
    ];
}

function mapCashfreePaymentMode(?string $paymentGroup): string
{
    $group = strtolower(trim((string)$paymentGroup));
    return match (true) {
        str_contains($group, 'card')       => 'card',
        str_contains($group, 'net')        => 'netbanking',
        str_contains($group, 'wallet')     => 'wallet',
        default                            => 'upi',
    };
}
