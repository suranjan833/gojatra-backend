<?php
/**
 * Shared CORS & Preflight Component
 */

namespace Shared;

class Cors {
    public static function handle(): void {
        $config = require __DIR__ . '/../config/database.php';
        $cors = $config['app']['cors'] ?? [];

        $origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
        $allowedOrigins = $cors['allowed_origins'] ?? ['*'];

        if (in_array('*', $allowedOrigins) || in_array($origin, $allowedOrigins)) {
            header("Access-Control-Allow-Origin: {$origin}");
        }

        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Max-Age: 86400');

        $methods = implode(', ', $cors['allowed_methods'] ?? ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS']);
        header("Access-Control-Allow-Methods: {$methods}");

        $headers = implode(', ', $cors['allowed_headers'] ?? ['Content-Type', 'Authorization', 'X-Requested-With']);
        header("Access-Control-Allow-Headers: {$headers}");

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            http_response_code(200);
            exit;
        }
    }
}
