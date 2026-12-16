<?php
/**
 * Admin Delete Offer / Promo API
 * Endpoint: DELETE / POST /admin/api/offers/delete
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['DELETE', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use DELETE or POST.', null, 405);
}

authenticate($pdo, 'admin');

$input = getJsonInput();
$id = (int)($input['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    sendResponse(false, 'Valid id is required.', null, 422, ['id' => ['Valid id is required.']]);
}

try {
    $stmt = $pdo->prepare('SELECT id, code FROM offers_promos WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $offer = $stmt->fetch();
    if (!$offer) {
        sendResponse(false, 'Offer not found.', null, 404);
    }

    $pdo->prepare('DELETE FROM offers_promos WHERE id = ?')->execute([$id]);
    sendResponse(true, 'Offer/promo deleted successfully.', ['id' => $id, 'code' => $offer['code']]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
