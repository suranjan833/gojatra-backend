<?php
/**
 * Shared Helper for Dynamic Vehicle Categories
 */

function formatVehicleCategory(array $row): array
{
    return [
        'id'              => (int)$row['id'],
        'name'            => $row['name'],
        'slug'            => $row['slug'],
        'icon_name'       => $row['icon_name'] ?? 'motorbike',
        'base_fare'       => (float)$row['base_fare'],
        'per_km_rate'     => (float)$row['per_km_rate'],
        'per_minute_rate' => (float)$row['per_minute_rate'],
        'min_fare'        => (float)$row['min_fare'],
        'capacity'        => (int)$row['capacity'],
        'is_coming_soon'  => (bool)$row['is_coming_soon'],
        'is_active'       => (bool)$row['is_active'],
        'sort_order'      => (int)$row['sort_order'],
        'created_at'      => $row['created_at'],
        'updated_at'      => $row['updated_at'],
    ];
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
