<?php
/**
 * Shared Request Validator Component
 */

namespace Shared;

class Validator {
    private array $data;
    private array $errors = [];

    public function __construct(array $data) {
        $this->data = $data;
    }

    /**
     * Get sanitized input from php://input or array
     */
    public static function getJsonInput(): array {
        $raw = file_get_contents('php://input');
        if (empty($raw)) {
            return $_POST ?: [];
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Validate rules array e.g. ['email' => 'required|email', 'phone' => 'required|phone']
     */
    public function validate(array $ruleSet): bool {
        $this->errors = [];

        foreach ($ruleSet as $field => $rulesString) {
            $rules = explode('|', $rulesString);
            $value = $this->data[$field] ?? null;

            foreach ($rules as $rule) {
                if ($rule === 'required' && (is_null($value) || trim((string)$value) === '')) {
                    $this->errors[$field][] = "The {$field} field is required.";
                    break;
                }

                if ($value !== null && trim((string)$value) !== '') {
                    if ($rule === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $this->errors[$field][] = "The {$field} must be a valid email address.";
                    }

                    if ($rule === 'phone' && !preg_match('/^[0-9+\-\s]{10,15}$/', (string)$value)) {
                        $this->errors[$field][] = "The {$field} must be a valid phone number (10-15 digits).";
                    }

                    if ($rule === 'numeric' && !is_numeric($value)) {
                        $this->errors[$field][] = "The {$field} must be numeric.";
                    }

                    if (str_starts_with($rule, 'min:')) {
                        $min = (int) explode(':', $rule)[1];
                        if (strlen((string)$value) < $min) {
                            $this->errors[$field][] = "The {$field} must be at least {$min} characters.";
                        }
                    }

                    if (str_starts_with($rule, 'in:')) {
                        $allowed = explode(',', explode(':', $rule)[1]);
                        if (!in_array($value, $allowed, true)) {
                            $this->errors[$field][] = "The {$field} must be one of: " . implode(', ', $allowed);
                        }
                    }
                }
            }
        }

        return empty($this->errors);
    }

    public function getErrors(): array {
        return $this->errors;
    }
}
