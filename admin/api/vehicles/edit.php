<?php
/**
 * Admin Edit Vehicle Category API
 * Endpoint: PUT / POST /admin/api/vehicles/edit
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/vehicle_helper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'], true)) {
    sendResponse(false, 'Method not allowed. Use PUT or POST.', null, 405);
}

authenticate($pdo, 'admin');

$input = getJsonInput();
$id = (int)($input['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    sendResponse(false, 'Valid id is required.', null, 422, ['id' => ['Valid id is required.']]);
}

$rules = [];
if (isset($input['name']))        $rules['name']        = 'required|min:2';
if (isset($input['description'])) $rules['description'] = 'required|min:5';
$errors = !empty($rules) ? validateFields($input, $rules) : [];

if ((isset($input['icon']) || isset($input['icon_url']) || isset($input['icon_name']))
    && trim((string)($input['icon'] ?? $input['icon_url'] ?? $input['icon_name'])) === ''
    && empty($_FILES['icon']['tmp_name']) && empty($_FILES['image']['tmp_name'])) {
    $errors['icon'][] = 'The icon field cannot be empty.';
}

if (!empty($errors)) {
    sendResponse(false, 'Validation failed.', null, 422, $errors);
}

$fields = [];
$params = [];

$stringCols = ['name', 'description'];
foreach ($stringCols as $col) {
    if (isset($input[$col])) {
        $fields[] = "$col = ?";
        $params[] = trim((string)$input[$col]);
    }
}

$uploadedIcon = $_FILES['icon'] ?? $_FILES['image'] ?? $_FILES['icon_image'] ?? null;
if ($uploadedIcon && !empty($uploadedIcon['tmp_name'])) {
    $fields[] = 'icon_name = ?';
    $params[] = saveVehicleIcon($uploadedIcon);
} elseif (isset($input['icon']) || isset($input['icon_url']) || isset($input['icon_name'])) {
    $fields[] = 'icon_name = ?';
    $params[] = trim((string)($input['icon'] ?? $input['icon_url'] ?? $input['icon_name']));
}

if (isset($input['slug'])) {
    $slug = makeVehicleSlug((string)$input['slug']);
    $check = $pdo->prepare('SELECT id FROM vehicle_categories WHERE slug = ? AND id != ? LIMIT 1');
    $check->execute([$slug, $id]);
    if ($check->fetch()) {
        sendResponse(false, 'Another vehicle category already uses this slug.', null, 409);
    }
    $fields[] = 'slug = ?';
    $params[] = $slug;
}

$intCols = ['capacity', 'sort_order'];
foreach ($intCols as $col) {
    if (isset($input[$col])) {
        $fields[] = "$col = ?";
        $params[] = (int)$input[$col];
    }
}

$boolCols = ['is_coming_soon', 'is_active'];
foreach ($boolCols as $col) {
    if (isset($input[$col])) {
        $fields[] = "$col = ?";
        $params[] = (int)(bool)$input[$col];
    }
}

if (empty($fields)) {
    sendResponse(false, 'No valid fields provided to update.', null, 400);
}

try {
    $exists = $pdo->prepare('SELECT id FROM vehicle_categories WHERE id = ? LIMIT 1');
    $exists->execute([$id]);
    if (!$exists->fetch()) {
        sendResponse(false, 'Vehicle category not found.', null, 404);
    }

    $params[] = $id;
    $pdo->prepare('UPDATE vehicle_categories SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($params);

    $rows = fetchVehicleCategories($pdo, true, ['id' => $id, 'include_inactive' => 1]);
    sendResponse(true, 'Vehicle category updated successfully.', $rows[0] ?? null);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
