<?php
/**
 * Shared Helper for Subscriptions & Midnight Expiry Calculation
 */

function syncExpiredSubscriptions(PDO $pdo): void
{
    $pdo->exec('UPDATE rider_subscriptions SET status = "expired" WHERE status = "active" AND expires_at <= NOW()');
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
    return [
        'id'                  => (int)$row['id'],
        'plan_code'           => $row['plan_code'],
        'vehicle_category_id' => $row['vehicle_category_id'] !== null ? (int)$row['vehicle_category_id'] : null,
        'vehicle_type'        => $row['vehicle_type'],
        'vehicle_name'        => $row['vehicle_name'] ?? ucfirst($row['vehicle_type']),
        'amount'              => (float)$row['amount'],
        'duration_value'      => (int)$row['duration_value'],
        'duration_unit'       => $row['duration_unit'],
        'duration_days'       => (int)$row['duration_days'],
        'from_date'           => $row['from_date'] ?? null,
        'to_date'             => $row['to_date'] ?? ($row['calendar_date'] ?? null),
        'start_time'          => $row['start_time'] ?? null,
        'end_time'            => $row['end_time'] ?? null,
        'status'              => $row['status'],
        'subscribers_count'   => isset($row['subscribers_count']) ? (int)$row['subscribers_count'] : 0,
        'created_at'          => $row['created_at'],
        'updated_at'          => $row['updated_at'],
    ];
}
