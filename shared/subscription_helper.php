<?php
/**
 * Shared Helper for Duration-Based Subscriptions, Queued Renewals & Expiry Sync
 */

const SUBSCRIPTION_EXPIRY_WARNING_SECONDS = 7200; // 2 hours
const MAX_QUEUED_SUBSCRIPTIONS = 3;

function syncExpiredSubscriptions(PDO $pdo): void
{
    $pdo->exec('UPDATE rider_subscriptions SET status = "expired" WHERE status = "active" AND expires_at <= NOW()');
}

function normalizeVehicleType(string $type): string
{
    return strtolower((string)preg_replace('/\s+/', '_', trim($type)));
}

function normalizeDurationDays(int $value, string $unit): int
{
    return match ($unit) {
        'months' => $value * 30,
        'hours'  => max(1, (int)ceil($value / 24)),
        default  => $value,
    };
}

function calculateDurationSeconds(int $value, string $unit): int
{
    $safeValue = max(1, $value);
    return match ($unit) {
        'hours'  => $safeValue * 3600,
        'months' => $safeValue * 30 * 86400,
        default  => $safeValue * 86400,
    };
}

function riderHasActiveRide(PDO $pdo, int $riderId): bool
{
    try {
        $stmt = $pdo->prepare('
            SELECT id FROM rides
            WHERE rider_id = ? AND status IN ("accepted", "arrived", "in_progress")
            LIMIT 1
        ');
        $stmt->execute([$riderId]);
        return (bool)$stmt->fetch();
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Compute start & expiry timestamps for a rider purchase/renewal.
 * - Starts immediately at NOW() if no active pass exists.
 * - If an active or queued pass exists (expires_at > NOW()), chains onto its expires_at (add-on queue).
 * - Duration in hours/days/months adds exact seconds from starts_at so a 24h/1d recharge ends at the same time of day.
 */
function computeRiderSubscriptionWindow(
    PDO $pdo,
    int $riderId,
    int $durationValue,
    string $durationUnit = 'hours',
    ?string $overrideToDate = null,
    ?string $overrideEndTime = null,
    ?string $city = null
): array {
    syncExpiredSubscriptions($pdo);

    $latestStmt = $pdo->prepare('
        SELECT expires_at
        FROM rider_subscriptions
        WHERE rider_id = ? AND status = "active" AND expires_at > NOW()
        ORDER BY expires_at DESC
        LIMIT 1
    ');
    $latestStmt->execute([$riderId]);
    $latestRow = $latestStmt->fetch();

    $trialStatus   = getSubscriptionTrialStatus($pdo, $city);
    $isTrialActive = !empty($trialStatus['is_free_trial_active']);
    $trialEndTs    = null;
    if ($isTrialActive) {
        $effectiveEnd = (!empty($trialStatus['extension_enabled']) && !empty($trialStatus['extended_until']))
            ? (string)$trialStatus['extended_until']
            : (string)$trialStatus['trial_end_date'];
        $parsedEnd = strtotime($effectiveEnd . ' +1 day 00:00:00');
        if ($parsedEnd !== false && $parsedEnd > time()) {
            $trialEndTs = $parsedEnd;
        }
    }

    $nowTs    = time();
    $isQueued = false;
    $startTs  = $nowTs;

    if ($latestRow && strtotime((string)$latestRow['expires_at']) > $nowTs) {
        $startTs  = strtotime((string)$latestRow['expires_at']);
        $isQueued = true;
    }
    if ($trialEndTs !== null && $trialEndTs > $startTs) {
        $startTs  = $trialEndTs;
        $isQueued = true;
    }

    $startsAt = date('Y-m-d H:i:s', $startTs);

    if ($overrideToDate !== null && $overrideToDate !== '') {
        $expiresAt = calculateSubscriptionExpiry($durationValue, $durationUnit, $overrideToDate, $overrideEndTime);
    } else {
        $durationSeconds = calculateDurationSeconds($durationValue, $durationUnit);
        $expiresAt = date('Y-m-d H:i:s', $startTs + $durationSeconds);
    }

    return [
        'starts_at'  => $startsAt,
        'expires_at' => $expiresAt,
        'is_queued'  => $isQueued,
    ];
}

/**
 * Calculate expiry datetime (kept for optional date-range overrides).
 */
function calculateSubscriptionExpiry(
    int $durationValue,
    string $durationUnit = 'days',
    ?string $calendarDate = null,
    ?string $endTime = null
): string {
    if ($calendarDate !== null && $calendarDate !== '') {
        if ($endTime !== null && $endTime !== '') {
            $normalizedTime = strlen($endTime) === 5 ? $endTime . ':00' : $endTime;
            return date('Y-m-d H:i:s', strtotime("$calendarDate $normalizedTime"));
        }
        return date('Y-m-d 00:00:00', strtotime($calendarDate . ' +1 day'));
    }

    $durationSeconds = calculateDurationSeconds($durationValue, $durationUnit);
    return date('Y-m-d H:i:s', time() + $durationSeconds);
}

function validateDateRangeAndTime(
    ?string $fromDate,
    ?string $toDate,
    ?string $startTime = null,
    ?string $endTime = null
): array {
    $errors = [];
    $validFrom = false;
    $validTo   = false;

    if ($fromDate !== null && $fromDate !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $fromDate);
        if (!$d || $d->format('Y-m-d') !== $fromDate) {
            $errors['from_date'][] = 'from_date must be in YYYY-MM-DD format.';
        } else {
            $validFrom = true;
        }
    }
    if ($toDate !== null && $toDate !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $toDate);
        if (!$d || $d->format('Y-m-d') !== $toDate) {
            $errors['to_date'][] = 'to_date must be in YYYY-MM-DD format.';
        } else {
            $validTo = true;
        }
    }
    if ($validFrom && $validTo && strtotime($toDate) < strtotime($fromDate)) {
        $errors['to_date'][] = 'to_date must be on or after from_date.';
    }
    if ($startTime !== null && $startTime !== '') {
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $startTime)) {
            $errors['start_time'][] = 'start_time must be in HH:MM or HH:MM:SS (24-hour) format.';
        }
    }
    if ($endTime !== null && $endTime !== '') {
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $endTime)) {
            $errors['end_time'][] = 'end_time must be in HH:MM or HH:MM:SS (24-hour) format.';
        }
    }
    return $errors;
}

