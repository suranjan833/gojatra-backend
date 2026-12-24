<?php
/**
 * Shared Helper for Dynamic Admin Fare Calculation & Route Distance
 */

function getCurrentTimeSlot(): array
{
    $hour = (int)date('G');
    if ($hour >= 6 && $hour < 12) {
        return ['slot' => 'morning', 'label' => 'Morning Rate'];
    }
    if ($hour >= 12 && $hour < 17) {
        return ['slot' => 'afternoon', 'label' => 'Afternoon / Off-Peak Rate'];
    }
    if ($hour >= 17 && $hour < 22) {
        return ['slot' => 'evening', 'label' => 'Evening Rate'];
    }
    return ['slot' => 'night', 'label' => 'Night Rate'];
}

function haversineDistanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $earthKm = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return round(2 * $earthKm * asin(min(1.0, sqrt($a))), 2);
}

function getRouteDistanceAndDuration(
    PDO $pdo,
    float $pLat,
    float $pLng,
    float $dLat,
    float $dLng,
    string $travelMode = 'DRIVE'
): array {
    $mode = strtoupper(trim($travelMode));
    if (!in_array($mode, ['DRIVE', 'TWO_WHEELER'], true)) {
        $mode = 'DRIVE';
    }
    $cfg = function_exists('getGoogleMapsConfig') ? getGoogleMapsConfig() : ['api_key' => ''];
    if (!empty($cfg['api_key']) && function_exists('computeGoogleRoute')) {
        $cacheKey = hash('sha256', sprintf('dir|%s|%.4f,%.4f|%.4f,%.4f', $mode, $pLat, $pLng, $dLat, $dLng));
        $cached = mapsCacheGet($pdo, $cacheKey);
        if ($cached !== null) {
            $cached['source'] = 'google_directions_cached';
            return $cached;
        }
        $routeRes = computeGoogleRoute($cfg, $pLat, $pLng, $dLat, $dLng, $mode);
        if (!empty($routeRes['ok'])) {
            $route = [
                'distance_km'      => $routeRes['distance_km'],
                'duration_minutes' => $routeRes['duration_minutes'],
                'distance_text'    => $routeRes['distance_text'],
                'duration_text'    => $routeRes['duration_text'],
                'polyline'         => $routeRes['polyline'],
                'points'           => $routeRes['points'],
                'source'           => 'google_routes_v2',
            ];
            mapsCacheSet($pdo, $cacheKey, 'directions', $route, (int)($cfg['cache_ttl_sec']['directions'] ?? 1800));
            return $route;
        }
    }

    $straightKm = haversineDistanceKm($pLat, $pLng, $dLat, $dLng);
    $roadKm = max(0.5, round($straightKm * 1.25, 2));
    $durationMin = max(2, (int)ceil(($roadKm / 25.0) * 60));
    return [
        'distance_km'      => $roadKm,
        'duration_minutes' => $durationMin,
        'distance_text'    => "$roadKm km",
        'duration_text'    => "$durationMin mins",
        'polyline'         => '',
        'points'           => [
            ['lat' => $pLat, 'lng' => $pLng],
            ['lat' => $dLat, 'lng' => $dLng],
        ],
        'source'           => 'haversine_fallback',
    ];
}

