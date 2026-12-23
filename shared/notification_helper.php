<?php
/**
 * Shared Helper for MSG91 SMS OTP, Dev OTP Toggle, and Welcome Notifications
 */

function ensureNotificationTables(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS platform_integration_settings (
            id INT PRIMARY KEY DEFAULT 1,
            otp_mode VARCHAR(20) NOT NULL DEFAULT 'dev',
            msg91_auth_key TEXT DEFAULT NULL,
            msg91_otp_template_id VARCHAR(120) DEFAULT '',
            msg91_sender_id VARCHAR(20) DEFAULT 'GOJTRA',
            msg91_welcome_user_template_id VARCHAR(120) DEFAULT '',
            msg91_welcome_rider_template_id VARCHAR(120) DEFAULT '',
            smtp_host VARCHAR(160) DEFAULT 'mail.gojatra.in',
            smtp_port INT NOT NULL DEFAULT 465,
            smtp_username VARCHAR(160) DEFAULT 'care@gojatra.in',
            smtp_password TEXT DEFAULT NULL,
            smtp_from_name VARCHAR(120) DEFAULT 'Go Jatra',
            firebase_project_id VARCHAR(160) DEFAULT '',
            firebase_client_email VARCHAR(255) DEFAULT '',
            firebase_private_key TEXT DEFAULT NULL,
            fcm_push_enabled TINYINT(1) NOT NULL DEFAULT 1,
            welcome_push_enabled TINYINT(1) NOT NULL DEFAULT 1,
            welcome_email_enabled TINYINT(1) NOT NULL DEFAULT 1,
            demo_mode TINYINT(1) NOT NULL DEFAULT 1,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Safe migration if table was created earlier with WATI columns
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM platform_integration_settings')->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('otp_mode', $cols, true)) {
            $pdo->exec("ALTER TABLE platform_integration_settings MODIFY COLUMN otp_mode VARCHAR(20) NOT NULL DEFAULT 'dev'");
        }
        $addCols = [
            'msg91_auth_key'                  => 'TEXT DEFAULT NULL',
            'msg91_otp_template_id'           => "VARCHAR(120) DEFAULT ''",
            'msg91_sender_id'                 => "VARCHAR(20) DEFAULT 'GOJTRA'",
            'msg91_welcome_user_template_id'  => "VARCHAR(120) DEFAULT ''",
            'msg91_welcome_rider_template_id' => "VARCHAR(120) DEFAULT ''",
            'smtp_host'                       => "VARCHAR(160) DEFAULT 'mail.gojatra.in'",
            'smtp_port'                       => 'INT NOT NULL DEFAULT 465',
            'smtp_username'                   => "VARCHAR(160) DEFAULT 'care@gojatra.in'",
            'smtp_password'                   => 'TEXT DEFAULT NULL',
            'smtp_from_name'                  => "VARCHAR(120) DEFAULT 'Go Jatra'",
            'firebase_project_id'             => "VARCHAR(160) DEFAULT ''",
            'firebase_client_email'           => "VARCHAR(255) DEFAULT ''",
            'firebase_private_key'            => 'TEXT DEFAULT NULL',
            'fcm_push_enabled'                => 'TINYINT(1) NOT NULL DEFAULT 1',
            'demo_mode'                       => 'TINYINT(1) NOT NULL DEFAULT 1',
        ];
        foreach ($addCols as $col => $def) {
            if (!in_array($col, $cols, true)) {
                $pdo->exec("ALTER TABLE platform_integration_settings ADD COLUMN {$col} {$def}");
            }
        }
    } catch (Throwable $ignored) {
    }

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
            'otp_mode'                        => 'dev',
            'msg91_auth_key'                  => '',
            'has_msg91_key'                   => false,
            'msg91_otp_template_id'           => '',
            'msg91_sender_id'                 => 'GOJTRA',
            'msg91_welcome_user_template_id'  => '',
            'msg91_welcome_rider_template_id' => '',
            'smtp_host'                       => 'mail.gojatra.in',
            'smtp_port'                       => 465,
            'smtp_username'                   => 'care@gojatra.in',
            'smtp_password'                   => '',
            'has_smtp_password'               => false,
            'smtp_from_name'                  => 'Go Jatra',
            'firebase_project_id'             => '',
            'firebase_client_email'           => '',
            'firebase_private_key'            => '',
            'has_firebase_key'                => false,
            'fcm_push_enabled'                => true,
            'welcome_push_enabled'            => true,
            'welcome_email_enabled'           => true,
            'demo_mode'                       => true,
        ];
    }

    $authKey  = trim((string)($row['msg91_auth_key'] ?? ''));
    $smtpPass = trim((string)($row['smtp_password'] ?? ''));
    $fbKey    = trim((string)($row['firebase_private_key'] ?? ''));
    $fbProj   = trim((string)($row['firebase_project_id'] ?? ''));
    $fbEmail  = trim((string)($row['firebase_client_email'] ?? ''));
    $mode     = strtolower(trim((string)($row['otp_mode'] ?? 'dev')));
    return [
        'otp_mode'                        => $mode === 'msg91' ? 'msg91' : 'dev',
        'msg91_auth_key'                  => $authKey,
        'has_msg91_key'                   => $authKey !== '',
        'msg91_otp_template_id'           => (string)($row['msg91_otp_template_id'] ?? ''),
        'msg91_sender_id'                 => (string)(($row['msg91_sender_id'] ?? '') ?: 'GOJTRA'),
        'msg91_welcome_user_template_id'  => (string)($row['msg91_welcome_user_template_id'] ?? ''),
        'msg91_welcome_rider_template_id' => (string)($row['msg91_welcome_rider_template_id'] ?? ''),
        'smtp_host'                       => (string)(($row['smtp_host'] ?? '') ?: 'mail.gojatra.in'),
        'smtp_port'                       => (int)(($row['smtp_port'] ?? 465) ?: 465),
        'smtp_username'                   => (string)(($row['smtp_username'] ?? '') ?: 'care@gojatra.in'),
        'smtp_password'                   => $smtpPass,
        'has_smtp_password'               => $smtpPass !== '',
        'smtp_from_name'                  => (string)(($row['smtp_from_name'] ?? '') ?: 'Go Jatra'),
        'firebase_project_id'             => $fbProj,
        'firebase_client_email'           => $fbEmail,
        'firebase_private_key'            => $fbKey,
        'has_firebase_key'                => $fbProj !== '' && $fbEmail !== '' && $fbKey !== '',
        'fcm_push_enabled'                => (bool)($row['fcm_push_enabled'] ?? 1),
        'welcome_push_enabled'            => (bool)($row['welcome_push_enabled'] ?? 1),
        'welcome_email_enabled'           => (bool)($row['welcome_email_enabled'] ?? 1),
        'demo_mode'                       => (bool)($row['demo_mode'] ?? 1),
        'updated_at'                      => $row['updated_at'] ?? null,
    ];
}

