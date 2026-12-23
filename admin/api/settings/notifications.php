<?php
/**
 * Admin Notification & WATI OTP Integration Settings API
 * Endpoint: GET / POST / PUT /admin/api/settings/notifications
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';
require_once __DIR__ . '/../../../shared/notification_helper.php';

authenticate($pdo, 'admin');

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    try {
        $settings = getNotificationSettings($pdo);
        $logsStmt = $pdo->query('
            SELECT id, user_id, role, channel, recipient, template_name, status, created_at
            FROM notification_logs
            ORDER BY id DESC
            LIMIT 25
        ');
        sendResponse(true, 'Notification settings fetched.', [
            'settings' => $settings,
            'logs'     => $logsStmt->fetchAll(),
        ]);
    } catch (PDOException $e) {
        sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
    }
}

if (in_array($method, ['POST', 'PUT'], true)) {
    try {
        $input    = getJsonInput();
        $settings = saveNotificationSettings($pdo, $input);
        sendResponse(true, 'OTP & MSG91 integration settings saved.', [
            'settings' => $settings,
        ]);
    } catch (PDOException $e) {
        sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
    }
}

sendResponse(false, 'Method not allowed.', null, 405);
