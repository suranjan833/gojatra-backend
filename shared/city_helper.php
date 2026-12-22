<?php
/**
 * Shared Helper for Admin Cities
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
            ['Kolkata', 'West Bengal'],
            ['Howrah', 'West Bengal'],
            ['Siliguri', 'West Bengal'],
            ['Durgapur', 'West Bengal'],
        ];
        $stmt = $pdo->prepare('INSERT IGNORE INTO cities (name, state, is_active) VALUES (?, ?, 1)');
        foreach ($defaults as [$name, $state]) {
            $stmt->execute([$name, $state]);
        }
    }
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