function calculateDynamicFare(
    array $rule,
    float $distanceKm,
    string $tripScope = 'local',
    ?array $slotInfo = null
): array {
    $slotInfo = $slotInfo ?? getCurrentTimeSlot();
    $slot = $slotInfo['slot'];

    $baseFare = (float)$rule['base_fare'];
    $baseKm   = (float)$rule['base_distance_km'];
    $rateCol  = match ($slot) {
        'morning'   => 'morning_rate_per_km',
        'afternoon' => 'afternoon_rate_per_km',
        'evening'   => 'evening_rate_per_km',
        default     => 'night_rate_per_km',
    };
    $perKmRate = (float)$rule[$rateCol];

    if ($tripScope === 'outstation' && !empty($rule['outstation_rate_per_km'])) {
        $perKmRate = max($perKmRate, (float)$rule['outstation_rate_per_km']);
    }

    $extraKm      = max(0.0, round($distanceKm - $baseKm, 2));
    $distanceFare = round($extraKm * $perKmRate, 2);
    $subtotal     = max((float)($rule['minimum_fare'] ?? $baseFare), round($baseFare + $distanceFare, 2));
    $gstPercent   = (float)($rule['gst_percent'] ?? 5.00);
    $gstAmount    = round(($subtotal * $gstPercent) / 100, 2);
    $totalFare    = round($subtotal + $gstAmount, 2);

    return [
        'time_slot'        => $slot,
        'time_slot_label'  => $slotInfo['label'],
        'base_fare'        => $baseFare,
        'base_distance_km' => $baseKm,
        'extra_km'         => $extraKm,
        'per_km_rate'      => $perKmRate,
        'distance_fare'    => $distanceFare,
        'subtotal'         => $subtotal,
        'gst_percent'      => $gstPercent,
        'gst_amount'       => $gstAmount,
        'total_fare'       => $totalFare,
    ];
}

function formatFareRuleRow(array $row): array
{
    return [
        'id'                     => isset($row['id']) ? (int)$row['id'] : null,
        'vehicle_category_id'    => isset($row['vehicle_category_id']) ? (int)$row['vehicle_category_id'] : null,
        'city'                   => (string)($row['city'] ?? ''),
        'zone_id'                => isset($row['zone_id']) ? (int)$row['zone_id'] : 0,
        'vehicle_type'           => $row['vehicle_type'],
        'vehicle_name'           => $row['vehicle_name'] ?? ucfirst((string)$row['vehicle_type']),
        'base_fare'              => (float)$row['base_fare'],
        'base_distance_km'       => (float)$row['base_distance_km'],
        'morning_rate_per_km'    => (float)$row['morning_rate_per_km'],
        'afternoon_rate_per_km'  => (float)$row['afternoon_rate_per_km'],
        'evening_rate_per_km'    => (float)$row['evening_rate_per_km'],
        'night_rate_per_km'      => (float)$row['night_rate_per_km'],
        'outstation_rate_per_km' => $row['outstation_rate_per_km'] !== null ? (float)$row['outstation_rate_per_km'] : null,
        'waiting_charge_per_min' => (float)($row['waiting_charge_per_min'] ?? 0.0),
        'free_wait_minutes'      => (int)($row['free_wait_minutes'] ?? 3),
        'max_surge_cap'          => (float)($row['max_surge_cap'] ?? 2.0),
        'cancellation_fee'       => (float)($row['cancellation_fee'] ?? 0.0),
        'gst_percent'            => (float)$row['gst_percent'],
        'minimum_fare'           => (float)$row['minimum_fare'],
        'is_active'              => (bool)$row['is_active'],
    ];
}

function ensureFareSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $cols = [];
    try {
        foreach ($pdo->query('SHOW COLUMNS FROM fare_rules')->fetchAll() as $c) {
            $cols[strtolower((string)$c['Field'])] = true;
        }
        $alters = [];
        if (!isset($cols['city']))                   $alters[] = "ADD COLUMN city VARCHAR(100) NOT NULL DEFAULT '' AFTER id";
        if (!isset($cols['zone_id']))                $alters[] = "ADD COLUMN zone_id INT NOT NULL DEFAULT 0 AFTER city";
        if (!isset($cols['waiting_charge_per_min'])) $alters[] = "ADD COLUMN waiting_charge_per_min DECIMAL(8,2) NOT NULL DEFAULT 0.00";
        if (!isset($cols['free_wait_minutes']))      $alters[] = "ADD COLUMN free_wait_minutes INT NOT NULL DEFAULT 3";
        if (!isset($cols['max_surge_cap']))          $alters[] = "ADD COLUMN max_surge_cap DECIMAL(4,2) NOT NULL DEFAULT 2.00";
        if (!isset($cols['cancellation_fee']))       $alters[] = "ADD COLUMN cancellation_fee DECIMAL(8,2) NOT NULL DEFAULT 0.00";

        if (!empty($alters)) {
            $pdo->exec('ALTER TABLE fare_rules ' . implode(', ', $alters));
        }

        $idxStmt = $pdo->query('SHOW INDEX FROM fare_rules');
        $hasComposite = false;
        $oldUniqueIndexes = [];
        foreach ($idxStmt->fetchAll() as $idx) {
            $keyName = (string)$idx['Key_name'];
            if ($keyName === 'uq_fare_city_zone_vehicle') {
                $hasComposite = true;
            } elseif ($keyName !== 'PRIMARY' && (int)$idx['Non_unique'] === 0 && (string)$idx['Column_name'] === 'vehicle_type') {
                $oldUniqueIndexes[$keyName] = true;
            }
        }
        foreach (array_keys($oldUniqueIndexes) as $oldKey) {
            try {
                $pdo->exec("ALTER TABLE fare_rules DROP INDEX `$oldKey`");
            } catch (Throwable $e) {
            }
        }
        if (!$hasComposite) {
            try {
                $pdo->exec('ALTER TABLE fare_rules ADD UNIQUE KEY uq_fare_city_zone_vehicle (city, zone_id, vehicle_type)');
            } catch (Throwable $e) {
            }
        }
    } catch (Throwable $e) {
    }

    try {
        $pdo->exec('
            CREATE TABLE IF NOT EXISTS city_dispatch_settings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                city VARCHAR(100) NOT NULL,
                pickup_radius_km DECIMAL(6,2) NOT NULL DEFAULT 300.00,
                request_timeout_sec INT NOT NULL DEFAULT 59,
                updated_by INT DEFAULT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_dispatch_city (city)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
        $pdo->exec('ALTER TABLE city_dispatch_settings MODIFY COLUMN pickup_radius_km DECIMAL(6,2) NOT NULL DEFAULT 300.00');
    } catch (Throwable $e) {
    }
}

function resolveFareRule(PDO $pdo, string $vehicleType, ?string $city = null, ?int $zoneId = null): ?array
{
    ensureFareSchema($pdo);
    $slug = strtolower(trim($vehicleType));
    $cityName = trim((string)$city);
    $zId = $zoneId !== null ? max(0, $zoneId) : 0;

    $baseSql = '
        SELECT fr.*, vc.name AS vehicle_name, vc.description AS vehicle_description,
               vc.icon_name, vc.capacity, vc.is_coming_soon
        FROM fare_rules fr
        LEFT JOIN vehicle_categories vc ON LOWER(fr.vehicle_type) = LOWER(vc.slug)
        WHERE LOWER(fr.vehicle_type) = ? AND fr.is_active = 1
          AND (vc.id IS NULL OR (vc.is_active = 1 AND vc.is_coming_soon = 0))
    ';

    if ($cityName !== '' && $zId > 0) {
        $stmt = $pdo->prepare($baseSql . ' AND LOWER(fr.city) = LOWER(?) AND fr.zone_id = ? LIMIT 1');
        $stmt->execute([$slug, $cityName, $zId]);
        $row = $stmt->fetch();
        if ($row) return $row;
    }

    if ($cityName !== '') {
        $stmt = $pdo->prepare($baseSql . ' AND LOWER(fr.city) = LOWER(?) AND fr.zone_id = 0 LIMIT 1');
        $stmt->execute([$slug, $cityName]);
        $row = $stmt->fetch();
        if ($row) return $row;
    }

    $stmt = $pdo->prepare($baseSql . " AND fr.city = '' AND fr.zone_id = 0 LIMIT 1");
    $stmt->execute([$slug]);
    $row = $stmt->fetch();
    if ($row) return $row;

    $fallback = $pdo->prepare($baseSql . ' ORDER BY fr.id ASC LIMIT 1');
    $fallback->execute([$slug]);
    return $fallback->fetch() ?: null;
}

