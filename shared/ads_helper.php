<?php
/**
 * Shared Helper for Advertisement Banners (Admin + User App)
 */

require_once __DIR__ . '/image_helper.php';

function ensureAdBannersTable(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ad_banners (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(160) NOT NULL,
            sponsor_name VARCHAR(120) DEFAULT NULL,
            image VARCHAR(500) NOT NULL,
            target_url VARCHAR(500) DEFAULT NULL,
            placement ENUM('home_banner', 'offers_banner') NOT NULL DEFAULT 'home_banner',
            city VARCHAR(80) DEFAULT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            impressions_count INT NOT NULL DEFAULT 0,
            clicks_count INT NOT NULL DEFAULT 0,
            starts_at DATETIME DEFAULT NULL,
            expires_at DATETIME DEFAULT NULL,
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_ad_active_placement (is_active, placement, city)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function saveAdImage(array $file): string
{
    return saveCompressedUpload(
        $file,
        __DIR__ . '/../uploads/ads/',
        'uploads/ads',
        'ad',
        ['jpg', 'jpeg', 'png', 'webp'],
        1400,
        86
    );
}

function deleteAdImage(?string $relativePath): void
{
    $path = trim((string)$relativePath);
    if ($path === '' || str_contains($path, '..')) {
        return;
    }
    $normalized = ltrim(str_replace('\\', '/', $path), '/');
    if (!str_starts_with($normalized, 'uploads/ads/')) {
        return;
    }
    $fullPath = realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

function buildAdImageUrl(string $image): string
{
    $trimmed = trim($image);
    if ($trimmed === '' || preg_match('#^https?://#i', $trimmed)) {
        return $trimmed;
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? '';
    $path   = ltrim($trimmed, '/');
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

function formatAdRow(array $row): array
{
    $impressions = (int)($row['impressions_count'] ?? 0);
    $clicks      = (int)($row['clicks_count'] ?? 0);
    $ctr         = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0;

    return [
        'id'                => (int)$row['id'],
        'title'             => $row['title'],
        'sponsor_name'      => $row['sponsor_name'],
        'image'             => $row['image'],
        'image_url'         => buildAdImageUrl((string)$row['image']),
        'target_url'        => $row['target_url'],
        'placement'         => $row['placement'] ?: 'home_banner',
        'city'              => $row['city'],
        'sort_order'        => (int)$row['sort_order'],
        'is_active'         => (bool)$row['is_active'],
        'impressions_count' => $impressions,
        'clicks_count'      => $clicks,
        'ctr_percent'       => $ctr,
        'starts_at'         => $row['starts_at'],
        'expires_at'        => $row['expires_at'],
        'created_at'        => $row['created_at'],
        'updated_at'        => $row['updated_at'],
    ];
}

function fetchAdBanners(PDO $pdo, bool $isAdmin, array $filters = []): array
{
    ensureAdBannersTable($pdo);

    $where  = [];
    $params = [];

    if (!empty($filters['id'])) {
        $where[]  = 'id = ?';
        $params[] = (int)$filters['id'];
    }
    if (!empty($filters['placement']) && in_array($filters['placement'], ['home_banner', 'offers_banner'], true)) {
        $where[]  = 'placement = ?';
        $params[] = $filters['placement'];
    }

    if (!$isAdmin) {
        $where[] = 'is_active = 1';
        $where[] = '(starts_at IS NULL OR starts_at <= NOW())';
        $where[] = '(expires_at IS NULL OR expires_at > NOW())';
        if (!empty($filters['city']) && strtolower(trim((string)$filters['city'])) !== 'all cities') {
            $where[]  = '(city IS NULL OR city = "" OR LOWER(city) = LOWER(?))';
            $params[] = trim((string)$filters['city']);
        }
    } else {
        $includeInactive = filter_var($filters['include_inactive'] ?? true, FILTER_VALIDATE_BOOLEAN);
        if (!$includeInactive) {
            $where[] = 'is_active = 1';
        }
        if (!empty($filters['city']) && strtolower(trim((string)$filters['city'])) !== 'all cities') {
            $where[]  = 'LOWER(city) = LOWER(?)';
            $params[] = trim((string)$filters['city']);
        }
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
    $stmt = $pdo->prepare("
        SELECT * FROM ad_banners
        $whereSql
        ORDER BY sort_order ASC, id DESC
    ");
    $stmt->execute($params);
    return array_map('formatAdRow', $stmt->fetchAll());
}

function trackAdEvent(PDO $pdo, int $adId, string $event): ?array
{
    ensureAdBannersTable($pdo);
    if ($adId <= 0 || !in_array($event, ['impression', 'click'], true)) {
        return null;
    }

    $col = $event === 'click' ? 'clicks_count' : 'impressions_count';
    $stmt = $pdo->prepare("UPDATE ad_banners SET {$col} = {$col} + 1 WHERE id = ?");
    $stmt->execute([$adId]);

    $rows = fetchAdBanners($pdo, true, ['id' => $adId, 'include_inactive' => 1]);
    return $rows[0] ?? null;
}
