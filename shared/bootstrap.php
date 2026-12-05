<?php
/**
 * Global Bootstrap & Autoloader for GoJatra Core PHP Backend
 */

// Error handling based on environment
$config = require __DIR__ . '/../config/database.php';
if (($config['app']['env'] ?? 'development') === 'development') {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(0);
}

// Require shared reusable components
require_once __DIR__ . '/Cors.php';
require_once __DIR__ . '/Response.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Validator.php';
require_once __DIR__ . '/RateLimiter.php';
require_once __DIR__ . '/JWT.php';
require_once __DIR__ . '/Auth.php';

// Enable CORS on every API request
\Shared\Cors::handle();
