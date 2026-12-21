<?php
/**
 * Shared Helper for Admin Service Zones (Polygon Lat/Lng & Ray-Casting)
 */

function validateAndNormalizePolygon($rawCoords): array
{
    if (is_string($rawCoords)) {
        $decoded = json_decode($rawCoords, true);
        $rawCoords = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($rawCoords) || count($rawCoords) < 3) {
        return ['error' => 'At least 3 polygon coordinates (lat, lng) are required.', 'points' => []];
    }

    $points = [];
    foreach ($rawCoords as $idx => $pt) {
        if (!is_array($pt)) {
            return ['error' => "Invalid coordinate at index $idx.", 'points' => []];
        }
        $lat = $pt['lat'] ?? $pt['latitude'] ?? $pt[0] ?? null;
        $lng = $pt['lng'] ?? $pt['lon'] ?? $pt['longitude'] ?? $pt[1] ?? null;
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return ['error' => "Non-numeric lat/lng at index $idx.", 'points' => []];
        }
        $latF = round((float)$lat, 7);
        $lngF = round((float)$lng, 7);
        if ($latF < -90 || $latF > 90 || $lngF < -180 || $lngF > 180) {
            return ['error' => "Out-of-range lat/lng at index $idx.", 'points' => []];
        }
        $points[] = ['lat' => $latF, 'lng' => $lngF];
    }

    $lats = array_column($points, 'lat');
    $lngs = array_column($points, 'lng');

    return [
        'error'      => null,
        'points'     => $points,
        'center_lat' => round(array_sum($lats) / count($lats), 7),
        'center_lng' => round(array_sum($lngs) / count($lngs), 7),
        'min_lat'    => min($lats),
        'max_lat'    => max($lats),
        'min_lng'    => min($lngs),
        'max_lng'    => max($lngs),
    ];
}

function isPointInPolygon(float $lat, float $lng, array $polygon): bool
{
    $count = count($polygon);
    if ($count < 3) {
        return false;
    }

    $inside = false;
    $j = $count - 1;
    for ($i = 0; $i < $count; $i++) {
        $xi = (float)$polygon[$i]['lat'];
        $yi = (float)$polygon[$i]['lng'];
        $xj = (float)$polygon[$j]['lat'];
        $yj = (float)$polygon[$j]['lng'];

        $intersect = (($yi > $lng) !== ($yj > $lng))
            && ($lat < ($xj - $xi) * ($lng - $yi) / (($yj - $yi) ?: 1e-12) + $xi);
        if ($intersect) {
            $inside = !$inside;
        }
        $j = $i;
    }
    return $inside;
}

function findContainingZone(PDO $pdo, float $lat, float $lng, bool $activeOnly = true): ?array
{
    $sql = 'SELECT * FROM service_zones WHERE min_lat <= ? AND max_lat >= ? AND min_lng <= ? AND max_lng >= ?';
    if ($activeOnly) {
        $sql .= ' AND is_active = 1';
    }
    $sql .= ' ORDER BY id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$lat, $lat, $lng, $lng]);

    foreach ($stmt->fetchAll() as $row) {
        $coords = json_decode((string)$row['coordinates'], true);
        if (is_array($coords) && isPointInPolygon($lat, $lng, $coords)) {
            return formatZoneRow($row);
        }
    }
    return null;
}

function formatZoneRow(array $row): array
{
    $coords = json_decode((string)($row['coordinates'] ?? '[]'), true);
    return [
        'id'          => (int)$row['id'],
        'zone_code'   => $row['zone_code'],
        'name'        => $row['name'],
        'city'        => $row['city'],
        'state'       => $row['state'],
        'coordinates' => is_array($coords) ? $coords : [],
        'center_lat'  => (float)$row['center_lat'],
        'center_lng'  => (float)$row['center_lng'],
        'bounds'      => [
            'min_lat' => (float)$row['min_lat'],
            'max_lat' => (float)$row['max_lat'],
            'min_lng' => (float)$row['min_lng'],
            'max_lng' => (float)$row['max_lng'],
        ],
        'is_active'   => (bool)$row['is_active'],
        'created_at'  => $row['created_at'],
        'updated_at'  => $row['updated_at'],
    ];
}
