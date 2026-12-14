<?php
/**
 * Shared Helper for Dynamic Rider Incentives & Auto Bonus Crediting
 */

require_once __DIR__ . '/earnings_helper.php';

function ensureIncentivesTables(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS rider_incentives (
            id INT AUTO_INCREMENT PRIMARY KEY,
            incentive_code VARCHAR(32) NOT NULL UNIQUE,
            title VARCHAR(120) NOT NULL,
            description VARCHAR(255) NOT NULL,
            vehicle_type VARCHAR(50) NULL,
            period_type ENUM("today", "week", "month") NOT NULL DEFAULT "today",
            target_rides INT NOT NULL,
            bonus_amount DECIMAL(10,2) NOT NULL,
            status ENUM("active", "inactive") NOT NULL DEFAULT "active",
            starts_at DATETIME NULL,
            ends_at DATETIME NULL,
            created_by INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_inc_status (status),
            INDEX idx_inc_period (period_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ');

    $pdo->exec('
        CREATE TABLE IF NOT EXISTS rider_incentive_claims (
            id INT AUTO_INCREMENT PRIMARY KEY,
            incentive_id INT NOT NULL,
            rider_id INT NOT NULL,
            period_key VARCHAR(32) NOT NULL,
            bonus_amount DECIMAL(10,2) NOT NULL,
            txn_reference VARCHAR(60) NOT NULL,
            claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_inc_claim (incentive_id, rider_id, period_key),
            INDEX idx_claim_rider (rider_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ');
}

function getIncentivePeriodKey(string $periodType, string $startAt): string
{
    $ts = strtotime($startAt) ?: time();
    return match ($periodType) {
        'week'  => date('o-\WW', $ts),
        'month' => date('Y-m', $ts),
        default => date('Y-m-d', $ts),
    };
}

function formatIncentiveRow(array $row): array
{
    return [
        'id'             => (int)$row['id'],
        'incentive_code' => $row['incentive_code'],
        'title'          => $row['title'],
        'description'    => $row['description'],
        'vehicle_type'   => $row['vehicle_type'] ?: 'all',
        'period_type'    => $row['period_type'],
        'target_rides'   => (int)$row['target_rides'],
        'bonus_amount'   => (float)$row['bonus_amount'],
        'status'         => $row['status'],
        'starts_at'      => $row['starts_at'],
        'ends_at'        => $row['ends_at'],
        'claims_count'   => isset($row['claims_count']) ? (int)$row['claims_count'] : 0,
        'total_credited' => isset($row['total_credited']) ? (float)$row['total_credited'] : 0.0,
        'created_at'     => $row['created_at'],
        'updated_at'     => $row['updated_at'],
    ];
}

function evaluateAndCreditRiderIncentives(
    PDO $pdo,
    int $riderId,
    string $vehicleType,
    string $selectedPeriod = 'today',
    int $weekOffset = 0
): array {
    ensureIncentivesTables($pdo);

    $stmt = $pdo->prepare('
        SELECT *
        FROM rider_incentives
        WHERE status = "active"
          AND (vehicle_type IS NULL OR vehicle_type = "" OR vehicle_type = "all" OR vehicle_type = ?)
          AND (starts_at IS NULL OR starts_at <= NOW())
          AND (ends_at IS NULL OR ends_at >= NOW())
        ORDER BY period_type ASC, target_rides ASC, id DESC
    ');
    $stmt->execute([$vehicleType]);
    $rows = $stmt->fetchAll();

    if (empty($rows)) {
        return [];
    }

    $ridesCountCache = [];
    $result = [];

    foreach ($rows as $row) {
        $incId      = (int)$row['id'];
        $pType      = (string)$row['period_type'];
        $target     = max(1, (int)$row['target_rides']);
        $bonus      = (float)$row['bonus_amount'];
        $useOffset  = ($pType === 'week' && $selectedPeriod === 'week') ? $weekOffset : 0;
        $range      = resolveEarningsDateRange($pType, $useOffset);
        $periodKey  = getIncentivePeriodKey($pType, $range['start_at']);
        $cacheKey   = $pType . '_' . $useOffset;

        if (!isset($ridesCountCache[$cacheKey])) {
            $rStmt = $pdo->prepare('
                SELECT COUNT(*)
                FROM rides
                WHERE rider_id = ?
                  AND status = "completed"
                  AND completed_at BETWEEN ? AND ?
            ');
            $rStmt->execute([$riderId, $range['start_at'], $range['end_at']]);
            $ridesCountCache[$cacheKey] = (int)$rStmt->fetchColumn();
        }
        $completedRides = $ridesCountCache[$cacheKey];

        $claimStmt = $pdo->prepare('
            SELECT id FROM rider_incentive_claims
            WHERE incentive_id = ? AND rider_id = ? AND period_key = ?
            LIMIT 1
        ');
        $claimStmt->execute([$incId, $riderId, $periodKey]);
        $isClaimed = (bool)$claimStmt->fetch();

        // Auto-credit bonus to rider wallet when target is met for current period
        if (!$isClaimed && $completedRides >= $target && $useOffset === 0 && $bonus > 0) {
            try {
                $pdo->beginTransaction();
                $recheck = $pdo->prepare('
                    SELECT id FROM rider_incentive_claims
                    WHERE incentive_id = ? AND rider_id = ? AND period_key = ?
                    FOR UPDATE
                ');
                $recheck->execute([$incId, $riderId, $periodKey]);
                if (!$recheck->fetch()) {
                    $txnRef = 'INC-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
                    $pdo->prepare('
                        INSERT INTO rider_incentive_claims (incentive_id, rider_id, period_key, bonus_amount, txn_reference)
                        VALUES (?, ?, ?, ?, ?)
                    ')->execute([$incId, $riderId, $periodKey, $bonus, $txnRef]);

                    $pdo->prepare('INSERT IGNORE INTO wallets (user_id, balance) VALUES (?, 0.00)')
                        ->execute([$riderId]);
                    $pdo->prepare('UPDATE wallets SET balance = balance + ? WHERE user_id = ?')
                        ->execute([$bonus, $riderId]);

                    $pdo->prepare('
                        INSERT INTO transactions (txn_reference, user_id, amount, type, category, payment_mode, status, notes)
                        VALUES (?, ?, ?, "credit", "incentive", "wallet", "success", ?)
                    ')->execute([$txnRef, $riderId, $bonus, "Incentive bonus: {$row['title']} ($periodKey)"]);
                }
                $pdo->commit();
                $isClaimed = true;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }
        }

        $result[] = [
            'id'              => (string)$incId,
            'incentive_code'  => $row['incentive_code'],
            'title'           => $row['title'],
            'description'     => $row['description'],
            'vehicle_type'    => $row['vehicle_type'] ?: 'all',
            'period_type'     => $pType,
            'completed_rides' => min($completedRides, $target),
            'target_rides'    => $target,
            'bonus_amount'    => $bonus,
            'expires_at'      => $range['end_at'],
            'is_claimed'      => $isClaimed,
        ];
    }

    return $result;
}
