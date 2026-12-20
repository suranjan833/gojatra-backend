<?php
/**
 * Cashfree Payment Gateway Configuration
 * Set your Cashfree App ID & Secret Key below (or via CASHFREE_APP_ID / CASHFREE_SECRET_KEY env vars).
 */
return [
    'app_id'      => getenv('CASHFREE_APP_ID') ?: 'TEST11421433f606e04d3b300645adf233412411',
    'secret_key'  => getenv('CASHFREE_SECRET_KEY') ?: 'cfsk_ma_test_fd919164e6b71b45dd04dc857206daac_67cfed5c',
    'env'         => getenv('CASHFREE_ENV') ?: 'sandbox', // 'sandbox' or 'production'
    'api_version' => '2023-08-01',
];
