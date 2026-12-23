<?php
/**
 * Rider App: Captain Wallet Balance, +/- Transactions & Self-Deposit Recharge API
 * Endpoint: GET  /app/api/rider/wallet/transactions
 *           POST /app/api/rider/wallet/transactions  {"action": "recharge", "amount": 200, "note": "..."}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/wallet_helper.php';

$auth    = authenticate($pdo, 'rider');
$riderId = (int)$auth['user_id'];
$method  = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'POST') {
        $input  = getJsonInput();
        $action = strtolower(trim((string)($input['action'] ?? 'recharge')));
        $amount = round((float)($input['amount'] ?? 0), 2);
        $note   = trim((string)($input['note'] ?? 'Captain Wallet Recharge'));

        if ($action !== 'recharge' || $amount <= 0 || $amount > 50000) {
            sendResponse(false, 'Please enter a valid recharge amount (₹1 - ₹50,000).', null, 422);
        }

        $pdo->beginTransaction();
        $txnRef = 'RWLT-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        creditSelfAddedWallet($pdo, $riderId, $amount, $txnRef, 'upi', $note !== '' ? $note : 'Captain Wallet Recharge');
        $pdo->commit();
    } elseif ($method !== 'GET') {
        sendResponse(false, 'Method not allowed.', null, 405);
    }

    $bd = getWalletBreakdown($pdo, $riderId, 'rider');

    $txStmt = $pdo->prepare('
        SELECT id, txn_reference, amount, type, category, payment_mode, status, notes, created_at
        FROM transactions
        WHERE user_id = ?
        ORDER BY id DESC
        LIMIT 50
    ');
    $txStmt->execute([$riderId]);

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

    sendResponse(true, $method === 'POST' ? 'Captain wallet recharged successfully.' : 'Captain wallet transactions fetched.', [
        'wallet_balance'       => $bd['balance'],
        'self_added_balance'   => $bd['self_added_balance'],
        'withdrawable_balance' => $bd['withdrawable_balance'],
        'promo_balance'        => $bd['promo_balance'],
        'transactions'         => $items,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
