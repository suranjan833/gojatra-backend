<?php
/**
 * Simple Reusable Helper Functions (Response, Input, Validation, CORS)
 */

function handleCors(): void {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

    if ($origin !== '') {
        header("Access-Control-Allow-Origin: $origin");
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    } else {
        header('Access-Control-Allow-Origin: *');
    }

    header('Access-Control-Max-Age: 86400');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Accept, Origin');

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(200);
        exit;
    }
}

function sendResponse(bool $success, string $message, mixed $data = null, int $statusCode = 200, array $errors = []): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');

    $response = [
        'success'   => $success,
        'message'   => $message,
        'data'      => $data,
        'timestamp' => date('c')
    ];

    if (!empty($errors)) {
        $response['errors'] = $errors;
    }

    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function getJsonInput(): array {
    $raw = file_get_contents('php://input');
    if (empty($raw)) {
        return $_POST ?: [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function validateFields(array $data, array $rules): array {
    $errors = [];

    foreach ($rules as $field => $ruleStr) {
        $value = trim((string)($data[$field] ?? ''));
        foreach (explode('|', $ruleStr) as $rule) {
            if ($rule === 'required' && $value === '') {
                $errors[$field][] = "The $field field is required.";
                break;
            }
            if ($value === '') {
                continue;
            }
            if ($rule === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[$field][] = "The $field must be a valid email.";
            }
            if ($rule === 'phone' && !preg_match('/^[0-9+\-\s]{10,15}$/', $value)) {
                $errors[$field][] = "The $field must be a valid phone number (10-15 digits).";
            }
            if (str_starts_with($rule, 'min:')) {
                $min = (int) explode(':', $rule)[1];
                if (strlen($value) < $min) {
                    $errors[$field][] = "The $field must be at least $min characters.";
                }
            }
        }
    }

    return $errors;
}
