<?php
/**
 * Cashfree Payment Gateway Configuration Template
 * Copy or configure keys via environment variables (CASHFREE_APP_ID, CASHFREE_SECRET_KEY, CASHFREE_ENV)
 * or edit config/cashfree.php directly on the server.
 */
return [
    'app_id'      => getenv('CASHFREE_APP_ID') ?: '',
    'secret_key'  => getenv('CASHFREE_SECRET_KEY') ?: '',
    'env'         => getenv('CASHFREE_ENV') ?: 'sandbox', // 'sandbox' or 'production'
    'api_version' => '2023-08-01',
];
