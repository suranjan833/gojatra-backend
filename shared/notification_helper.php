<?php
/**
 * Shared Helper for WATI WhatsApp OTP, Dev OTP Toggle, and Welcome Notifications
 */

function ensureNotificationTables(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS platform_integration_settings (
            id INT PRIMARY KEY DEFAULT 1,
            otp_mode ENUM('dev', 'wati') NOT NULL DEFAULT 'dev',
            wati_api_url VARCHAR(255) DEFAULT '',
            wati_api_token TEXT DEFAULT NULL,
            wati_otp_template VARCHAR(120) DEFAULT 'gojatra_otp',
            wati_welcome_user_template VARCHAR(120) DEFAULT 'welcome_customer',
            wati_welcome_rider_template VARCHAR(120) DEFAULT 'welcome_captain',
            welcome_push_enabled TINYINT(1) NOT NULL DEFAULT 1,
            welcome_email_enabled TINYINT(1) NOT NULL DEFAULT 1,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        INSERT IGNORE INTO platform_integration_settings (id, otp_mode) VALUES (1, 'dev')
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS notification_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT DEFAULT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'user',
            channel VARCHAR(30) NOT NULL,
            recipient VARCHAR(120) NOT NULL,
            template_name VARCHAR(120) DEFAULT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'logged',
            response_text TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_notif_user (user_id, role),
            INDEX idx_notif_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function getNotificationSettings(PDO $pdo): array
{
    ensureNotificationTables($pdo);
    $row = $pdo->query('SELECT * FROM platform_integration_settings WHERE id = 1 LIMIT 1')->fetch();
    if (!$row) {
        return [
            'otp_mode'                     => 'dev',
            'wati_api_url'                 => '',
            'wati_api_token'               => '',
            'has_wati_token'               => false,
            'wati_otp_template'            => 'gojatra_otp',
            'wati_welcome_user_template'   => 'welcome_customer',
            'wati_welcome_rider_template'  => 'welcome_captain',
            'welcome_push_enabled'         => true,
            'welcome_email_enabled'        => true,
        ];
    }

    $token = trim((string)($row['wati_api_token'] ?? ''));
    return [
        'otp_mode'                     => ($row['otp_mode'] ?? 'dev') === 'wati' ? 'wati' : 'dev',
        'wati_api_url'                 => (string)($row['wati_api_url'] ?? ''),
        'wati_api_token'               => $token,
        'has_wati_token'               => $token !== '',
        'wati_otp_template'            => (string)($row['wati_otp_template'] ?: 'gojatra_otp'),
        'wati_welcome_user_template'   => (string)($row['wati_welcome_user_template'] ?: 'welcome_customer'),
        'wati_welcome_rider_template'  => (string)($row['wati_welcome_rider_template'] ?: 'welcome_captain'),
        'welcome_push_enabled'         => (bool)($row['welcome_push_enabled'] ?? 1),
        'welcome_email_enabled'        => (bool)($row['welcome_email_enabled'] ?? 1),
        'updated_at'                   => $row['updated_at'] ?? null,
    ];
}

function saveNotificationSettings(PDO $pdo, array $input): array
{
    ensureNotificationTables($pdo);
    $current = getNotificationSettings($pdo);

    $otpMode = strtolower(trim((string)($input['otp_mode'] ?? $current['otp_mode'])));
    if (!in_array($otpMode, ['dev', 'wati'], true)) {
        $otpMode = 'dev';
    }

    $watiUrl   = array_key_exists('wati_api_url', $input)
        ? trim((string)$input['wati_api_url'])
        : $current['wati_api_url'];
    $watiToken = array_key_exists('wati_api_token', $input)
        ? trim((string)$input['wati_api_token'])
        : $current['wati_api_token'];
    $otpTpl    = trim((string)($input['wati_otp_template'] ?? $current['wati_otp_template'])) ?: 'gojatra_otp';
    $userTpl   = trim((string)($input['wati_welcome_user_template'] ?? $current['wati_welcome_user_template'])) ?: 'welcome_customer';
    $riderTpl  = trim((string)($input['wati_welcome_rider_template'] ?? $current['wati_welcome_rider_template'])) ?: 'welcome_captain';
    $pushOn    = array_key_exists('welcome_push_enabled', $input)
        ? (int)filter_var($input['welcome_push_enabled'], FILTER_VALIDATE_BOOLEAN)
        : (int)$current['welcome_push_enabled'];
    $emailOn   = array_key_exists('welcome_email_enabled', $input)
        ? (int)filter_var($input['welcome_email_enabled'], FILTER_VALIDATE_BOOLEAN)
        : (int)$current['welcome_email_enabled'];

    $stmt = $pdo->prepare('
        UPDATE platform_integration_settings
        SET otp_mode = ?,
            wati_api_url = ?,
            wati_api_token = ?,
            wati_otp_template = ?,
            wati_welcome_user_template = ?,
            wati_welcome_rider_template = ?,
            welcome_push_enabled = ?,
            welcome_email_enabled = ?
        WHERE id = 1
    ');
    $stmt->execute([$otpMode, $watiUrl, $watiToken, $otpTpl, $userTpl, $riderTpl, $pushOn, $emailOn]);

    return getNotificationSettings($pdo);
}

function logNotificationAttempt(
    PDO $pdo,
    ?int $userId,
    string $role,
    string $channel,
    string $recipient,
    ?string $templateName,
    string $status,
    ?string $responseText = null
): void {
    try {
        ensureNotificationTables($pdo);
        $pdo->prepare('
            INSERT INTO notification_logs (user_id, role, channel, recipient, template_name, status, response_text)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ')->execute([$userId, $role, $channel, $recipient, $templateName, $status, $responseText]);
    } catch (Throwable $e) {
        // Never block auth/onboarding on logging failure
    }
}

function sendWatiTemplateMessage(array $settings, string $phone, string $templateName, array $params = []): array
{
    $baseUrl = rtrim((string)($settings['wati_api_url'] ?? ''), '/');
    $token   = trim((string)($settings['wati_api_token'] ?? ''));

    if ($baseUrl === '' || $token === '' || !function_exists('curl_init')) {
        return ['sent' => false, 'reason' => 'WATI credentials not configured'];
    }

    $digits = preg_replace('/\D+/', '', $phone);
    if (strlen($digits) === 10) {
        $digits = '91' . $digits;
    }

    $endpoint = $baseUrl . '/api/v1/sendTemplateMessage?whatsappNumber=' . urlencode($digits);
    $payload = json_encode([
        'template_name'  => $templateName,
        'broadcast_name' => 'gojatra_' . date('YmdHis'),
        'parameters'     => $params,
    ]);

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token,
        ],
    ]);
    $raw  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    $ok = ($err === '' && $code >= 200 && $code < 300);
    return [
        'sent'     => $ok,
        'http'     => $code,
        'response' => $err !== '' ? $err : substr((string)$raw, 0, 500),
    ];
}

function dispatchOtpMessage(PDO $pdo, string $phone, string $otp, string $role = 'user'): array
{
    $settings = getNotificationSettings($pdo);
    $mode     = $settings['otp_mode'];

    if ($mode === 'wati' && $settings['has_wati_token'] && $settings['wati_api_url'] !== '') {
        $tpl = $settings['wati_otp_template'] ?: 'gojatra_otp';
        $res = sendWatiTemplateMessage($settings, $phone, $tpl, [
            ['name' => '1', 'value' => $otp],
        ]);
        logNotificationAttempt(
            $pdo,
            null,
            $role,
            'wati_otp',
            $phone,
            $tpl,
            $res['sent'] ? 'sent' : 'failed',
            $res['response'] ?? ($res['reason'] ?? null)
        );
        if ($res['sent']) {
            return ['mode' => 'wati', 'expose_dev_otp' => false, 'sent' => true];
        }
    }

    logNotificationAttempt($pdo, null, $role, 'dev_otp', $phone, null, 'dev_mode', 'OTP returned in dev payload');
    return ['mode' => 'dev', 'expose_dev_otp' => true, 'sent' => true];
}

function sendWelcomeNotification(PDO $pdo, string $role, array $user): void
{
    $settings = getNotificationSettings($pdo);
    $userId   = isset($user['id']) ? (int)$user['id'] : null;
    $name     = trim((string)($user['name'] ?? 'Partner'));
    $phone    = trim((string)($user['phone'] ?? ''));
    $email    = trim((string)($user['email'] ?? ''));

    if ($phone !== '') {
        $tpl = $role === 'rider'
            ? ($settings['wati_welcome_rider_template'] ?: 'welcome_captain')
            : ($settings['wati_welcome_user_template'] ?: 'welcome_customer');

        if ($settings['has_wati_token'] && $settings['wati_api_url'] !== '') {
            $res = sendWatiTemplateMessage($settings, $phone, $tpl, [
                ['name' => 'name', 'value' => $name],
            ]);
            logNotificationAttempt(
                $pdo,
                $userId,
                $role,
                'wati_welcome',
                $phone,
                $tpl,
                $res['sent'] ? 'sent' : 'failed',
                $res['response'] ?? null
            );
        } else {
            logNotificationAttempt($pdo, $userId, $role, 'wati_welcome', $phone, $tpl, 'queued_no_key', 'Waiting for WATI API key');
        }
    }

    if ($settings['welcome_push_enabled']) {
        logNotificationAttempt($pdo, $userId, $role, 'push_welcome', $phone ?: (string)$userId, 'welcome_push', 'ready', "Welcome to Go Jatra, {$name}!");
    }
    if ($settings['welcome_email_enabled'] && $email !== '') {
        logNotificationAttempt($pdo, $userId, $role, 'email_welcome', $email, 'welcome_email', 'ready', "Welcome to Go Jatra, {$name}!");
    }
}
