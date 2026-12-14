<?php
/**
 * Shared Helper for Subscriptions & Midnight Expiry Calculation
 */

function syncExpiredSubscriptions(PDO $pdo): void
{
    $pdo->exec('UPDATE rider_subscriptions SET status = "expired" WHERE status = "active" AND expires_at <= NOW()');
    $pdo->exec('
        UPDATE subscription_plans
        SET status = "inactive"
        WHERE status = "active"
          AND to_date IS NOT NULL
          AND (
              (end_time IS NOT NULL AND end_time != "" AND TIMESTAMP(to_date, end_time) <= NOW())
              OR
              ((end_time IS NULL OR end_time = "") AND DATE_ADD(TIMESTAMP(to_date, "00:00:00"), INTERVAL 1 DAY) <= NOW())
          )
    ');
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

/**
 * Calculate expiry datetime:
 * - If calendar_date is given WITHOUT end_time -> expires at 12:00 AM midnight when date changes (next day 00:00:00)
 * - If calendar_date is given WITH end_time    -> expires at calendar_date + end_time
 * - If only duration days/hours is given       -> expires at midnight after duration_days (or +hours if unit=hours)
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
        // Date changes & hits 12:00 AM midnight after calendar_date
        return date('Y-m-d 00:00:00', strtotime($calendarDate . ' +1 day'));
    }

    if ($durationUnit === 'hours') {
        $baseTs = strtotime("+$durationValue hours");
        if ($endTime !== null && $endTime !== '') {
            $targetDate = date('Y-m-d', $baseTs);
            $normalizedTime = strlen($endTime) === 5 ? $endTime . ':00' : $endTime;
            return date('Y-m-d H:i:s', strtotime("$targetDate $normalizedTime"));
        }
        return date('Y-m-d H:i:s', $baseTs);
    }

    $days = normalizeDurationDays($durationValue, $durationUnit);
    $targetDate = date('Y-m-d', strtotime("+$days days"));

    if ($endTime !== null && $endTime !== '') {
        $normalizedTime = strlen($endTime) === 5 ? $endTime . ':00' : $endTime;
        return date('Y-m-d H:i:s', strtotime("$targetDate $normalizedTime"));
    }

    // Default: ends at midnight 12:00 AM after target day ends
    return date('Y-m-d 00:00:00', strtotime($targetDate . ' +1 day'));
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
    $fromDate  = $row['from_date'] ?? null;
    $toDate    = $row['to_date'] ?? ($row['calendar_date'] ?? null);
    $startTime = $row['start_time'] ?? null;
    $endTime   = $row['end_time'] ?? null;

    $startsAt = null;
    if ($fromDate !== null && $fromDate !== '') {
        $normStart = ($startTime !== null && $startTime !== '')
            ? (strlen($startTime) === 5 ? $startTime . ':00' : $startTime)
            : '00:00:00';
        $startsAt = "$fromDate $normStart";
    }

    $expiresAt = ($toDate !== null && $toDate !== '')
        ? calculateSubscriptionExpiry((int)$row['duration_value'], $row['duration_unit'], $toDate, $endTime)
        : null;

    $remainingSeconds = $expiresAt !== null ? max(0, strtotime($expiresAt) - time()) : null;
    $remainingDays    = $remainingSeconds !== null ? (int)ceil($remainingSeconds / 86400) : null;
    $isExpired        = $expiresAt !== null ? (strtotime($expiresAt) <= time()) : false;

    return [
        'id'                => (int)$row['id'],
        'plan_code'         => $row['plan_code'],
        'vehicle_type'      => $row['vehicle_type'],
        'vehicle_name'      => $row['vehicle_name'] ?? ucwords(str_replace('_', ' ', $row['vehicle_type'])),
        'amount'            => (float)$row['amount'],
        'duration_value'      => (int)$row['duration_value'],
        'duration_unit'       => $row['duration_unit'],
        'duration_days'       => (int)$row['duration_days'],
        'from_date'           => $fromDate,
        'to_date'             => $toDate,
        'start_time'          => $startTime,
        'end_time'            => $endTime,
        'starts_at'           => $startsAt,
        'expires_at'          => $expiresAt,
        'remaining_seconds'   => $remainingSeconds,
        'remaining_days'      => $remainingDays,
        'is_expired'          => $isExpired,
        'status'              => $row['status'],
        'subscribers_count'   => isset($row['subscribers_count']) ? (int)$row['subscribers_count'] : 0,
        'created_at'          => $row['created_at'],
        'updated_at'          => $row['updated_at'],
    ];
}

function getRiderSubscriptionState(PDO $pdo, int $riderId): array
{
    $active = null;
    $lastSub = null;
    $subStatus = 'none';

    try {
        syncExpiredSubscriptions($pdo);

        $activeStmt = $pdo->prepare('
            SELECT rs.*, sp.plan_code, vc.name AS vehicle_name
            FROM rider_subscriptions rs
            LEFT JOIN subscription_plans sp ON rs.plan_id = sp.id
            LEFT JOIN vehicle_categories vc ON rs.vehicle_type = vc.slug
            WHERE rs.rider_id = ? AND rs.status = "active" AND rs.expires_at > NOW()
            ORDER BY rs.id DESC LIMIT 1
        ');
        $activeStmt->execute([$riderId]);
        $row = $activeStmt->fetch();

        if ($row) {
            $remSec = max(0, strtotime($row['expires_at']) - time());
            $active = [
                'id'                => (int)$row['id'],
                'subscription_code' => $row['subscription_code'],
                'plan_id'           => (int)$row['plan_id'],
                'plan_code'         => $row['plan_code'],
                'vehicle_type'      => $row['vehicle_type'],
                'vehicle_name'      => $row['vehicle_name'] ?? ucfirst((string)$row['vehicle_type']),
                'amount_paid'       => (float)$row['amount_paid'],
                'payment_mode'      => $row['payment_mode'],
                'txn_reference'     => $row['txn_reference'],
                'duration_days'     => (int)$row['duration_days'],
                'starts_at'         => $row['starts_at'],
                'expires_at'        => $row['expires_at'],
                'remaining_seconds' => $remSec,
                'remaining_days'    => (int)ceil($remSec / 86400),
                'status'            => $row['status'],
            ];
            $subStatus = 'active';
        } else {
            // Ensure expired/unsubscribed riders cannot stay online
            $pdo->prepare('UPDATE rider_profiles SET is_online = 0 WHERE user_id = ? AND is_online = 1')
                ->execute([$riderId]);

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

    return [
        'has_active_subscription' => $active !== null,
        'subscription_status'     => $subStatus,
        'active_subscription'     => $active,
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

    $pdo->prepare('UPDATE rider_subscriptions SET status = "expired" WHERE rider_id = ? AND status = "active"')
        ->execute([$riderId]);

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

    $remSec = max(0, strtotime($expiresAt) - time());
    return [
        'id'                => $subId,
        'subscription_code' => $subCode,
        'plan_id'           => $planId,
        'plan_code'         => $planCode,
        'vehicle_type'      => $vehicleType,
        'amount_paid'       => $amount,
        'payment_mode'      => $paymentMode,
        'txn_reference'     => $finalTxnRef,
        'duration_days'     => $durationDays,
        'starts_at'         => $startsAt,
        'expires_at'        => $expiresAt,
        'remaining_seconds' => $remSec,
        'remaining_days'    => (int)ceil($remSec / 86400),
        'status'            => 'active',
    ];
}
