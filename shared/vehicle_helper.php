<?php
/**
 * Shared Helper for Dynamic Vehicle Categories
 */

function formatVehicleCategory(array $row): array
{
    return [
        'id'             => (int)$row['id'],
        'name'           => $row['name'],
        'slug'           => $row['slug'],
        'description'    => $row['description'] ?? null,
        'icon'           => $row['icon_name'] ?? '',
        'icon_name'      => $row['icon_name'] ?? '',
        'capacity'       => (int)($row['capacity'] ?? 1),
        'is_coming_soon' => (bool)($row['is_coming_soon'] ?? false),
        'is_active'      => (bool)($row['is_active'] ?? true),
        'sort_order'     => (int)($row['sort_order'] ?? 0),
        'created_at'     => $row['created_at'] ?? null,
        'updated_at'     => $row['updated_at'] ?? null,
    ];
}

function saveVehicleIcon(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        sendResponse(false, 'Icon upload failed.', null, 400);
    }
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        sendResponse(false, 'Icon size must be under 2MB.', null, 422);
    }

    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'svg'], true)) {
        sendResponse(false, 'Only JPG, PNG, WEBP, or SVG icons are allowed.', null, 422);
    }

    $uploadDir = __DIR__ . '/../uploads/vehicles/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $fileName = 'icon_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $fileName)) {
        sendResponse(false, 'Could not save uploaded icon.', null, 500);
    }

    return 'uploads/vehicles/' . $fileName;
}

function makeVehicleSlug(string $name): string
{
    $slug = strtolower(trim($name));
    $slug = preg_replace('/[^a-z0-9]+/', '_', $slug);
    return trim((string)$slug, '_');
}

function fetchVehicleCategories(PDO $pdo, bool $isAdmin, array $query = []): array
{
    $where  = [];
    $params = [];

    if (!empty($query['id'])) {
        $where[]  = 'id = ?';
        $params[] = (int)$query['id'];
    }

    if ($isAdmin) {
        if (empty($query['include_inactive'])) {
            $where[] = 'is_active = 1';
        }
        if (!empty($query['exclude_coming_soon'])) {
            $where[] = 'is_coming_soon = 0';
        }
    } else {
        $where[] = 'is_active = 1';
        if (!empty($query['exclude_coming_soon'])) {
            $where[] = 'is_coming_soon = 0';
        }
    }

    $sql = 'SELECT * FROM vehicle_categories';
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY sort_order ASC, id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return array_map('formatVehicleCategory', $stmt->fetchAll());
}

/**
 * Block creating/using fares, subscriptions, offers, incentives, or rides
 * for any vehicle category marked as Coming Soon (or inactive).
 */
function assertVehicleAvailable(PDO $pdo, ?string $vehicleType = null, ?int $vehicleCategoryId = null): void
{
    $slug = strtolower(trim((string)$vehicleType));
    if ($vehicleCategoryId === null && ($slug === '' || $slug === 'all')) {
        return;
    }

    if ($vehicleCategoryId !== null) {
        $stmt = $pdo->prepare('SELECT id, name, slug, is_coming_soon, is_active FROM vehicle_categories WHERE id = ? LIMIT 1');
        $stmt->execute([$vehicleCategoryId]);
    } else {
        $stmt = $pdo->prepare('SELECT id, name, slug, is_coming_soon, is_active FROM vehicle_categories WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
    }

    $veh = $stmt->fetch();
    if (!$veh) {
        return;
    }

    if ((int)($veh['is_coming_soon'] ?? 0) === 1) {
        sendResponse(false, "'{$veh['name']}' is marked as Coming Soon and cannot be used yet.", [
            'vehicle_type'   => $veh['slug'],
            'is_coming_soon' => true,
        ], 422);
    }

    if ((int)($veh['is_active'] ?? 1) === 0) {
        sendResponse(false, "'{$veh['name']}' is currently inactive.", [
            'vehicle_type' => $veh['slug'],
            'is_active'    => false,
        ], 422);
    }
}
