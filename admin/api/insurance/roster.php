<?php
/**
 * Admin Driver Insurance Roster & Policy Settings API
 * Endpoint: GET / POST /admin/api/insurance/roster
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/insurance_helper.php';

authenticate($pdo, 'admin');
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $month = trim((string)($_GET['month'] ?? date('Y-m')));
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        $month = date('Y-m');
    }
    try {
        $data = getAdminInsuranceRoster($pdo, $month);
        sendResponse(true, 'Insurance roster fetched.', $data);
    } catch (PDOException $e) {
        sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
    }
}

if ($method === 'POST') {
    $input  = getJsonInput();
    $action = trim((string)($input['action'] ?? 'update_policy'));
    ensureInsuranceTables($pdo);

    try {
        if ($action === 'update_policy') {
            $stmt = $pdo->prepare('
                UPDATE insurance_policy_config
                SET insurer_name = ?,
                    health_cover_label = ?,
                    health_policy_number = ?,
                    accident_cover_label = ?,
                    accident_policy_number = ?,
                    certificate_url = ?,
                    claim_helpline = ?
                WHERE id = 1
            ');
            $stmt->execute([
                trim((string)($input['insurer_name'] ?? 'Go Jatra Group Protection')),
                trim((string)($input['health_cover_label'] ?? '₹5 Lakh')),
                trim((string)($input['health_policy_number'] ?? 'GJ-GRP-HLT-2026')),
                trim((string)($input['accident_cover_label'] ?? '₹10 Lakh')),
                trim((string)($input['accident_policy_number'] ?? 'GJ-GRP-PA-2026')),
                trim((string)($input['certificate_url'] ?? '')),
                trim((string)($input['claim_helpline'] ?? '9088188440')),
            ]);
            sendResponse(true, 'Group insurance policy settings saved.', [
                'policy' => getInsurancePolicyConfig($pdo),
            ]);
        }

        if ($action === 'set_roster') {
            $riderId    = (int)($input['rider_id'] ?? 0);
            $month      = trim((string)($input['month'] ?? date('Y-m')));
            $actionType = in_array($input['action_type'] ?? '', ['addition', 'deletion'], true)
                ? (string)$input['action_type']
                : 'addition';
            $status     = in_array($input['status'] ?? '', ['active', 'pending_removal', 'removed'], true)
                ? (string)$input['status']
                : ($actionType === 'addition' ? 'active' : 'removed');
            $notes      = trim((string)($input['notes'] ?? '')) ?: null;

            if ($riderId <= 0) {
                sendResponse(false, 'Valid rider_id is required.', null, 422);
            }

            $pdo->prepare('
                INSERT INTO driver_insurance_roster (rider_id, roster_month, action_type, status, notes)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE action_type = VALUES(action_type), status = VALUES(status), notes = VALUES(notes)
            ')->execute([$riderId, $month, $actionType, $status, $notes]);

            sendResponse(true, 'Driver insurance roster updated.', getAdminInsuranceRoster($pdo, $month));
        }

        sendResponse(false, 'Invalid action.', null, 422);
    } catch (PDOException $e) {
        sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
    }
}

sendResponse(false, 'Method not allowed.', null, 405);
