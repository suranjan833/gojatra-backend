<?php
/**
 * Shared Helper for Rider Earnings, Week Filtering, Payout Accounts & Withdrawals
 */

function ensurePayoutTables(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS rider_payout_methods (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rider_id INT NOT NULL UNIQUE,
            account_holder_name VARCHAR(120) NULL,
            bank_name VARCHAR(120) NULL,
            account_number VARCHAR(32) NULL,
            ifsc_code VARCHAR(20) NULL,
            upi_id VARCHAR(120) NULL,
            preferred_mode ENUM("bank", "upi") NOT NULL DEFAULT "upi",
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ');

    $pdo->exec('
        CREATE TABLE IF NOT EXISTS rider_withdrawals (
            id INT AUTO_INCREMENT PRIMARY KEY,
            withdrawal_code VARCHAR(40) NOT NULL UNIQUE,
            rider_id INT NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            payout_mode ENUM("bank", "upi") NOT NULL,
            account_snapshot VARCHAR(255) NULL,
            upi_id VARCHAR(120) NULL,
            status ENUM("pending", "processing", "completed", "rejected") NOT NULL DEFAULT "pending",
            txn_reference VARCHAR(100) NULL,
            admin_note VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            processed_at DATETIME NULL,
            INDEX idx_wdr_rider (rider_id),
            INDEX idx_wdr_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ');
}

function resolveEarningsDateRange(string $period, int $weekOffset = 0): array
{
    $period = strtolower(trim($period));
    if (!in_array($period, ['today', 'week', 'month'], true)) {
        $period = 'today';
    }
    $weekOffset = max(0, min(52, $weekOffset));

    if ($period === 'today') {
        $startAt = date('Y-m-d 00:00:00');
        $endAt   = date('Y-m-d 23:59:59');
        $label   = 'Today (' . date('d M') . ')';
    } elseif ($period === 'week') {
        $mondayTs = strtotime('monday this week');
        if ($mondayTs > time()) {
            $mondayTs = strtotime('monday last week');
        }
        if ($weekOffset > 0) {
            $mondayTs = strtotime("-{$weekOffset} weeks", $mondayTs);
        }
        $sundayTs = strtotime('+6 days', $mondayTs);
        $startAt  = date('Y-m-d 00:00:00', $mondayTs);
        $endAt    = date('Y-m-d 23:59:59', $sundayTs);
        $label    = date('d M', $mondayTs) . ' - ' . date('d M', $sundayTs);
    } else {
        $startAt = date('Y-m-01 00:00:00');
        $endAt   = date('Y-m-t 23:59:59');
        $label   = date('F Y');
    }

    return [
        'period'      => $period,
        'week_offset' => $weekOffset,
        'label'       => $label,
        'start_at'    => $startAt,
        'end_at'      => $endAt,
    ];
}

function maskBankAccount(?string $accNo): string
{
    $clean = trim((string)$accNo);
    if ($clean === '') {
        return '';
    }
    $len = strlen($clean);
    if ($len <= 4) {
        return $clean;
    }
    return str_repeat('X', $len - 4) . substr($clean, -4);
}

function formatPayoutMethod(?array $row): array
{
    if (!$row) {
        return [
            'has_bank'              => false,
            'has_upi'               => false,
            'account_holder_name'   => '',
            'bank_name'             => '',
            'account_number_masked' => 'Not Linked',
            'ifsc_code'             => '',
            'upi_id'                => '',
            'preferred_mode'        => 'upi',
        ];
    }

    $hasBank = !empty($row['account_number']) && !empty($row['ifsc_code']);
    $hasUpi  = !empty($row['upi_id']);

    return [
        'has_bank'              => $hasBank,
        'has_upi'               => $hasUpi,
        'account_holder_name'   => (string)($row['account_holder_name'] ?? ''),
        'bank_name'             => (string)($row['bank_name'] ?? ''),
        'account_number_masked' => $hasBank
            ? (trim((string)($row['bank_name'] ?? 'Bank')) . ' • ' . maskBankAccount($row['account_number']))
            : 'Not Linked',
        'ifsc_code'             => (string)($row['ifsc_code'] ?? ''),
        'upi_id'                => (string)($row['upi_id'] ?? ''),
        'preferred_mode'        => (string)($row['preferred_mode'] ?? ($hasUpi ? 'upi' : 'bank')),
    ];
}

function getRiderPayoutAccount(PDO $pdo, int $riderId): array
{
    ensurePayoutTables($pdo);
    $stmt = $pdo->prepare('SELECT * FROM rider_payout_methods WHERE rider_id = ? LIMIT 1');
    $stmt->execute([$riderId]);
    $row = $stmt->fetch() ?: null;
    return formatPayoutMethod($row);
}

function getRiderWithdrawals(PDO $pdo, int $riderId, int $limit = 20): array
{
    ensurePayoutTables($pdo);
    $limit = max(1, min(100, $limit));
    $stmt = $pdo->prepare("
        SELECT id, withdrawal_code, amount, payout_mode, account_snapshot, upi_id,
               status, txn_reference, admin_note, created_at, processed_at
        FROM rider_withdrawals
        WHERE rider_id = ?
        ORDER BY id DESC
        LIMIT $limit
    ");
    $stmt->execute([$riderId]);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = [
            'id'               => (int)$row['id'],
            'withdrawal_code'  => $row['withdrawal_code'],
            'amount'           => (float)$row['amount'],
            'payout_mode'      => $row['payout_mode'],
            'account_snapshot' => $row['account_snapshot'],
            'upi_id'           => $row['upi_id'],
            'status'           => $row['status'],
            'txn_reference'    => $row['txn_reference'],
            'admin_note'       => $row['admin_note'],
            'created_at'       => $row['created_at'],
            'processed_at'     => $row['processed_at'],
        ];
    }
    return $rows;
}