function getCityDispatchSettings(PDO $pdo, ?string $city = null): array
{
    ensureFareSchema($pdo);
    $cityName = trim((string)$city);
    $demoMode = function_exists('isDemoModeEnabled') ? isDemoModeEnabled($pdo) : false;
    $maxRadius = $demoMode ? 300.0 : 3.0;
    $radius = $demoMode ? 300.0 : 2.5;
    $timeout = 59;

    if ($cityName !== '') {
        try {
            $stmt = $pdo->prepare('SELECT city, pickup_radius_km, request_timeout_sec FROM city_dispatch_settings WHERE LOWER(city) = LOWER(?) LIMIT 1');
            $stmt->execute([$cityName]);
            $row = $stmt->fetch();
            if ($row) {
                $radius = max(1.5, min($maxRadius, (float)$row['pickup_radius_km']));
                $timeout = max(15, min(59, (int)$row['request_timeout_sec']));
                return [
                    'city'                => (string)$row['city'],
                    'pickup_radius_km'    => round($radius, 2),
                    'request_timeout_sec' => $timeout,
                ];
            }
        } catch (Throwable $e) {
        }
    }

    return [
        'city'                => $cityName !== '' ? $cityName : 'Default',
        'pickup_radius_km'    => $radius,
        'request_timeout_sec' => $timeout,
    ];
}

function ensurePendingDueColumn(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'pending_due'")->fetch();
        if (!$col) {
            $pdo->exec('ALTER TABLE users ADD COLUMN pending_due DECIMAL(10,2) NOT NULL DEFAULT 0.00');
        }
    } catch (Throwable $e) {
    }
}

function getUserPendingDue(PDO $pdo, int $userId): float
{
    ensurePendingDueColumn($pdo);
    try {
        $stmt = $pdo->prepare('SELECT pending_due FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        return max(0.0, (float)($stmt->fetchColumn() ?: 0));
    } catch (Throwable $e) {
        return 0.0;
    }
}

function ensureRidesSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $cols = [];
        $statusType = '';
        foreach ($pdo->query('SHOW COLUMNS FROM rides')->fetchAll() as $c) {
            $field = strtolower((string)$c['Field']);
            $cols[$field] = true;
            if ($field === 'status') {
                $statusType = strtolower((string)($c['Type'] ?? ''));
            }
        }
        if ($statusType !== '' && str_starts_with($statusType, 'enum')) {
            $pdo->exec("ALTER TABLE rides MODIFY COLUMN status VARCHAR(30) NOT NULL DEFAULT 'searching'");
            $pdo->exec("UPDATE rides SET status = 'cancelled' WHERE status = ''");
        }
        $needed = [
            'ride_code'        => 'VARCHAR(40) DEFAULT NULL',
            'trip_scope'       => "VARCHAR(20) NOT NULL DEFAULT 'local'",
            'duration_minutes' => 'INT NOT NULL DEFAULT 0',
            'base_fare'        => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00',
            'distance_fare'    => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00',
            'gst_amount'       => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00',
            'discount_amount'   => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00',
            'pending_due_added' => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00',
            'waiting_minutes'   => 'INT NOT NULL DEFAULT 0',
            'waiting_charge'    => 'DECIMAL(8,2) NOT NULL DEFAULT 0.00',
            'promo_code'        => 'VARCHAR(50) DEFAULT NULL',
            'estimated_fare'   => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00',
            'final_fare'       => 'DECIMAL(10,2) DEFAULT NULL',
            'payment_mode'     => "VARCHAR(30) NOT NULL DEFAULT 'cash'",
            'start_otp'        => 'VARCHAR(10) DEFAULT NULL',
            'arrived_at'       => 'DATETIME DEFAULT NULL',
            'started_at'       => 'DATETIME DEFAULT NULL',
            'completed_at'     => 'DATETIME DEFAULT NULL',
            'cancel_reason'    => 'VARCHAR(255) DEFAULT NULL',
            'cancelled_by'     => 'VARCHAR(20) DEFAULT NULL',
            'cancelled_at'     => 'DATETIME DEFAULT NULL',
            'accepted_at'      => 'DATETIME DEFAULT NULL',
            'rider_id'         => 'INT DEFAULT NULL',
        ];
        $alters = [];
        foreach ($needed as $col => $def) {
            if (!isset($cols[$col])) {
                $alters[] = "ADD COLUMN {$col} {$def}";
            }
        }
        if (!empty($alters)) {
            $pdo->exec('ALTER TABLE rides ' . implode(', ', $alters));
        }
    } catch (Throwable $ignored) {
    }
}
