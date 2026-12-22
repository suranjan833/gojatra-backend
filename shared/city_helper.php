<?php
/**
 * Shared Helper for Admin Cities & Pincode Controls
 */

function ensureCitiesTable(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS cities (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            state VARCHAR(100) DEFAULT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_cities_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ');

    $count = (int)$pdo->query('SELECT COUNT(*) FROM cities')->fetchColumn();
    if ($count === 0) {
        $defaults = [
            ['Kolkata', 'West Bengal', 1],
            ['Howrah', 'West Bengal', 1],
            ['Nadia', 'West Bengal', 1],
            ['Siliguri', 'West Bengal', 0],
            ['Durgapur', 'West Bengal', 0],
        ];
        $stmt = $pdo->prepare('INSERT IGNORE INTO cities (name, state, is_active) VALUES (?, ?, ?)');
        foreach ($defaults as [$name, $state, $active]) {
            $stmt->execute([$name, $state, $active]);
        }
    }
}

function ensurePincodesTable(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS service_pincodes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            city VARCHAR(100) NOT NULL,
            pincode VARCHAR(12) NOT NULL,
            area_name VARCHAR(120) DEFAULT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_city_pincode (city, pincode)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ');
}

function formatCityRow(array $row): array
{
    return [
        'id'         => (int)$row['id'],
        'name'       => (string)$row['name'],
        'state'      => $row['state'] ?? null,
        'is_active'  => (bool)$row['is_active'],
        'created_at' => $row['created_at'] ?? null,
    ];
}

function formatPincodeRow(array $row): array
{
    return [
        'id'         => (int)$row['id'],
        'city'       => (string)$row['city'],
        'pincode'    => (string)$row['pincode'],
        'area_name'  => $row['area_name'] ?? null,
        'is_active'  => (bool)$row['is_active'],
        'created_at' => $row['created_at'] ?? null,
    ];
}

function isPincodeServiceable(PDO $pdo, ?string $pincode): bool
{
    $pin = preg_replace('/\D+/', '', trim((string)$pincode));
    if ($pin === '') {
        return true;
    }
    try {
        ensurePincodesTable($pdo);
        $stmt = $pdo->prepare('SELECT is_active FROM service_pincodes WHERE pincode = ? LIMIT 1');
        $stmt->execute([$pin]);
        $row = $stmt->fetch();
        if (!$row) {
            return true;
        }
        return (bool)$row['is_active'];
    } catch (Throwable $e) {
        return true;
    }
}