function calculateSubscriptionStart(?string $fromDate = null, ?string $startTime = null): string
{
    $datePart = ($fromDate !== null && $fromDate !== '') ? $fromDate : date('Y-m-d');
    if ($startTime !== null && $startTime !== '') {
        $normalizedTime = strlen($startTime) === 5 ? $startTime . ':00' : $startTime;
        return "$datePart $normalizedTime";
    }
    if ($fromDate !== null && $fromDate !== '' && $fromDate > date('Y-m-d')) {
        return "$datePart 00:00:00";
    }
    return date('Y-m-d H:i:s');
}

function formatPlanRow(array $row): array
{
    $durationValue   = (int)$row['duration_value'];
    $durationUnit    = (string)$row['duration_unit'];
    $durationSeconds = calculateDurationSeconds($durationValue, $durationUnit);
    $durationHours   = (int)round($durationSeconds / 3600);

    return [
        'id'                => (int)$row['id'],
        'plan_code'         => $row['plan_code'],
        'city'              => (string)($row['city'] ?? ''),
        'vehicle_type'      => $row['vehicle_type'],
        'vehicle_name'      => $row['vehicle_name'] ?? ucwords(str_replace('_', ' ', (string)$row['vehicle_type'])),
        'amount'            => (float)$row['amount'],
        'duration_value'    => $durationValue,
        'duration_unit'     => $durationUnit,
        'duration_hours'    => $durationHours,
        'duration_days'     => (int)$row['duration_days'],
        'days'              => (int)$row['duration_days'],
        'status'            => $row['status'],
        'subscribers_count' => isset($row['subscribers_count']) ? (int)$row['subscribers_count'] : 0,
        'created_at'        => $row['created_at'],
        'updated_at'        => $row['updated_at'],
    ];
}

function ensureSubscriptionSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $cityCol = $pdo->query("SHOW COLUMNS FROM subscription_plans LIKE 'city'")->fetch();
        if (!$cityCol) {
            $pdo->exec("ALTER TABLE subscription_plans ADD COLUMN city VARCHAR(100) NOT NULL DEFAULT '' AFTER plan_code");
        }
        $unitCol = $pdo->query("SHOW COLUMNS FROM subscription_plans LIKE 'duration_unit'")->fetch();
        if ($unitCol && stripos((string)($unitCol['Type'] ?? ''), 'enum') !== false && stripos((string)$unitCol['Type'], 'hours') === false) {
            $pdo->exec("ALTER TABLE subscription_plans MODIFY COLUMN duration_unit VARCHAR(20) NOT NULL DEFAULT 'days'");
        }
    } catch (Throwable $e) {
    }

    try {
        $pdo->exec('
            CREATE TABLE IF NOT EXISTS subscription_trial_settings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                city VARCHAR(100) NOT NULL DEFAULT "",
                trial_enabled TINYINT(1) NOT NULL DEFAULT 1,
                trial_start_date DATE NOT NULL,
                trial_end_date DATE NOT NULL,
                extension_enabled TINYINT(1) NOT NULL DEFAULT 0,
                extended_until DATE DEFAULT NULL,
                updated_by INT DEFAULT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_trial_city (city)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    } catch (Throwable $e) {
    }
}

function formatTrialRow(array $row): array
{
    $today = date('Y-m-d');
    $enabled = (bool)$row['trial_enabled'];
    $extEnabled = (bool)$row['extension_enabled'];
    $effectiveEnd = ($extEnabled && !empty($row['extended_until']))
        ? (string)$row['extended_until']
        : (string)$row['trial_end_date'];
    $isActiveNow = $enabled && $today >= (string)$row['trial_start_date'] && $today <= $effectiveEnd;

    return [
        'city'                => (string)($row['city'] ?? ''),
        'trial_enabled'       => $enabled,
        'trial_start_date'    => (string)$row['trial_start_date'],
        'trial_end_date'      => (string)$row['trial_end_date'],
        'extension_enabled'   => $extEnabled,
        'extended_until'      => $row['extended_until'] ? (string)$row['extended_until'] : null,
        'is_free_trial_active'=> $isActiveNow,
    ];
}

function getSubscriptionTrialStatus(PDO $pdo, ?string $city = null): array
{
    ensureSubscriptionSchema($pdo);
    $cityName = trim((string)$city);

    if ($cityName !== '') {
        $stmt = $pdo->prepare('SELECT * FROM subscription_trial_settings WHERE LOWER(city) = LOWER(?) LIMIT 1');
        $stmt->execute([$cityName]);
        $row = $stmt->fetch();
        if ($row) {
            return formatTrialRow($row);
        }
    }

    $gStmt = $pdo->query("SELECT * FROM subscription_trial_settings WHERE city = '' LIMIT 1");
    $gRow = $gStmt ? $gStmt->fetch() : false;
    if ($gRow) {
        return formatTrialRow($gRow);
    }

    return [
        'city'                => $cityName !== '' ? $cityName : 'Default',
        'trial_enabled'       => true,
        'trial_start_date'    => date('Y-m-d'),
        'trial_end_date'      => date('Y-m-d', strtotime('+30 days')),
        'extension_enabled'   => false,
        'extended_until'      => null,
        'is_free_trial_active'=> true,
    ];
}

function formatRiderSubscriptionItem(array $row): array
{
    $nowTs     = time();
    $startsTs  = strtotime((string)$row['starts_at']);
    $expiresTs = strtotime((string)$row['expires_at']);
    $rawStatus = (string)$row['status'];

    $isQueued = $rawStatus === 'active' && $startsTs > $nowTs && $expiresTs > $nowTs;
    $displayStatus = $isQueued ? 'queued' : $rawStatus;

    if ($rawStatus === 'active' && $expiresTs > $nowTs) {
        $remSec = $isQueued ? max(0, $expiresTs - $startsTs) : max(0, $expiresTs - $nowTs);
    } else {
        $remSec = 0;
    }

    return [
        'id'                => (int)$row['id'],
        'subscription_code' => $row['subscription_code'],
        'plan_id'           => (int)$row['plan_id'],
        'plan_code'         => $row['plan_code'],
        'vehicle_type'      => $row['vehicle_type'],
        'vehicle_name'      => $row['vehicle_name'] ?? ucwords(str_replace('_', ' ', (string)$row['vehicle_type'])),
        'amount_paid'       => (float)$row['amount_paid'],
        'payment_mode'      => $row['payment_mode'],
        'txn_reference'     => $row['txn_reference'],
        'duration_days'     => (int)$row['duration_days'],
        'starts_at'         => $row['starts_at'],
        'expires_at'        => $row['expires_at'],
        'remaining_seconds' => $remSec,
        'remaining_days'    => $remSec > 0 ? (int)ceil($remSec / 86400) : 0,
        'is_queued'         => $isQueued,
        'status'            => $displayStatus,
    ];
}

