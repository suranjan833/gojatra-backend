<?php
/**
 * Admin Customer Account Status Review API (Active / Block / Suspend)
 * Endpoint: POST /admin/api/users/review
 * Body: {"user_id": 12, "status": "active"|"blocked"|"suspended", "reason": "..."}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT'], true)) {
    sendResponse(false, 'Method not allowed. Use POST or PUT.', null, 405);
}

authenticate($pdo, 'admin');

$input  = getJsonInput();
$userId = (int)($input['user_id'] ?? $input['id'] ?? 0);
$rawVal = strtolower(trim((string)($input['status'] ?? $input['action'] ?? '')));

$map = [
    'active'    => 'active',
    'activate'  => 'active',
    'unblock'   => 'active',
    'blocked'   => 'blocked',
    'block'     => 'blocked',
    'suspended' => 'suspended',
    'suspend'   => 'suspended',
];

$nextStatus = $map[$rawVal] ?? '';
if ($userId <= 0 || $nextStatus === '') {
    sendResponse(false, 'Valid user_id and status (active, blocked, suspended) are required.', null, 422);
}

try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'status'");
    $col = $colStmt->fetch();
    if ($col && stripos((string)($col['Type'] ?? ''), 'enum') !== false && stripos((string)$col['Type'], 'suspended') === false) {
        $pdo->exec("ALTER TABLE users MODIFY COLUMN status VARCHAR(30) NOT NULL DEFAULT 'active'");
    }

    $stmt = $pdo->prepare('SELECT id, name, phone, status FROM users WHERE id = ? AND role = "user" LIMIT 1');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if (!$user) {
        sendResponse(false, 'Customer not found.', null, 404);
    }

    $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$nextStatus, $userId]);

    sendResponse(true, "Customer status updated to {$nextStatus}.", [
        'id'     => (int)$user['id'],
        'name'   => $user['name'],
        'phone'  => $user['phone'],
        'status' => $nextStatus,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