function isDemoModeEnabled(PDO $pdo): bool
{
    try {
        $s = getNotificationSettings($pdo);
        return !empty($s['demo_mode']);
    } catch (Throwable $e) {
        return false;
    }
}

function saveNotificationSettings(PDO $pdo, array $input): array
{
    ensureNotificationTables($pdo);
    $current = getNotificationSettings($pdo);

    $otpMode = strtolower(trim((string)($input['otp_mode'] ?? $current['otp_mode'])));
    if (!in_array($otpMode, ['dev', 'msg91'], true)) {
        $otpMode = 'dev';
    }

    $authKey  = array_key_exists('msg91_auth_key', $input)
        ? trim((string)$input['msg91_auth_key'])
        : $current['msg91_auth_key'];
    $otpTpl   = array_key_exists('msg91_otp_template_id', $input)
        ? trim((string)$input['msg91_otp_template_id'])
        : $current['msg91_otp_template_id'];
    $senderId = array_key_exists('msg91_sender_id', $input)
        ? (strtoupper(trim((string)$input['msg91_sender_id'])) ?: 'GOJTRA')
        : $current['msg91_sender_id'];
    $userTpl  = array_key_exists('msg91_welcome_user_template_id', $input)
        ? trim((string)$input['msg91_welcome_user_template_id'])
        : $current['msg91_welcome_user_template_id'];
    $riderTpl = array_key_exists('msg91_welcome_rider_template_id', $input)
        ? trim((string)$input['msg91_welcome_rider_template_id'])
        : $current['msg91_welcome_rider_template_id'];
    $smtpHost = array_key_exists('smtp_host', $input)
        ? (trim((string)$input['smtp_host']) ?: 'mail.gojatra.in')
        : $current['smtp_host'];
    $smtpPort = array_key_exists('smtp_port', $input)
        ? max(1, (int)$input['smtp_port'])
        : (int)$current['smtp_port'];
    $smtpUser = array_key_exists('smtp_username', $input)
        ? (trim((string)$input['smtp_username']) ?: 'care@gojatra.in')
        : $current['smtp_username'];
    $smtpPass = array_key_exists('smtp_password', $input)
        ? trim((string)$input['smtp_password'])
        : $current['smtp_password'];
    $smtpFrom = array_key_exists('smtp_from_name', $input)
        ? (trim((string)$input['smtp_from_name']) ?: 'Go Jatra')
        : $current['smtp_from_name'];
    $fbProj   = array_key_exists('firebase_project_id', $input)
        ? trim((string)$input['firebase_project_id'])
        : $current['firebase_project_id'];
    $fbEmail  = array_key_exists('firebase_client_email', $input)
        ? trim((string)$input['firebase_client_email'])
        : $current['firebase_client_email'];
    $fbKey    = array_key_exists('firebase_private_key', $input)
        ? str_replace('\n', "\n", trim((string)$input['firebase_private_key']))
        : $current['firebase_private_key'];
    $fcmOn    = array_key_exists('fcm_push_enabled', $input)
        ? (int)filter_var($input['fcm_push_enabled'], FILTER_VALIDATE_BOOLEAN)
        : (int)$current['fcm_push_enabled'];
    $pushOn   = array_key_exists('welcome_push_enabled', $input)
        ? (int)filter_var($input['welcome_push_enabled'], FILTER_VALIDATE_BOOLEAN)
        : (int)$current['welcome_push_enabled'];
    $emailOn  = array_key_exists('welcome_email_enabled', $input)
        ? (int)filter_var($input['welcome_email_enabled'], FILTER_VALIDATE_BOOLEAN)
        : (int)$current['welcome_email_enabled'];
    $demoMode = array_key_exists('demo_mode', $input)
        ? (int)filter_var($input['demo_mode'], FILTER_VALIDATE_BOOLEAN)
        : (int)$current['demo_mode'];

    $stmt = $pdo->prepare('
        UPDATE platform_integration_settings
        SET otp_mode = ?,
            msg91_auth_key = ?,
            msg91_otp_template_id = ?,
            msg91_sender_id = ?,
            msg91_welcome_user_template_id = ?,
            msg91_welcome_rider_template_id = ?,
            smtp_host = ?,
            smtp_port = ?,
            smtp_username = ?,
            smtp_password = ?,
            smtp_from_name = ?,
            firebase_project_id = ?,
            firebase_client_email = ?,
            firebase_private_key = ?,
            fcm_push_enabled = ?,
            welcome_push_enabled = ?,
            welcome_email_enabled = ?,
            demo_mode = ?
        WHERE id = 1
    ');
    $stmt->execute([
        $otpMode,
        $authKey,
        $otpTpl,
        $senderId,
        $userTpl,
        $riderTpl,
        $smtpHost,
        $smtpPort,
        $smtpUser,
        $smtpPass,
        $smtpFrom,
        $fbProj,
        $fbEmail,
        $fbKey,
        $fcmOn,
        $pushOn,
        $emailOn,
        $demoMode,
    ]);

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

function formatIndianMobileForMsg91(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone);
    if (strlen($digits) === 10) {
        return '91' . $digits;
    }
    return $digits;
}

function sendMsg91Otp(array $settings, string $phone, string $otp): array
{
    $authKey    = trim((string)($settings['msg91_auth_key'] ?? ''));
    $templateId = trim((string)($settings['msg91_otp_template_id'] ?? ''));

    if ($authKey === '' || $templateId === '' || !function_exists('curl_init')) {
        return ['sent' => false, 'reason' => 'MSG91 authkey or OTP template_id not configured'];
    }

    $mobile   = formatIndianMobileForMsg91($phone);
    $endpoint = 'https://control.msg91.com/api/v5/otp';
    $payload  = json_encode([
        'template_id' => $templateId,
        'mobile'      => $mobile,
        'otp'         => $otp,
    ]);

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'authkey: ' . $authKey,
        ],
    ]);
    $raw  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    $decoded = json_decode((string)$raw, true);
    $ok = ($err === '' && $code >= 200 && $code < 300 && (($decoded['type'] ?? '') !== 'error'));
    return [
        'sent'     => $ok,
        'http'     => $code,
        'response' => $err !== '' ? $err : substr((string)$raw, 0, 500),
    ];
}

