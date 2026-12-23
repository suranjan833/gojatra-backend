<?php
/**
 * Admin Delete Ad Banner API
 * Endpoint: DELETE /admin/api/ads/delete
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/ads_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    sendResponse(false, 'Method not allowed. Use DELETE.', null, 405);
}

authenticate($pdo, 'admin');
ensureAdBannersTable($pdo);

$input = getJsonInput();
$id    = (int)($input['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    sendResponse(false, 'Valid ad banner id is required.', null, 422);
}

try {
    $stmt = $pdo->prepare('SELECT image FROM ad_banners WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        sendResponse(false, 'Ad banner not found.', null, 404);
    }

    $pdo->prepare('DELETE FROM ad_banners WHERE id = ?')->execute([$id]);
    deleteAdImage($row['image']);

    sendResponse(true, 'Ad banner deleted successfully.', ['id' => $id]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