function getRiderSubscriptionState(PDO $pdo, int $riderId, ?string $city = null): array
{
    $active = null;
    $queued = [];
    $lastSub = null;
    $subStatus = 'none';
    $overallExpiresAt = null;
    $totalRemainingSeconds = 0;
    $hasOngoingRide = false;
    $trialStatus = getSubscriptionTrialStatus($pdo, $city);
    $isTrialActive = !empty($trialStatus['is_free_trial_active']);

    try {
        syncExpiredSubscriptions($pdo);
        $hasOngoingRide = riderHasActiveRide($pdo, $riderId);

        $activeStmt = $pdo->prepare('
            SELECT rs.*, sp.plan_code, vc.name AS vehicle_name
            FROM rider_subscriptions rs
            LEFT JOIN subscription_plans sp ON rs.plan_id = sp.id
            LEFT JOIN vehicle_categories vc ON rs.vehicle_type = vc.slug
            WHERE rs.rider_id = ? AND rs.status = "active" AND rs.expires_at > NOW()
            ORDER BY rs.starts_at ASC, rs.id ASC
        ');
        $activeStmt->execute([$riderId]);
        $rows = $activeStmt->fetchAll();

        if (!empty($rows)) {
            foreach ($rows as $row) {
                $item = formatRiderSubscriptionItem($row);
                if ($active === null && !$item['is_queued']) {
                    $active = $item;
                } else {
                    $queued[] = $item;
                }
            }

            if ($active === null && !$isTrialActive && !empty($queued)) {
                $active = array_shift($queued);
            }

            $lastRow = end($rows);
            $overallExpiresAt = (string)$lastRow['expires_at'];
            $totalRemainingSeconds = max(0, strtotime($overallExpiresAt) - time());
            $subStatus = 'active';
        } else {
            if ($isTrialActive) {
                $effectiveEnd = (!empty($trialStatus['extension_enabled']) && !empty($trialStatus['extended_until']))
                    ? (string)$trialStatus['extended_until']
                    : (string)$trialStatus['trial_end_date'];
                $trialEndTs = strtotime($effectiveEnd . ' +1 day 00:00:00');
                if ($trialEndTs !== false && $trialEndTs > time()) {
                    $overallExpiresAt = date('Y-m-d H:i:s', $trialEndTs);
                    $totalRemainingSeconds = $trialEndTs - time();
                }
            }
            // Do not disturb an active trip or active free trial; only set offline once neither applies
            if (!$hasOngoingRide && !$isTrialActive) {
                $pdo->prepare('UPDATE rider_profiles SET is_online = 0 WHERE user_id = ? AND is_online = 1')
                    ->execute([$riderId]);
            }

            $lastStmt = $pdo->prepare('
                SELECT rs.id, rs.subscription_code, rs.plan_id, sp.plan_code, rs.vehicle_type,
                       rs.amount_paid, rs.starts_at, rs.expires_at, rs.status
                FROM rider_subscriptions rs
                LEFT JOIN subscription_plans sp ON rs.plan_id = sp.id
                WHERE rs.rider_id = ?
                ORDER BY rs.id DESC LIMIT 1
            ');
            $lastStmt->execute([$riderId]);
            $lastRow = $lastStmt->fetch();
            if ($lastRow) {
                $subStatus = 'expired';
                $lastSub = [
                    'id'                => (int)$lastRow['id'],
                    'subscription_code' => $lastRow['subscription_code'],
                    'plan_id'           => (int)$lastRow['plan_id'],
                    'plan_code'         => $lastRow['plan_code'],
                    'vehicle_type'      => $lastRow['vehicle_type'],
                    'amount_paid'       => (float)$lastRow['amount_paid'],
                    'starts_at'         => $lastRow['starts_at'],
                    'expires_at'        => $lastRow['expires_at'],
                    'status'            => $lastRow['status'],
                ];
            }
        }
    } catch (PDOException $e) {
        // Keep safe defaults if subscription tables are unavailable
    }

    $hasPaidActive = $active !== null;
    $hasActive = $hasPaidActive || $isTrialActive;
    $effectiveStatus = $hasPaidActive ? $subStatus : ($isTrialActive ? 'free_trial' : $subStatus);
    $queuedCount = count($queued);
    $expiringSoon = $hasPaidActive
        && $queuedCount === 0
        && $totalRemainingSeconds > 0
        && $totalRemainingSeconds <= SUBSCRIPTION_EXPIRY_WARNING_SECONDS;

    return [
        'has_active_subscription' => $hasActive,
        'is_free_trial_active'    => $isTrialActive,
        'trial_status'            => $trialStatus,
        'subscription_status'     => $effectiveStatus,
        'active_subscription'     => $active,
        'queued_subscriptions'    => $queued,
        'queued_count'            => $queuedCount,
        'max_queued_passes'       => MAX_QUEUED_SUBSCRIPTIONS,
        'can_queue_more'          => $queuedCount < MAX_QUEUED_SUBSCRIPTIONS,
        'overall_expires_at'      => $overallExpiresAt,
        'total_remaining_seconds' => $totalRemainingSeconds,
        'total_remaining_days'    => $totalRemainingSeconds > 0 ? (int)ceil($totalRemainingSeconds / 86400) : 0,
        'expiring_soon'           => $expiringSoon,
        'expiry_warning_seconds'  => SUBSCRIPTION_EXPIRY_WARNING_SECONDS,
        'has_ongoing_ride'        => $hasOngoingRide,
        'can_accept_new_rides'    => $hasActive,
        'last_subscription'       => $lastSub,
    ];
}

function activateRiderSubscription(
    PDO $pdo,
    int $riderId,
    array $plan,
    string $startsAt,
    string $expiresAt,
    int $durationDays,
    string $paymentMode,
    ?string $txnRef = null,
    ?string $notes = null
): array {
    $amount = (float)$plan['amount'];
    $planId = (int)$plan['id'];
    $planCode = (string)($plan['plan_code'] ?? '');
    $vehicleType = (string)$plan['vehicle_type'];

    $subCode = 'RSUB-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    $finalTxnRef = ($txnRef !== null && $txnRef !== '')
        ? $txnRef
        : 'TXN-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));

    $pdo->prepare('
        INSERT INTO rider_subscriptions
        (subscription_code, rider_id, plan_id, vehicle_type, amount_paid, payment_mode, txn_reference, duration_days, starts_at, expires_at, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "active")
    ')->execute([$subCode, $riderId, $planId, $vehicleType, $amount, $paymentMode, $finalTxnRef, $durationDays, $startsAt, $expiresAt]);

    $subId = (int)$pdo->lastInsertId();
    $txnNote = $notes ?: "Rider subscription $subCode ($planCode)";

    $pdo->prepare('
        INSERT INTO transactions (txn_reference, user_id, amount, type, category, payment_mode, status, notes)
        VALUES (?, ?, ?, "debit", "subscription", ?, "success", ?)
    ')->execute([$finalTxnRef, $riderId, $amount, $paymentMode, $txnNote]);

    return formatRiderSubscriptionItem([
        'id'                => $subId,
        'subscription_code' => $subCode,
        'plan_id'           => $planId,
        'plan_code'         => $planCode,
        'vehicle_type'      => $vehicleType,
        'vehicle_name'      => $plan['vehicle_name'] ?? null,
        'amount_paid'       => $amount,
        'payment_mode'      => $paymentMode,
        'txn_reference'     => $finalTxnRef,
        'duration_days'     => $durationDays,
        'starts_at'         => $startsAt,
        'expires_at'        => $expiresAt,
        'status'            => 'active',
    ]);
}
