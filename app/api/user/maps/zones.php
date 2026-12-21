<?php
/**
 * User App: Fetch Active Service Zones (Polygons)
 * Endpoint: GET /app/api/user/maps/zones
 */

require_once __DIR__ . '/../../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../../shared/zone_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

authenticate($pdo, 'user');

try {
    $stmt = $pdo->query('SELECT * FROM service_zones WHERE is_active = 1 ORDER BY id ASC');
    $zones = array_map('formatZoneRow', $stmt->fetchAll());

    sendResponse(true, 'Active service zones fetched.', [
        'zones_count' => count($zones),
        'zones'       => $zones,
    ]);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
