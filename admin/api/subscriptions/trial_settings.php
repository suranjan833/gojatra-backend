<?php
/**
 * Admin Subscription Launch Free Trial Settings API
 * Endpoint: GET / POST /admin/api/subscriptions/trial_settings
 * Body: {"city": "Nadia"|"", "trial_enabled": true, "trial_start_date": "2026-01-20", "trial_end_date": "2026-02-20", "extension_enabled": false, "extended_until": null}
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/subscription_helper.php';

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST', 'PUT'], true)) {
    sendResponse(false, 'Method not allowed.', null, 405);
}

$authAdmin = authenticate($pdo, 'admin');
$adminId   = (int)$authAdmin['user_id'];

try {
    ensureSubscriptionSchema($pdo);

    if ($method === 'GET') {
        $city = trim((string)($_GET['city'] ?? ''));
        if ($city !== '') {
            sendResponse(true, 'Trial settings fetched.', getSubscriptionTrialStatus($pdo, $city));
        }
        $rows = $pdo->query('SELECT * FROM subscription_trial_settings ORDER BY city ASC')->fetchAll();
        sendResponse(true, 'All trial settings fetched.', [
            'trial_settings' => array_map('formatTrialRow', $rows),
        ]);
    }

    $input      = getJsonInput();
    $city       = trim((string)($input['city'] ?? ''));
    if (strcasecmp($city, 'Default') === 0 || strcasecmp($city, 'All Cities') === 0) {
        $city = '';
    }
    $enabled    = isset($input['trial_enabled']) ? (int)filter_var($input['trial_enabled'], FILTER_VALIDATE_BOOLEAN) : 1;
    $today      = date('Y-m-d');
    $startDate  = trim((string)($input['trial_start_date'] ?? $today));
    $endDate    = trim((string)($input['trial_end_date'] ?? date('Y-m-d', strtotime('+30 days'))));
    $extEnabled = isset($input['extension_enabled']) ? (int)filter_var($input['extension_enabled'], FILTER_VALIDATE_BOOLEAN) : 0;
    $extUntil   = trim((string)($input['extended_until'] ?? ''));

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        sendResponse(false, 'trial_start_date and trial_end_date must be YYYY-MM-DD.', null, 422);
    }
    if ($startDate < $today) {
        sendResponse(false, 'Free Trial Start Date cannot be earlier than today.', null, 422);
    }
    if ($endDate < $startDate) {
        sendResponse(false, 'Free Trial End Date cannot be earlier than Start Date.', null, 422);
    }
    if ($extUntil !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $extUntil)) {
        sendResponse(false, 'extended_until must be YYYY-MM-DD.', null, 422);
    }
    if ($extEnabled === 1 && $extUntil !== '' && $extUntil < $endDate) {
        sendResponse(false, 'Extended Until date cannot be earlier than End Date.', null, 422);
    }

    $pdo->prepare('
        INSERT INTO subscription_trial_settings
        (city, trial_enabled, trial_start_date, trial_end_date, extension_enabled, extended_until, updated_by)
        VALUES (?, ?, ?, ?, ?, NULLIF(?, ""), ?)
        ON DUPLICATE KEY UPDATE
            trial_enabled     = VALUES(trial_enabled),
            trial_start_date  = VALUES(trial_start_date),
            trial_end_date    = VALUES(trial_end_date),
            extension_enabled = VALUES(extension_enabled),
            extended_until    = VALUES(extended_until),
            updated_by        = VALUES(updated_by)
    ')->execute([$city, $enabled, $startDate, $endDate, $extEnabled, $extUntil, $adminId]);

    sendResponse(true, 'Free trial settings saved successfully.', getSubscriptionTrialStatus($pdo, $city));
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
