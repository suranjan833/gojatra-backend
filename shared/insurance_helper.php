<?php
/**
 * Shared Helper for Driver Insurance & Protection Module
 */

function ensureInsuranceTables(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS insurance_policy_config (
            id INT PRIMARY KEY DEFAULT 1,
            insurer_name VARCHAR(160) NOT NULL DEFAULT 'Go Jatra Group Protection',
            health_cover_label VARCHAR(80) NOT NULL DEFAULT '₹5 Lakh',
            health_policy_number VARCHAR(100) NOT NULL DEFAULT 'GJ-GRP-HLT-2026',
            accident_cover_label VARCHAR(80) NOT NULL DEFAULT '₹10 Lakh',
            accident_policy_number VARCHAR(100) NOT NULL DEFAULT 'GJ-GRP-PA-2026',
            certificate_url VARCHAR(500) DEFAULT '',
            claim_helpline VARCHAR(40) NOT NULL DEFAULT '9088188440',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        INSERT IGNORE INTO insurance_policy_config (id) VALUES (1)
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS driver_insurance_roster (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rider_id INT NOT NULL,
            roster_month VARCHAR(7) NOT NULL,
            action_type ENUM('addition', 'deletion') NOT NULL DEFAULT 'addition',
            status ENUM('active', 'pending_removal', 'removed') NOT NULL DEFAULT 'active',
            notes VARCHAR(255) DEFAULT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_rider_month (rider_id, roster_month),
            INDEX idx_roster_month (roster_month, action_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function getInsurancePolicyConfig(PDO $pdo): array
{
    ensureInsuranceTables($pdo);
    $row = $pdo->query('SELECT * FROM insurance_policy_config WHERE id = 1 LIMIT 1')->fetch();
    if (!$row) {
        return [
            'insurer_name'           => 'Go Jatra Group Protection',
            'health_cover_label'     => '₹5 Lakh',
            'health_policy_number'   => 'GJ-GRP-HLT-2026',
            'accident_cover_label'   => '₹10 Lakh',
            'accident_policy_number' => 'GJ-GRP-PA-2026',
            'certificate_url'        => '',
            'claim_helpline'         => '9088188440',
        ];
    }
    return [
        'insurer_name'           => (string)$row['insurer_name'],
        'health_cover_label'     => (string)$row['health_cover_label'],
        'health_policy_number'   => (string)$row['health_policy_number'],
        'accident_cover_label'   => (string)$row['accident_cover_label'],
        'accident_policy_number' => (string)$row['accident_policy_number'],
        'certificate_url'        => (string)($row['certificate_url'] ?? ''),
        'claim_helpline'         => (string)$row['claim_helpline'],
        'updated_at'             => $row['updated_at'] ?? null,
    ];
}

function getRiderInsuranceDetails(PDO $pdo, int $riderId): array
{
    $policy = getInsurancePolicyConfig($pdo);

    $riderStmt = $pdo->prepare('
        SELECT u.id, u.name, u.phone, u.status, rp.kyc_status, rp.vehicle_type, rp.vehicle_number
        FROM users u
        LEFT JOIN rider_profiles rp ON u.id = rp.user_id
        WHERE u.id = ? AND u.role = "rider"
        LIMIT 1
    ');
    $riderStmt->execute([$riderId]);
    $rider = $riderStmt->fetch();

    $motorExpiry = null;
    $motorDocStatus = null;
    try {
        $docStmt = $pdo->prepare('
            SELECT expiry_date, status
            FROM rider_documents
            WHERE user_id = ? AND LOWER(doc_type) LIKE "%insurance%"
            ORDER BY id DESC
            LIMIT 1
        ');
        $docStmt->execute([$riderId]);
        $doc = $docStmt->fetch();
        if ($doc) {
            $motorExpiry    = $doc['expiry_date'] ?? null;
            $motorDocStatus = $doc['status'] ?? null;
        }
    } catch (PDOException $e) {
        // rider_documents may not have expiry_date on older schemas
    }

    $isCovered = $rider && ($rider['kyc_status'] === 'approved') && ($rider['status'] !== 'suspended');

    return [
        'is_covered'     => $isCovered,
        'rider_name'     => $rider['name'] ?? '',
        'vehicle_number' => $rider['vehicle_number'] ?? '',
        'policy'         => $policy,
        'motor_insurance' => [
            'expiry_date' => $motorExpiry,
            'status'      => $motorDocStatus,
        ],
    ];
}

function getAdminInsuranceRoster(PDO $pdo, string $month): array
{
    ensureInsuranceTables($pdo);
    $policy = getInsurancePolicyConfig($pdo);

    $stmt = $pdo->prepare("
        SELECT u.id AS rider_id,
               u.name,
               u.phone,
               u.status AS account_status,
               rp.vehicle_type,
               rp.vehicle_number,
               rp.kyc_status,
               dir.action_type,
               dir.status AS roster_status,
               dir.notes,
               (
                   SELECT rd.expiry_date
                   FROM rider_documents rd
                   WHERE rd.user_id = u.id AND LOWER(rd.doc_type) LIKE '%insurance%'
                   ORDER BY rd.id DESC
                   LIMIT 1
               ) AS motor_insurance_expiry
        FROM users u
        LEFT JOIN rider_profiles rp ON u.id = rp.user_id
        LEFT JOIN driver_insurance_roster dir ON dir.rider_id = u.id AND dir.roster_month = ?
        WHERE u.role = 'rider'
        ORDER BY u.id DESC
    ");
    $stmt->execute([$month]);
    $rows = $stmt->fetchAll();

    return [
        'month'  => $month,
        'policy' => $policy,
        'roster' => array_map(function ($r) {
            $kycApproved = ($r['kyc_status'] ?? '') === 'approved';
            $defaultAction = $kycApproved ? 'addition' : 'deletion';
            return [
                'rider_id'               => (int)$r['rider_id'],
                'name'                   => $r['name'],
                'phone'                  => $r['phone'],
                'account_status'         => $r['account_status'],
                'vehicle_type'           => $r['vehicle_type'],
                'vehicle_number'         => $r['vehicle_number'],
                'kyc_status'             => $r['kyc_status'] ?? 'incomplete',
                'action_type'            => $r['action_type'] ?: $defaultAction,
                'roster_status'          => $r['roster_status'] ?: ($kycApproved ? 'active' : 'pending_removal'),
                'motor_insurance_expiry' => $r['motor_insurance_expiry'] ?? null,
                'notes'                  => $r['notes'] ?? '',
            ];
        }, $rows),
    ];
}
