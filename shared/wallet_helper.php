<?php
/**
 * Shared Wallet Helper
 * Separates self-added withdrawable money from coupon/promo money and rider bonus credits.
 */

function ensureWalletSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $cols = $pdo->query('SHOW COLUMNS FROM wallets')->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('self_added_balance', $cols, true)) {
            $pdo->exec('ALTER TABLE wallets ADD COLUMN self_added_balance DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER balance');
        }
        if (!in_array('promo_balance', $cols, true)) {
            $pdo->exec('ALTER TABLE wallets ADD COLUMN promo_balance DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER self_added_balance');
        }
    } catch (Throwable $e) {
    }
}

function ensureWalletRow(PDO $pdo, int $userId): void
{
    ensureWalletSchema($pdo);
    $pdo->prepare('INSERT IGNORE INTO wallets (user_id, balance, self_added_balance, promo_balance) VALUES (?, 0.00, 0.00, 0.00)')
        ->execute([$userId]);
}

function getWalletBreakdown(PDO $pdo, int $userId, string $role = 'user'): array
{
    ensureWalletRow($pdo, $userId);
    $stmt = $pdo->prepare('SELECT balance, self_added_balance, promo_balance FROM wallets WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch() ?: ['balance' => 0, 'self_added_balance' => 0, 'promo_balance' => 0];

    $balance = max(0.0, round((float)$row['balance'], 2));
    $promo   = min($balance, max(0.0, round((float)$row['promo_balance'], 2)));
    $selfAdd = min($balance, max(0.0, round((float)$row['self_added_balance'], 2)));

    // Both user and rider can only withdraw money they personally added (never promo/coupon/bonus credits)
    $withdrawable = max(0.0, round(min($balance - $promo, $selfAdd), 2));

    return [
        'balance'              => $balance,
        'self_added_balance'   => $selfAdd,
        'promo_balance'        => $promo,
        'withdrawable_balance' => $withdrawable,
    ];
}

function syncMirrorWalletColumns(PDO $pdo, int $userId, float $newBalance): void
{
    try {
        $pdo->prepare('UPDATE users SET wallet_balance = ? WHERE id = ?')->execute([$newBalance, $userId]);
    } catch (Throwable $e) {
    }
    try {
        $pdo->prepare('UPDATE rider_profiles SET wallet_balance = ? WHERE user_id = ?')->execute([$newBalance, $userId]);
    } catch (Throwable $e) {
    }
}

function creditSelfAddedWallet(
    PDO $pdo,
    int $userId,
    float $amount,
    string $txnRef,
    string $paymentMode = 'upi',
    string $notes = 'Wallet Recharge'
): array {
    ensureWalletRow($pdo, $userId);
    $pdo->prepare('
        UPDATE wallets
        SET balance = COALESCE(balance, 0) + ?,
            self_added_balance = COALESCE(self_added_balance, 0) + ?
        WHERE user_id = ?
    ')->execute([$amount, $amount, $userId]);

    $pdo->prepare('
        INSERT INTO transactions (txn_reference, user_id, amount, type, category, payment_mode, status, notes)
        VALUES (?, ?, ?, "credit", "wallet_topup", ?, "success", ?)
    ')->execute([$txnRef, $userId, $amount, $paymentMode, $notes]);

    $bd = getWalletBreakdown($pdo, $userId);
    syncMirrorWalletColumns($pdo, $userId, $bd['balance']);
    return $bd;
}

function creditPromoWallet(
    PDO $pdo,
    int $userId,
    float $amount,
    string $txnRef,
    string $category = 'promo_bonus',
    string $notes = 'Promo Cashback (Ride Only)'
): array {
    ensureWalletRow($pdo, $userId);
    $pdo->prepare('
        UPDATE wallets
        SET balance = COALESCE(balance, 0) + ?,
            promo_balance = COALESCE(promo_balance, 0) + ?
        WHERE user_id = ?
    ')->execute([$amount, $amount, $userId]);

    $pdo->prepare('
        INSERT INTO transactions (txn_reference, user_id, amount, type, category, payment_mode, status, notes)
        VALUES (?, ?, ?, "credit", ?, "wallet", "success", ?)
    ')->execute([$txnRef, $userId, $amount, $category, $notes]);

    $bd = getWalletBreakdown($pdo, $userId);
    syncMirrorWalletColumns($pdo, $userId, $bd['balance']);
    return $bd;
}

/**
 * Deduct wallet balance for ride or subscription usage:
 * Consumes promo_balance first, then remaining non-promo/self-added balance.
 */
function debitWalletForUsage(PDO $pdo, int $userId, float $amount): array
{
    ensureWalletRow($pdo, $userId);
    $stmt = $pdo->prepare('SELECT balance, self_added_balance, promo_balance FROM wallets WHERE user_id = ? FOR UPDATE');
    $stmt->execute([$userId]);
    $row = $stmt->fetch() ?: ['balance' => 0, 'self_added_balance' => 0, 'promo_balance' => 0];

    $balance = max(0.0, (float)$row['balance']);
    $selfAdd = max(0.0, (float)$row['self_added_balance']);
    $promo   = max(0.0, (float)$row['promo_balance']);

    $deduct = min($balance, $amount);
    if ($deduct <= 0) {
        return ['deducted' => 0.0, 'from_promo' => 0.0, 'new_balance' => $balance];
    }

    $fromPromo   = min($promo, $deduct);
    $remAfterPr  = max(0.0, $deduct - $fromPromo);
    $newBalance  = max(0.0, round($balance - $deduct, 2));
    $newPromo    = max(0.0, round($promo - $fromPromo, 2));
    $newSelfAdd  = max(0.0, min($newBalance - $newPromo, round($selfAdd - $remAfterPr, 2)));

    $pdo->prepare('
        UPDATE wallets
        SET balance = ?, promo_balance = ?, self_added_balance = ?
        WHERE user_id = ?
    ')->execute([$newBalance, $newPromo, $newSelfAdd, $userId]);

    syncMirrorWalletColumns($pdo, $userId, $newBalance);
    return ['deducted' => $deduct, 'from_promo' => $fromPromo, 'new_balance' => $newBalance];
}
