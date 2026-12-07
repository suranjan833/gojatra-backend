<?php
/**
 * Root Health Check Endpoint
 */

require_once __DIR__ . '/shared/utils.php';

handleCors();

sendResponse(true, 'GoJatra Backend API is running.', [
    'docs' => '/docs/'
]);
