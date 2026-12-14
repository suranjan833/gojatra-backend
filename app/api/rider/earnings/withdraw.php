<?php
/**
 * Rider Withdrawal Request API
 * Endpoint: GET  /app/api/rider/earnings/withdraw (Withdrawal history & balance)
 *           POST /app/api/rider/earnings/withdraw (Submit withdrawal: {"amount": 500, "payout_mode": "bank|upi"})
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/earnings_helper.php';

$authRider = authenticate($pdo, 'rider');
$riderId   = (int)$authRider['user_id'];
$method    = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    try {
        $walletStmt = $pdo->prepare('SELECT COALESCE(balance, 0.00) FROM wallets WHERE user_id = ? LIMIT 1');
        $walletStmt->execute([$riderId]);
        $balance = (float)($walletStmt->fetchColumn() ?: 0.00);

        sendResponse(true, 'Withdrawals fetched successfully.', [
            'withdrawable_balance' => round($balance, 2),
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

        $wStmt = $pdo->prepare('SELECT balance FROM wallets WHERE user_id = ? FOR UPDATE');
        $wStmt->execute([$riderId]);
        $wallet = $wStmt->fetch();
        $balance = (float)($wallet['balance'] ?? 0.00);

        if ($balance < $amount) {
            $pdo->rollBack();
            sendResponse(false, 'Insufficient withdrawable balance.', [
                'withdrawable_balance' => round($balance, 2),
                'requested'            => $amount,
            ], 400);
        }

        $pdo->prepare('UPDATE wallets SET balance = balance - ? WHERE user_id = ?')->execute([$amount, $riderId]);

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

        $newBalance = round($balance - $amount, 2);

        sendResponse(true, 'Withdrawal request submitted successfully.', [
            'withdrawable_balance' => $newBalance,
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