function sendMsg91FlowSms(array $settings, string $phone, string $templateId, array $vars = []): array
{
    $authKey = trim((string)($settings['msg91_auth_key'] ?? ''));
    if ($authKey === '' || $templateId === '' || !function_exists('curl_init')) {
        return ['sent' => false, 'reason' => 'MSG91 authkey or flow template_id not configured'];
    }

    $mobile   = formatIndianMobileForMsg91($phone);
    $endpoint = 'https://control.msg91.com/api/v5/flow/';
    $payload  = json_encode([
        'template_id' => $templateId,
        'short_url'   => '0',
        'recipients'  => [
            array_merge(['mobiles' => $mobile], $vars),
        ],
    ]);

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'authkey: ' . $authKey,
        ],
    ]);
    $raw  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    $decoded = json_decode((string)$raw, true);
    $ok = ($err === '' && $code >= 200 && $code < 300 && (($decoded['type'] ?? '') !== 'error'));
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

    if ($mode === 'msg91' && $settings['has_msg91_key'] && $settings['msg91_otp_template_id'] !== '') {
        $tpl = $settings['msg91_otp_template_id'];
        $res = sendMsg91Otp($settings, $phone, $otp);
        logNotificationAttempt(
            $pdo,
            null,
            $role,
            'msg91_otp',
            $phone,
            $tpl,
            $res['sent'] ? 'sent' : 'failed',
            $res['response'] ?? ($res['reason'] ?? null)
        );
        if ($res['sent']) {
            return ['mode' => 'msg91', 'expose_dev_otp' => false, 'sent' => true];
        }
    }

    logNotificationAttempt($pdo, null, $role, 'dev_otp', $phone, null, 'dev_mode', 'OTP returned in dev payload');
    return ['mode' => 'dev', 'expose_dev_otp' => true, 'sent' => true];
}

