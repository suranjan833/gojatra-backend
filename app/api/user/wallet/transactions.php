<?php
/**
 * User App: Wallet Balance, +/- Transactions & Recharge API
 * Endpoint: GET  /app/api/user/wallet/transactions
 *           POST /app/api/user/wallet/transactions  {"action": "recharge", "amount": 200, "note": "..."}
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';

$auth   = authenticate($pdo, 'user');
$userId = (int)$auth['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'POST') {
        $input  = getJsonInput();
        $action = strtolower(trim((string)($input['action'] ?? 'recharge')));
        $amount = (float)($input['amount'] ?? 0);
        $note   = trim((string)($input['note'] ?? 'Wallet Recharge'));

        if ($action !== 'recharge' || $amount <= 0 || $amount > 50000) {
            sendResponse(false, 'Please enter a valid recharge amount (₹1 - ₹50,000).', null, 422);
        }

        $pdo->beginTransaction();
        $pdo->prepare('UPDATE users SET wallet_balance = COALESCE(wallet_balance, 0) + ? WHERE id = ?')
            ->execute([$amount, $userId]);

        $txnRef = 'WLT-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $pdo->prepare('
            INSERT INTO transactions (txn_reference, user_id, amount, type, category, payment_mode, status, notes)
            VALUES (?, ?, ?, "credit", "wallet_topup", "upi", "success", ?)
        ')->execute([$txnRef, $userId, $amount, $note !== '' ? $note : 'Wallet Recharge']);
        $pdo->commit();
    } elseif ($method !== 'GET') {
        sendResponse(false, 'Method not allowed.', null, 405);
    }

    $balStmt = $pdo->prepare('SELECT COALESCE(wallet_balance, 0) AS wallet_balance FROM users WHERE id = ? LIMIT 1');
    $balStmt->execute([$userId]);
    $balance = (float)($balStmt->fetchColumn() ?: 0);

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
            'is_credit'     => $isCredit,
            'sign'          => $isCredit ? '+' : '-',
            'status'        => (string)($row['status'] ?? 'success'),
            'created_at'    => (string)($row['created_at'] ?? ''),
        ];
    }

    sendResponse(true, $method === 'POST' ? 'Wallet recharged successfully.' : 'Wallet transactions fetched.', [
        'wallet_balance' => $balance,
        'transactions'   => $items,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
