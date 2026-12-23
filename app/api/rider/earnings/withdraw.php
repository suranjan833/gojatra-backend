<?php
/**
 * Rider Withdrawal Request API
 * Endpoint: GET  /app/api/rider/earnings/withdraw (Withdrawal history & balance)
 *           POST /app/api/rider/earnings/withdraw (Submit withdrawal: {"amount": 500, "payout_mode": "bank|upi"})
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/earnings_helper.php';
require_once __DIR__ . '/../../../../shared/wallet_helper.php';

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];
$method    = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    try {
        $bd = getWalletBreakdown($pdo, $riderId, 'rider');

        sendResponse(true, 'Withdrawals fetched successfully.', [
            'wallet_balance'       => $bd['balance'],
            'self_added_balance'   => $bd['self_added_balance'],
            'withdrawable_balance' => $bd['withdrawable_balance'],
            'payout_account'       => getRiderPayoutAccount($pdo, $riderId),
            'withdrawals'          => getRiderWithdrawals($pdo, $riderId, 30),
        ]);
    } catch (PDOException $e) {
        sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
    }
}

if ($method === 'POST') {
    $input      = getJsonInput();
    $amount     = isset($input['amount']) && is_numeric($input['amount']) ? round((float)$input['amount'], 2) : 0.00;
    $payoutMode = strtolower(trim((string)($input['payout_mode'] ?? '')));

    $errors = [];
    if ($amount < 10) {
        $errors['amount'][] = 'Minimum withdrawal amount is ₹10.';
    }
    if (!in_array($payoutMode, ['bank', 'upi'], true)) {
        $errors['payout_mode'][] = 'payout_mode must be bank or upi.';
    }
    if (!empty($errors)) {
        sendResponse(false, 'Validation failed.', null, 422, $errors);
    }

    try {
        ensurePayoutTables($pdo);

        $uStmt = $pdo->prepare('SELECT status FROM users WHERE id = ? AND role = "rider" LIMIT 1');
        $uStmt->execute([$riderId]);
        $userRow = $uStmt->fetch();
        if (!$userRow || $userRow['status'] === 'suspended') {
            sendResponse(false, 'Suspended riders cannot request withdrawals.', null, 403);
        }

        $payoutAccount = getRiderPayoutAccount($pdo, $riderId);
        if ($payoutMode === 'bank' && !$payoutAccount['has_bank']) {
            sendResponse(false, 'Please add your Bank Account details before withdrawing via Bank.', null, 422);
        }
        if ($payoutMode === 'upi' && !$payoutAccount['has_upi']) {
            sendResponse(false, 'Please add your UPI ID before withdrawing via UPI.', null, 422);
        }

        $pdo->beginTransaction();
        ensureWalletRow($pdo, $riderId);

        $wStmt = $pdo->prepare('SELECT balance, self_added_balance, promo_balance FROM wallets WHERE user_id = ? FOR UPDATE');
        $wStmt->execute([$riderId]);
        $wallet = $wStmt->fetch() ?: ['balance' => 0, 'self_added_balance' => 0, 'promo_balance' => 0];
        $balance      = max(0.0, (float)$wallet['balance']);
        $promo        = min($balance, max(0.0, (float)$wallet['promo_balance']));
        $selfAdded    = min($balance, max(0.0, (float)$wallet['self_added_balance']));
        $withdrawable = max(0.0, round(min($balance - $promo, $selfAdded), 2));

        if ($withdrawable < $amount) {
            $pdo->rollBack();
            $msg = $withdrawable <= 0
                ? 'You cannot withdraw unless you add money yourself to your wallet. Your existing wallet balance can be used to buy Captain subscriptions.'
                : "You can only withdraw up to ₹{$withdrawable} (the amount you deposited yourself). Remaining balance can be used for Captain subscriptions.";
            sendResponse(false, $msg, [
                'wallet_balance'       => round($balance, 2),
                'withdrawable_balance' => $withdrawable,
                'requested'            => $amount,
            ], 400);
        }

        $newBalance   = max(0.0, round($balance - $amount, 2));
        $newSelfAdded = max(0.0, round($selfAdded - $amount, 2));
        $pdo->prepare('UPDATE wallets SET balance = ?, self_added_balance = ? WHERE user_id = ?')
            ->execute([$newBalance, $newSelfAdded, $riderId]);
        syncMirrorWalletColumns($pdo, $riderId, $newBalance);

        $wdrCode = 'WDR-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $snapshot = $payoutMode === 'bank'
            ? $payoutAccount['account_number_masked'] . ' (' . $payoutAccount['ifsc_code'] . ')'
            : $payoutAccount['upi_id'];
        $upiSnapshot = $payoutMode === 'upi' ? $payoutAccount['upi_id'] : null;

        $pdo->prepare('
            INSERT INTO rider_withdrawals
            (withdrawal_code, rider_id, amount, payout_mode, account_snapshot, upi_id, status)
            VALUES (?, ?, ?, ?, ?, ?, "pending")
        ')->execute([$wdrCode, $riderId, $amount, $payoutMode, $snapshot, $upiSnapshot]);

        $wdrId = (int)$pdo->lastInsertId();
        $txnMode = $payoutMode === 'upi' ? 'upi' : 'netbanking';

        $pdo->prepare('
            INSERT INTO transactions (txn_reference, user_id, amount, type, category, payment_mode, status, notes)
            VALUES (?, ?, ?, "debit", "withdrawal", ?, "pending", ?)
        ')->execute([$wdrCode, $riderId, $amount, $txnMode, "Rider withdrawal $wdrCode to $snapshot"]);

        $pdo->commit();

        $newWithdrawable = round($withdrawable - $amount, 2);

        sendResponse(true, 'Withdrawal request submitted successfully.', [
            'wallet_balance'       => $newBalance,
            'withdrawable_balance' => $newWithdrawable,
            'withdrawal' => [
                'id'               => $wdrId,
                'withdrawal_code'  => $wdrCode,
                'amount'           => $amount,
                'payout_mode'      => $payoutMode,
                'account_snapshot' => $snapshot,
                'upi_id'           => $upiSnapshot,
                'status'           => 'pending',
                'created_at'       => date('Y-m-d H:i:s'),
            ],
            'withdrawals' => getRiderWithdrawals($pdo, $riderId, 20),
        ], 201);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
    }
}

sendResponse(false, 'Method not allowed. Use GET or POST.', null, 405);