function sendSmtpEmail(array $settings, string $toEmail, string $toName, string $subject, string $htmlBody): array
{
    $host = trim((string)($settings['smtp_host'] ?? 'mail.gojatra.in'));
    $port = (int)($settings['smtp_port'] ?? 465);
    $user = trim((string)($settings['smtp_username'] ?? 'care@gojatra.in'));
    $pass = (string)($settings['smtp_password'] ?? '');
    $fromName = trim((string)($settings['smtp_from_name'] ?? 'Go Jatra')) ?: 'Go Jatra';

    if ($host === '' || $user === '' || $pass === '') {
        return ['sent' => false, 'reason' => 'SMTP password or credentials not configured'];
    }

    $transport = ($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $errno = 0;
    $errstr = '';
    $sock = @stream_socket_client($transport, $errno, $errstr, 10);
    if (!$sock) {
        return ['sent' => false, 'reason' => "SMTP connect failed: {$errstr} ({$errno})"];
    }

    stream_set_timeout($sock, 10);
    $read = function () use ($sock): string {
        $data = '';
        while (($line = fgets($sock, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') break;
        }
        return $data;
    };
    $cmd = function (string $command) use ($sock, $read): string {
        fwrite($sock, $command . "\r\n");
        return $read();
    };

    try {
        $read();
        $ehlo = $cmd('EHLO ' . ($_SERVER['HTTP_HOST'] ?? 'gojatra.in'));
        if ($port === 587 && stripos($ehlo, 'STARTTLS') !== false) {
            $cmd('STARTTLS');
            stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            $cmd('EHLO ' . ($_SERVER['HTTP_HOST'] ?? 'gojatra.in'));
        }

        $cmd('AUTH LOGIN');
        $cmd(base64_encode($user));
        $authResp = $cmd(base64_encode($pass));
        if (!str_starts_with(trim($authResp), '235')) {
            fclose($sock);
            return ['sent' => false, 'reason' => 'SMTP auth failed: ' . trim($authResp)];
        }

        $cmd("MAIL FROM:<{$user}>");
        $cmd("RCPT TO:<{$toEmail}>");
        $cmd('DATA');

        $headers = [
            "From: {$fromName} <{$user}>",
            "To: {$toName} <{$toEmail}>",
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
        ];
        $safeBody = str_replace("\r\n.", "\r\n..", $htmlBody);
        $dataResp = $cmd(implode("\r\n", $headers) . "\r\n\r\n" . $safeBody . "\r\n.");
        $cmd('QUIT');
        fclose($sock);

        $ok = str_starts_with(trim($dataResp), '250');
        return ['sent' => $ok, 'response' => trim($dataResp)];
    } catch (Throwable $e) {
        @fclose($sock);
        return ['sent' => false, 'reason' => $e->getMessage()];
    }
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
            ? $settings['msg91_welcome_rider_template_id']
            : $settings['msg91_welcome_user_template_id'];

        if ($settings['has_msg91_key'] && $tpl !== '') {
            $res = sendMsg91FlowSms($settings, $phone, $tpl, ['name' => $name]);
            logNotificationAttempt(
                $pdo,
                $userId,
                $role,
                'msg91_welcome',
                $phone,
                $tpl,
                $res['sent'] ? 'sent' : 'failed',
                $res['response'] ?? null
            );
        } else {
            logNotificationAttempt($pdo, $userId, $role, 'msg91_welcome', $phone, $tpl ?: null, 'queued_no_key', 'Waiting for MSG91 key/template');
        }
    }

    if ($settings['welcome_push_enabled']) {
        logNotificationAttempt($pdo, $userId, $role, 'push_welcome', $phone ?: (string)$userId, 'welcome_push', 'ready', "Welcome to Go Jatra, {$name}!");
    }
    if ($settings['welcome_email_enabled'] && $email !== '') {
        if (!empty($settings['has_smtp_password'])) {
            $roleLabel = $role === 'rider' ? 'Captain' : 'Rider';
            $subject   = "Welcome to Go Jatra, {$name}!";
            $html      = "<div style='font-family:Arial,sans-serif;padding:20px;color:#111'>"
                       . "<h2 style='color:#0F4C3A'>Welcome to Go Jatra!</h2>"
                       . "<p>Hi {$name},</p>"
                       . "<p>Thank you for registering as a Go Jatra {$roleLabel}. Your account is now active.</p>"
                       . "<p>For any support, reach us at <strong>care@gojatra.in</strong> or call <strong>9088188440</strong>.</p>"
                       . "<p>Team Go Jatra</p></div>";
            $mailRes = sendSmtpEmail($settings, $email, $name, $subject, $html);
            logNotificationAttempt(
                $pdo,
                $userId,
                $role,
                'email_welcome',
                $email,
                'welcome_email',
                $mailRes['sent'] ? 'sent' : 'failed',
                $mailRes['response'] ?? ($mailRes['reason'] ?? null)
            );
        } else {
            logNotificationAttempt($pdo, $userId, $role, 'email_welcome', $email, 'welcome_email', 'queued_no_smtp_pass', 'Waiting for care@gojatra.in SMTP password');
        }
    }
}

function sendRideReceiptEmail(PDO $pdo, array $ride, float $finalFare): void
{
    $settings = getNotificationSettings($pdo);
    if (empty($settings['has_smtp_password'])) {
        return;
    }

    $userId = (int)($ride['user_id'] ?? 0);
    if ($userId <= 0) {
        return;
    }

    $uStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = ? LIMIT 1');
    $uStmt->execute([$userId]);
    $user = $uStmt->fetch();
    $email = trim((string)($user['email'] ?? ''));
    $name  = trim((string)($user['name'] ?? 'Customer'));
    if ($email === '') {
        return;
    }

    $rideCode = htmlspecialchars((string)($ride['ride_code'] ?? ''), ENT_QUOTES, 'UTF-8');
    $pickup   = htmlspecialchars((string)($ride['pickup_address'] ?? ''), ENT_QUOTES, 'UTF-8');
    $drop     = htmlspecialchars((string)($ride['drop_address'] ?? ''), ENT_QUOTES, 'UTF-8');
    $distKm   = number_format((float)($ride['distance_km'] ?? 0), 2);
    $payMode  = strtoupper(htmlspecialchars((string)($ride['payment_mode'] ?? 'CASH'), ENT_QUOTES, 'UTF-8'));
    $totalStr = number_format($finalFare, 2);

    $subject = "Go Jatra Ride Receipt — #{$rideCode}";
    $html = "<div style='font-family:Arial,sans-serif;padding:20px;color:#111;max-width:560px'>"
          . "<h2 style='color:#0F4C3A;margin-bottom:4px'>Go Jatra — Ride Receipt</h2>"
          . "<p style='color:#555;margin-top:0'>Ride ID: <strong>#{$rideCode}</strong></p>"
          . "<p>Hi {$name}, thank you for riding with Go Jatra!</p>"
          . "<table style='width:100%;border-collapse:collapse;margin:14px 0;font-size:14px'>"
          . "<tr><td style='padding:6px 0;color:#666'>Pickup</td><td style='padding:6px 0;text-align:right'>{$pickup}</td></tr>"
          . "<tr><td style='padding:6px 0;color:#666'>Drop</td><td style='padding:6px 0;text-align:right'>{$drop}</td></tr>"
          . "<tr><td style='padding:6px 0;color:#666'>Distance</td><td style='padding:6px 0;text-align:right'>{$distKm} km</td></tr>"
          . "<tr><td style='padding:6px 0;color:#666'>Payment Mode</td><td style='padding:6px 0;text-align:right'>{$payMode}</td></tr>"
          . "<tr style='border-top:1px solid #ddd'><td style='padding:10px 0;font-weight:bold'>Total Paid</td>"
          . "<td style='padding:10px 0;text-align:right;font-weight:bold;color:#0F4C3A'>&#8377;{$totalStr}</td></tr>"
          . "</table>"
          . "<p style='font-size:12px;color:#666'>Need help? Contact <strong>care@gojatra.in</strong> or call <strong>9088188440</strong>.</p>"
          . "</div>";

    $mailRes = sendSmtpEmail($settings, $email, $name, $subject, $html);
    logNotificationAttempt(
        $pdo,
        $userId,
        'user',
        'email_receipt',
        $email,
        'ride_receipt',
        $mailRes['sent'] ? 'sent' : 'failed',
        $mailRes['response'] ?? ($mailRes['reason'] ?? null)
    );
}

function ensureUserFcmColumn(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'fcm_token'")->fetch();
        if (!$col) {
            $pdo->exec('ALTER TABLE users ADD COLUMN fcm_token VARCHAR(500) DEFAULT NULL');
        }
    } catch (Throwable $ignored) {
    }
}

function saveUserFcmToken(PDO $pdo, int $userId, string $token): void
{
    ensureUserFcmColumn($pdo);
    $clean = trim($token);
    if ($userId <= 0 || $clean === '') {
        return;
    }
    $pdo->prepare('UPDATE users SET fcm_token = ? WHERE id = ?')->execute([$clean, $userId]);
}

function base64UrlEncodeStr(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function getFirebaseAccessToken(array $settings): ?string
{
    $email = trim((string)($settings['firebase_client_email'] ?? ''));
    $pkey  = str_replace('\n', "\n", trim((string)($settings['firebase_private_key'] ?? '')));
    if ($email === '' || $pkey === '' || !function_exists('openssl_sign') || !function_exists('curl_init')) {
        return null;
    }

    $now     = time();
    $header  = base64UrlEncodeStr(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claim   = base64UrlEncodeStr(json_encode([
        'iss'   => $email,
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud'   => 'https://oauth2.googleapis.com/token',
        'iat'   => $now,
        'exp'   => $now + 3600,
    ]));
    $signingInput = $header . '.' . $claim;
    $signature    = '';
    if (!@openssl_sign($signingInput, $signature, $pkey, OPENSSL_ALGO_SHA256)) {
        return null;
    }
    $jwt = $signingInput . '.' . base64UrlEncodeStr($signature);

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $jwt,
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 6,
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);
    $decoded = json_decode((string)$raw, true);
    return is_array($decoded) && !empty($decoded['access_token']) ? (string)$decoded['access_token'] : null;
}

function sendFcmPushToUser(
    PDO $pdo,
    int $userId,
    string $role,
    string $title,
    string $body,
    array $data = []
): void {
    try {
        ensureUserFcmColumn($pdo);
        $settings = getNotificationSettings($pdo);
        if (empty($settings['fcm_push_enabled']) || empty($settings['has_firebase_key'])) {
            logNotificationAttempt($pdo, $userId, $role, 'fcm_push', (string)$userId, $title, 'queued_no_firebase', 'Add Firebase service account in Admin Settings');
            return;
        }

        $tStmt = $pdo->prepare('SELECT fcm_token FROM users WHERE id = ? LIMIT 1');
        $tStmt->execute([$userId]);
        $token = trim((string)($tStmt->fetchColumn() ?: ''));
        if ($token === '') {
            logNotificationAttempt($pdo, $userId, $role, 'fcm_push', (string)$userId, $title, 'skipped_no_device_token', 'Device has not registered FCM token yet');
            return;
        }

        $accessToken = getFirebaseAccessToken($settings);
        if (!$accessToken) {
            logNotificationAttempt($pdo, $userId, $role, 'fcm_push', $token, $title, 'failed', 'Could not obtain OAuth2 token from Firebase service account');
            return;
        }

        $projectId = trim((string)$settings['firebase_project_id']);
        $endpoint  = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        $stringData = [];
        foreach ($data as $k => $v) {
            $stringData[(string)$k] = (string)$v;
        }
        $payload = json_encode([
            'message' => [
                'token'        => $token,
                'notification' => ['title' => $title, 'body' => $body],
                'data'         => $stringData,
                'android'      => ['priority' => 'high'],
            ],
        ]);

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $accessToken,
            ],
        ]);
        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        $ok = ($err === '' && $code >= 200 && $code < 300);
        logNotificationAttempt(
            $pdo,
            $userId,
            $role,
            'fcm_push',
            substr($token, 0, 40),
            $title,
            $ok ? 'sent' : 'failed',
            $err !== '' ? $err : substr((string)$raw, 0, 300)
        );
    } catch (Throwable $ignored) {
    }
}
