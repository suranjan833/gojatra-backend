<?php
/**
 * Global Bootstrap (Loads $pdo and all simple helper functions)
 */

date_default_timezone_set('Asia/Kolkata');

$config = require __DIR__ . '/../config/database.php';
if (($config['app']['env'] ?? 'development') === 'development') {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(0);
}

require_once __DIR__ . '/utils.php';
handleCors();

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/jwt.php';
require_once __DIR__ . '/rate_limit.php';
