<?php
/**
 * Database & Application Configuration
 */

return [
    'db' => [
        'host'     => getenv('DB_HOST') ?: '127.0.0.1',
        'port'     => getenv('DB_PORT') ?: '3306',
        'dbname'   => getenv('DB_NAME') ?: 'gojatra_db',
        'username' => getenv('DB_USER') ?: 'root',
        'password' => getenv('DB_PASS') ?: '',
        'charset'  => 'utf8mb4',
    ],
    'jwt' => [
        'secret'     => getenv('JWT_SECRET') ?: 'gojatra_secure_ride_secret_key_2026',
        'expiry_sec' => 86400 * 30, // 30 days
        'issuer'     => 'gojatra-backend',
    ],
    'app' => [
        'env'     => getenv('APP_ENV') ?: 'development',
        'cors'    => [
            'allowed_origins' => ['*'],
            'allowed_methods' => ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS'],
            'allowed_headers' => ['Content-Type', 'Authorization', 'X-Requested-With'],
        ],
    ]
];
