<?php
/**
 * User App: Clear Cancellation Pending Due API
 * Endpoint: POST /app/api/user/rides/clear_due
 * Body: {"payment_mode": "upi|wallet|card|cashfree", "payment_reference": "..."}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/fare_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$auth = authenticate($pdo, 'user');
$userId = (int)$auth['user_id'];

$input = getJsonInput();
$paymentMode = strtolower(trim((string)($input['payment_mode'] ?? 'upi')));
$paymentRef  = trim((string)($input['payment_reference'] ?? ''));

if (!in_array($paymentMode, ['wallet', 'upi', 'card', 'cashfree'], true)) {
    sendResponse(false, 'Invalid payment_mode. Use wallet, upi, card, or cashfree.', null, 422);
}

try {
    $pendingDue = getUserPendingDue($pdo, $userId);
    if ($pendingDue <= 0) {
        sendResponse(true, 'No pending due on your account.', ['pending_due' => 0.0, 'cleared_amount' => 0.0]);
    }

    $pdo->beginTransaction();

    if ($paymentMode === 'wallet') {
        $wStmt = $pdo->prepare('SELECT balance FROM wallets WHERE user_id = ? LIMIT 1 FOR UPDATE');
        $wStmt->execute([$userId]);
        $wallet = $wStmt->fetch();
        $balance = $wallet ? (float)$wallet['balance'] : 0.0;
        if ($balance < $pendingDue) {
            $pdo->rollBack();
            sendResponse(false, "Insufficient GoPay Wallet balance (₹{$balance}) to clear ₹{$pendingDue} due.", ['wallet_balance' => $balance, 'pending_due' => $pendingDue], 422);
        }
        $pdo->prepare('UPDATE wallets SET balance = balance - ? WHERE user_id = ?')->execute([$pendingDue, $userId]);
    }

    $pdo->prepare('UPDATE users SET pending_due = 0.00 WHERE id = ?')->execute([$userId]);

    $txnRef = $paymentRef !== '' ? $paymentRef : ('DUE-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)));
    $pdo->prepare('
        INSERT INTO transactions (txn_reference, user_id, amount, type, category, payment_mode, status, notes)
        VALUES (?, ?, ?, "debit", "pending_due_clearance", ?, "success", "Cleared pending cancellation due")
    ')->execute([$txnRef, $userId, $pendingDue, $paymentMode]);

    $pdo->commit();

    sendResponse(true, "Pending due of ₹{$pendingDue} cleared! You can book rides now.", [
        'cleared_amount' => $pendingDue,
        'pending_due'    => 0.0,
        'txn_reference'  => $txnRef,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
