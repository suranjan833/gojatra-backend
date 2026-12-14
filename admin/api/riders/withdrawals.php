<?php
/**
 * Admin Rider Withdrawals Management API
 * Endpoint: GET  /admin/api/riders/withdrawals?status=pending|completed|rejected
 *           POST /admin/api/riders/withdrawals {"withdrawal_id": 1, "action": "complete|reject", "txn_reference": "...", "note": "..."}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/earnings_helper.php';

authenticate($pdo, 'admin');
ensurePayoutTables($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $where = [];
    $params = [];
    if (!empty($_GET['status']) && in_array($_GET['status'], ['pending', 'processing', 'completed', 'rejected'], true)) {
        $where[] = 'rw.status = ?';
        $params[] = $_GET['status'];
    }
    if (!empty($_GET['rider_id'])) {
        $where[] = 'rw.rider_id = ?';
        $params[] = (int)$_GET['rider_id'];
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $stmt = $pdo->prepare("
        SELECT rw.*, u.name AS rider_name, u.phone AS rider_phone
        FROM rider_withdrawals rw
        INNER JOIN users u ON rw.rider_id = u.id
        $whereSql
        ORDER BY rw.id DESC
        LIMIT 100
    ");
    $stmt->execute($params);

    sendResponse(true, 'Rider withdrawals fetched.', [
        'withdrawals' => $stmt->fetchAll(),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input  = getJsonInput();
    $wdrId  = (int)($input['withdrawal_id'] ?? 0);
    $action = strtolower(trim((string)($input['action'] ?? '')));
    $txnRef = trim((string)($input['txn_reference'] ?? ''));
    $note   = trim((string)($input['note'] ?? $input['reason'] ?? ''));

    if ($wdrId <= 0 || !in_array($action, ['complete', 'reject'], true)) {
        sendResponse(false, 'Valid withdrawal_id and action (complete|reject) are required.', null, 422);
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT * FROM rider_withdrawals WHERE id = ? FOR UPDATE');
        $stmt->execute([$wdrId]);
        $wdr = $stmt->fetch();
        if (!$wdr) {
            $pdo->rollBack();
            sendResponse(false, 'Withdrawal request not found.', null, 404);
        }
        if (in_array($wdr['status'], ['completed', 'rejected'], true)) {
            $pdo->rollBack();
            sendResponse(false, 'Withdrawal has already been processed.', null, 400);
        }

        if ($action === 'complete') {
            $pdo->prepare('
                UPDATE rider_withdrawals
                SET status = "completed", txn_reference = NULLIF(?, ""), admin_note = NULLIF(?, ""), processed_at = NOW()
                WHERE id = ?
            ')->execute([$txnRef, $note, $wdrId]);
            $pdo->prepare('UPDATE transactions SET status = "success" WHERE txn_reference = ?')->execute([$wdr['withdrawal_code']]);
            $msg = 'Withdrawal marked completed.';
        } else {
            // Refund balance back to rider wallet
            $pdo->prepare('UPDATE wallets SET balance = balance + ? WHERE user_id = ?')
                ->execute([(float)$wdr['amount'], (int)$wdr['rider_id']]);
            $pdo->prepare('
                UPDATE rider_withdrawals
                SET status = "rejected", admin_note = NULLIF(?, ""), processed_at = NOW()
                WHERE id = ?
            ')->execute([$note, $wdrId]);
            $pdo->prepare('UPDATE transactions SET status = "failed" WHERE txn_reference = ?')->execute([$wdr['withdrawal_code']]);
            $msg = 'Withdrawal rejected and balance refunded to rider wallet.';
        }

        $pdo->commit();
        sendResponse(true, $msg, ['withdrawal_id' => $wdrId, 'action' => $action]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
    }
}

sendResponse(false, 'Method not allowed.', null, 405);
