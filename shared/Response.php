<?php
/**
 * Shared Standard JSON API Response Handler
 */

namespace Shared;

class Response {
    /**
     * Send standard JSON response
     */
    public static function json(bool $success, string $message, mixed $data = null, int $statusCode = 200, array $errors = []): void {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');

        $payload = [
            'success'   => $success,
            'message'   => $message,
            'data'      => $data,
            'timestamp' => date('c')
        ];

        if (!empty($errors)) {
            $payload['errors'] = $errors;
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Success shortcut
     */
    public static function success(string $message = 'Success', mixed $data = null, int $statusCode = 200): void {
        self::json(true, $message, $data, $statusCode);
    }

    /**
     * Error shortcut
     */
    public static function error(string $message = 'An error occurred', int $statusCode = 400, array $errors = []): void {
        self::json(false, $message, null, $statusCode, $errors);
    }

    /**
     * Validation Error shortcut (422 Unprocessable Entity)
     */
    public static function validationError(array $errors, string $message = 'Validation failed'): void {
        self::json(false, $message, null, 422, $errors);
    }

    /**
     * Unauthorized shortcut (401)
     */
    public static function unauthorized(string $message = 'Unauthorized access'): void {
        self::json(false, $message, null, 401);
    }

    /**
     * Forbidden shortcut (403)
     */
    public static function forbidden(string $message = 'Access forbidden'): void {
        self::json(false, $message, null, 403);
    }

    /**
     * Rate Limit Exceeded shortcut (429 Too Many Requests)
     */
    public static function tooManyRequests(string $message = 'Too many requests. Please try again later.', int $retryAfter = 60): void {
        header("Retry-After: {$retryAfter}");
        self::json(false, $message, ['retry_after_seconds' => $retryAfter], 429);
    }
}
