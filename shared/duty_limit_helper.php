<?php
/**
 * Shared Helper for ODTTA 12-Hour Daily Duty Limit Tracking
 */

const ODTTA_MAX_DAILY_DUTY_SECONDS = 43200; // 12 hours

function ensureRiderDutyLogsTable(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS rider_daily_duty_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rider_id INT NOT NULL,
            duty_date DATE NOT NULL,
            accumulated_seconds INT NOT NULL DEFAULT 0,
            online_started_at DATETIME DEFAULT NULL,
            limit_reached_at DATETIME DEFAULT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_rider_duty_date (rider_id, duty_date),
            INDEX idx_duty_date (duty_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function getTodayDutyDateIst(): string
{
    $tz = new DateTimeZone('Asia/Kolkata');
    return (new DateTimeImmutable('now', $tz))->format('Y-m-d');
}

function getNowIst(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata'));
}

function syncAndGetRiderDutyLimit(PDO $pdo, int $riderId, bool $isCurrentlyOnline): array
{
    ensureRiderDutyLogsTable($pdo);

    $today = getTodayDutyDateIst();
    $now   = getNowIst();

    $stmt = $pdo->prepare('SELECT * FROM rider_daily_duty_logs WHERE rider_id = ? AND duty_date = ? LIMIT 1');
    $stmt->execute([$riderId, $today]);
    $row = $stmt->fetch();

    if (!$row) {
        $startedAt = $isCurrentlyOnline ? $now->format('Y-m-d H:i:s') : null;
        $pdo->prepare('
            INSERT INTO rider_daily_duty_logs (rider_id, duty_date, accumulated_seconds, online_started_at)
            VALUES (?, ?, 0, ?)
        ')->execute([$riderId, $today, $startedAt]);
        $accumulated = 0;
        $onlineStartedAt = $startedAt;
        $limitReachedAt = null;
    } else {
        $accumulated     = (int)$row['accumulated_seconds'];
        $onlineStartedAt = $row['online_started_at'];
        $limitReachedAt  = $row['limit_reached_at'];
    }

    $liveElapsed = 0;
    if ($isCurrentlyOnline && !empty($onlineStartedAt)) {
        $startDt = new DateTimeImmutable($onlineStartedAt, new DateTimeZone('Asia/Kolkata'));
        $liveElapsed = max(0, $now->getTimestamp() - $startDt->getTimestamp());
    }

    $totalUsed = min(ODTTA_MAX_DAILY_DUTY_SECONDS, $accumulated + $liveElapsed);
    $remaining = max(0, ODTTA_MAX_DAILY_DUTY_SECONDS - $totalUsed);
    $limitReached = $totalUsed >= ODTTA_MAX_DAILY_DUTY_SECONDS;

    if ($limitReached && $isCurrentlyOnline) {
        $pdo->prepare('UPDATE rider_profiles SET is_online = 0 WHERE user_id = ?')->execute([$riderId]);
        $pdo->prepare('
            UPDATE rider_daily_duty_logs
            SET accumulated_seconds = ?, online_started_at = NULL, limit_reached_at = COALESCE(limit_reached_at, ?)
            WHERE rider_id = ? AND duty_date = ?
        ')->execute([ODTTA_MAX_DAILY_DUTY_SECONDS, $now->format('Y-m-d H:i:s'), $riderId, $today]);
    }

    $hours = intdiv($remaining, 3600);
    $mins  = intdiv($remaining % 3600, 60);

    return [
        'duty_date'           => $today,
        'used_seconds'        => $totalUsed,
        'remaining_seconds'   => $remaining,
        'max_seconds'         => ODTTA_MAX_DAILY_DUTY_SECONDS,
        'limit_reached'       => $limitReached,
        'limit_reached_at'    => $limitReachedAt,
        'formatted_remaining' => sprintf('%dh %02dm left today', $hours, $mins),
    ];
}

function recordDutyTransition(PDO $pdo, int $riderId, bool $goingOnline, bool $wasOnline): array
{
    $state = syncAndGetRiderDutyLimit($pdo, $riderId, $wasOnline);
    $today = $state['duty_date'];
    $now   = getNowIst()->format('Y-m-d H:i:s');

    if ($goingOnline) {
        if ($state['limit_reached']) {
            return ['blocked' => true, 'duty_limit' => $state];
        }
        $pdo->prepare('
            UPDATE rider_daily_duty_logs
            SET online_started_at = COALESCE(online_started_at, ?)
            WHERE rider_id = ? AND duty_date = ?
        ')->execute([$now, $riderId, $today]);
        return ['blocked' => false, 'duty_limit' => $state];
    }

    $pdo->prepare('
        UPDATE rider_daily_duty_logs
        SET accumulated_seconds = ?, online_started_at = NULL
        WHERE rider_id = ? AND duty_date = ?
    ')->execute([$state['used_seconds'], $riderId, $today]);

    $state['limit_reached'] = $state['used_seconds'] >= ODTTA_MAX_DAILY_DUTY_SECONDS;
    return ['blocked' => false, 'duty_limit' => $state];
}
