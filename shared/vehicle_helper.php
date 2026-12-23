<?php
/**
 * Shared Helper for Dynamic Vehicle Categories
 */

require_once __DIR__ . '/image_helper.php';

function buildVehicleIconUrl(?string $value): ?string
{
    $trimmed = trim((string)$value);
    if ($trimmed === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $trimmed)) {
        return $trimmed;
    }
    if (!str_starts_with(ltrim(str_replace('\\', '/', $trimmed), '/'), 'uploads/')) {
        return null;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? '';
    $path   = ltrim(str_replace('\\', '/', $trimmed), '/');
    if ($host === '') {
        return $path;
    }
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $basePrefix = '';
    foreach (['/admin/api/', '/app/api/'] as $marker) {
        $pos = strpos($scriptName, $marker);
        if ($pos !== false) {
            $basePrefix = substr($scriptName, 0, $pos);
            break;
        }
    }
    return $scheme . '://' . $host . $basePrefix . '/' . $path;
}

function formatVehicleCategory(array $row): array
{
    $rawIcon = $row['icon_image'] ?? $row['icon_name'] ?? '';
    $iconUrl = buildVehicleIconUrl((string)$rawIcon);
    return [
        'id'             => (int)$row['id'],
        'name'           => $row['name'],
        'slug'           => $row['slug'],
        'description'    => $row['description'] ?? null,
        'icon'           => $row['icon_name'] ?? '',
        'icon_name'      => $row['icon_name'] ?? '',
        'icon_image'     => $iconUrl,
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
    if (($file['size'] ?? 0) > 100 * 1024) {
        sendResponse(false, 'Icon image size must be 100 KB or smaller.', null, 422);
    }

    return saveCompressedUpload(
        $file,
        __DIR__ . '/../uploads/vehicles/',
        'uploads/vehicles',
        'icon',
        ['jpg', 'jpeg', 'png', 'webp', 'svg'],
        128,
        80
    );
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

function ensureVehicleCategoryColumns(PDO $pdo): void
{
    try {
        $descCol = $pdo->query("SHOW COLUMNS FROM vehicle_categories LIKE 'description'")->fetch();
        if (!$descCol) {
            $pdo->exec('ALTER TABLE vehicle_categories ADD COLUMN description VARCHAR(255) DEFAULT NULL AFTER slug');
        }
        $iconCol = $pdo->query("SHOW COLUMNS FROM vehicle_categories LIKE 'icon_name'")->fetch();
        if (!$iconCol) {
            $pdo->exec("ALTER TABLE vehicle_categories ADD COLUMN icon_name VARCHAR(120) DEFAULT 'car'");
        }
        $imgCol = $pdo->query("SHOW COLUMNS FROM vehicle_categories LIKE 'icon_image'")->fetch();
        if (!$imgCol) {
            $pdo->exec('ALTER TABLE vehicle_categories ADD COLUMN icon_image VARCHAR(500) DEFAULT NULL');
        }
    } catch (Throwable $e) {
    }
}

function ensureCityVehicleFlagsTable(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS city_vehicle_flags (
            id INT AUTO_INCREMENT PRIMARY KEY,
            city VARCHAR(100) NOT NULL,
            zone_id INT NOT NULL DEFAULT 0,
            vehicle_slug VARCHAR(60) NOT NULL,
            is_enabled TINYINT(1) NOT NULL DEFAULT 1,
            updated_by INT DEFAULT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_city_zone_vehicle (city, zone_id, vehicle_slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ');

    try {
        $col = $pdo->query("SHOW COLUMNS FROM city_vehicle_flags LIKE 'zone_id'")->fetch();
        if (!$col) {
            $pdo->exec('ALTER TABLE city_vehicle_flags ADD COLUMN zone_id INT NOT NULL DEFAULT 0 AFTER city');
            try {
                $pdo->exec('ALTER TABLE city_vehicle_flags DROP INDEX uq_city_vehicle');
            } catch (Throwable $e) {
            }
            $pdo->exec('ALTER TABLE city_vehicle_flags ADD UNIQUE KEY uq_city_zone_vehicle (city, zone_id, vehicle_slug)');
        }
    } catch (Throwable $e) {
    }
}

function isBikeSlug(string $slug): bool
{
    $s = strtolower(trim($slug));
    return in_array($s, ['bike', 'go_bike', 'go-bike'], true);
}

function isVehicleEnabledInCity(PDO $pdo, ?string $city, string $slug, ?int $zoneId = null): bool
{
    $cityName = trim((string)$city);
    $vSlug = strtolower(trim($slug));
    if ($vSlug === '') {
        return true;
    }

    try {
        $catStmt = $pdo->prepare('SELECT is_active, is_coming_soon FROM vehicle_categories WHERE LOWER(slug) = LOWER(?) LIMIT 1');
        $catStmt->execute([$vSlug]);
        $cat = $catStmt->fetch();
        if ($cat && ((int)($cat['is_coming_soon'] ?? 0) === 1 || (int)($cat['is_active'] ?? 1) === 0)) {
            return false;
        }
    } catch (Throwable $e) {
    }

    if ($cityName === '') {
        return true;
    }

    try {
        ensureCityVehicleFlagsTable($pdo);
        if ($zoneId !== null && $zoneId > 0) {
            $zStmt = $pdo->prepare('
                SELECT is_enabled
                FROM city_vehicle_flags
                WHERE LOWER(city) = LOWER(?) AND zone_id = ? AND LOWER(vehicle_slug) = LOWER(?)
                LIMIT 1
            ');
            $zStmt->execute([$cityName, $zoneId, $vSlug]);
            $zRow = $zStmt->fetch();
            if ($zRow) {
                return (bool)$zRow['is_enabled'];
            }
        }

        $stmt = $pdo->prepare('
            SELECT is_enabled
            FROM city_vehicle_flags
            WHERE LOWER(city) = LOWER(?) AND zone_id = 0 AND LOWER(vehicle_slug) = LOWER(?)
            LIMIT 1
        ');
        $stmt->execute([$cityName, $vSlug]);
        $row = $stmt->fetch();
        if ($row) {
            return (bool)$row['is_enabled'];
        }
    } catch (Throwable $e) {
        return true;
    }

    // Special Phase-1 Launch Rule: Nadia is Bike-Only unless explicitly enabled in admin.
    if (strtolower($cityName) === 'nadia') {
        return isBikeSlug($vSlug);
    }

    return true;
}

/**
 * Ola/Uber-style One-Way Upgrade Matching for Ride Dispatch:
 * - Bike stays strictly Bike.
 * - Higher-tier Cabs (Premier -> Sedan -> AC) can also accept lower-tier Cab rides,
 *   while Non-AC / Mini Cabs can never receive AC / Sedan / Premier rides.
 */
function getEligibleRideVehicleTypes(string $riderVehicleType, ?string $riderVehicleModel = null): array
{
    $v = strtolower(trim($riderVehicleType));
    if ($v === '') {
        return [];
    }

    if (isBikeSlug($v) || str_contains($v, 'bike')) {
        return [$v];
    }

    $nonAcSlugs = ['cab', 'go_cab', 'go_mini', 'go_mini_non_ac', 'mini', 'cab_mini'];
    $acSlugs    = ['go_ac', 'ac'];
    $sedanSlugs = ['go_sedan', 'sedan', 'prime_sedan'];
    $premSlugs  = ['go_premier', 'premier'];

    $modelHasAc = $riderVehicleModel !== null
        && stripos($riderVehicleModel, 'non-ac') === false
        && preg_match('/\bAC\b/i', $riderVehicleModel) === 1;

    if (in_array($v, $premSlugs, true)) {
        return array_values(array_unique(array_merge([$v], $premSlugs, $sedanSlugs, $acSlugs, $nonAcSlugs)));
    }
    if (in_array($v, $sedanSlugs, true)) {
        return array_values(array_unique(array_merge([$v], $sedanSlugs, $acSlugs, $nonAcSlugs)));
    }
    if (in_array($v, $acSlugs, true) || ($modelHasAc && in_array($v, $nonAcSlugs, true))) {
        return array_values(array_unique(array_merge([$v], $acSlugs, $nonAcSlugs)));
    }
    if (in_array($v, $nonAcSlugs, true)) {
        return array_values(array_unique(array_merge([$v], $nonAcSlugs)));
    }

    return [$v];
}
