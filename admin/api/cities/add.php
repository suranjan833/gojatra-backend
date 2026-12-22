<?php
/**
 * Admin Add City API
 * Endpoint: POST /admin/api/cities/add
 * Body: {"name": "Asansol", "state": "West Bengal"}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/city_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

$input = getJsonInput();
$name  = preg_replace('/\s+/', ' ', trim((string)($input['name'] ?? '')));
$state = trim((string)($input['state'] ?? ''));

if (strlen($name) < 2) {
    sendResponse(false, 'Enter a city name with at least 2 letters.', null, 422, [
        'name' => ['Enter a city name with at least 2 letters.'],
    ]);
}

try {
    ensureCitiesTable($pdo);

    $dup = $pdo->prepare('SELECT id FROM cities WHERE LOWER(name) = LOWER(?) LIMIT 1');
    $dup->execute([$name]);
    if ($dup->fetch()) {
        sendResponse(false, "{$name} already exists.", null, 409, [
            'name' => ["{$name} already exists."],
        ]);
    }

    $stmt = $pdo->prepare('
        INSERT INTO cities (name, state, is_active, created_by)
        VALUES (?, NULLIF(?, ""), 1, ?)
    ');
    $stmt->execute([$name, $state, $adminId]);

    $id = (int)$pdo->lastInsertId();
    $fetch = $pdo->prepare('SELECT * FROM cities WHERE id = ? LIMIT 1');
    $fetch->execute([$id]);

    sendResponse(true, "{$name} added successfully.", formatCityRow($fetch->fetch()), 201);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
