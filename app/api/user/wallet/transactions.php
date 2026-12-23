<?php
/**
 * User App: Wallet Balance Breakdown, +/- Transactions, Self-Add Recharge & Withdraw API
 * Endpoint: GET  /app/api/user/wallet/transactions
 *           POST /app/api/user/wallet/transactions
 *                {"action": "recharge", "amount": 200, "note": "..."}
 *                {"action": "withdraw", "amount": 200, "upi_id": "user@okaxis"}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/wallet_helper.php';
require_once __DIR__ . '/../../../../shared/fare_helper.php';

$auth   = authenticate($pdo, 'user');
$userId = (int)$auth['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

try {
    ensurePendingDueColumn($pdo);

    if ($method === 'POST') {
        $input  = getJsonInput();
        $action = strtolower(trim((string)($input['action'] ?? 'recharge')));
        $amount = round((float)($input['amount'] ?? 0), 2);
        $note   = trim((string)($input['note'] ?? 'Wallet Recharge'));

        if ($action === 'recharge') {
            if ($amount <= 0 || $amount > 50000) {
                sendResponse(false, 'Please enter a valid recharge amount (₹1 - ₹50,000).', null, 422);
            }
            $pdo->beginTransaction();
            $txnRef = 'WLT-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            creditSelfAddedWallet($pdo, $userId, $amount, $txnRef, 'upi', $note !== '' ? $note : 'Wallet Recharge');
            $pdo->commit();
        } elseif ($action === 'withdraw') {
            $upiId = trim((string)($input['upi_id'] ?? ''));
            if ($amount < 10 || $amount > 50000) {
                sendResponse(false, 'Please enter a valid withdrawal amount (₹10 - ₹50,000).', null, 422);
            }
            if ($upiId === '' || !str_contains($upiId, '@')) {
                sendResponse(false, 'Please enter a valid UPI ID (e.g. name@okaxis) to withdraw.', null, 422);
            }

            $pdo->beginTransaction();
            ensureWalletRow($pdo, $userId);
            $stmt = $pdo->prepare('SELECT balance, self_added_balance, promo_balance FROM wallets WHERE user_id = ? FOR UPDATE');
            $stmt->execute([$userId]);
            $row = $stmt->fetch() ?: ['balance' => 0, 'self_added_balance' => 0, 'promo_balance' => 0];

            $balance      = max(0.0, (float)$row['balance']);
            $promo        = min($balance, max(0.0, (float)$row['promo_balance']));
            $selfAdded    = min($balance, max(0.0, (float)$row['self_added_balance']));
            $withdrawable = max(0.0, round(min($balance - $promo, $selfAdded), 2));

            if ($withdrawable < $amount) {
                $pdo->rollBack();
                $msg = $promo > 0
                    ? "Only money you personally added (₹{$withdrawable}) can be withdrawn. Coupon/promo balance (₹{$promo}) can only be used on rides."
                    : "Insufficient withdrawable balance (Available: ₹{$withdrawable}).";
                sendResponse(false, $msg, [
                    'withdrawable_balance' => $withdrawable,
                    'promo_balance'        => $promo,
                ], 400);
            }

            $newBalance   = max(0.0, round($balance - $amount, 2));
            $newSelfAdded = max(0.0, round($selfAdded - $amount, 2));
            $pdo->prepare('UPDATE wallets SET balance = ?, self_added_balance = ? WHERE user_id = ?')
                ->execute([$newBalance, $newSelfAdded, $userId]);
            syncMirrorWalletColumns($pdo, $userId, $newBalance);

            $txnRef = 'UWDR-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            $pdo->prepare('
                INSERT INTO transactions (txn_reference, user_id, amount, type, category, payment_mode, status, notes)
                VALUES (?, ?, ?, "debit", "withdrawal", "upi", "success", ?)
            ')->execute([$txnRef, $userId, $amount, "Wallet withdrawal to {$upiId}"]);
            $pdo->commit();
        } else {
            sendResponse(false, 'Unsupported wallet action.', null, 422);
        }
    } elseif ($method !== 'GET') {
        sendResponse(false, 'Method not allowed.', null, 405);
    }

    $bd = getWalletBreakdown($pdo, $userId, 'user');
    $pendingDue = getUserPendingDue($pdo, $userId);

    $txStmt = $pdo->prepare('
        SELECT id, txn_reference, amount, type, category, payment_mode, status, notes, created_at
        FROM transactions
        WHERE user_id = ?
        ORDER BY id DESC
        LIMIT 50
    ');
    $txStmt->execute([$userId]);

    $items = [];
    foreach ($txStmt->fetchAll() as $row) {
        $type = strtolower((string)($row['type'] ?? 'credit'));
        $isCredit = $type === 'credit';
        $items[] = [
            'id'            => (int)$row['id'],
            'txn_reference' => (string)($row['txn_reference'] ?? ''),
            'title'         => (string)($row['notes'] ?: ucwords(str_replace('_', ' ', (string)($row['category'] ?? 'Transaction')))),
            'subtitle'      => strtoupper((string)($row['payment_mode'] ?? 'WALLET')) . ' • ' . (string)($row['created_at'] ?? ''),
            'amount'        => (float)($row['amount'] ?? 0),
            'type'          => $isCredit ? 'credit' : 'debit',
            'category'      => (string)($row['category'] ?? ''),
            'is_credit'     => $isCredit,
            'sign'          => $isCredit ? '+' : '-',
            'status'        => (string)($row['status'] ?? 'success'),
            'created_at'    => (string)($row['created_at'] ?? ''),
        ];
    }

    $msg = match (true) {
        $method === 'POST' && ($action ?? '') === 'withdraw' => 'Withdrawal processed to your UPI ID.',
        $method === 'POST' => 'Wallet recharged successfully.',
        default => 'Wallet transactions fetched.',
    };

    sendResponse(true, $msg, [
        'wallet_balance'       => $bd['balance'],
        'self_added_balance'   => $bd['self_added_balance'],
        'withdrawable_balance' => $bd['withdrawable_balance'],
        'promo_balance'        => $bd['promo_balance'],
        'pending_due'          => round($pendingDue, 2),
        'transactions'         => $items,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
