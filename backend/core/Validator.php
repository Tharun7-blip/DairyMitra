<?php
declare(strict_types=1);

namespace DairyMitra\Core;

/**
 * Server-Side Input Validation Engine
 */
class Validator
{
    private array $data;
    private array $errors = [];

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public static function make(array $data, array $rules): self
    {
        $validator = new self($data);
        $validator->validate($rules);
        return $validator;
    }

    public function validate(array $rules): bool
    {
        $this->errors = [];

        foreach ($rules as $field => $ruleSpec) {
            $ruleList = is_string($ruleSpec) ? explode('|', $ruleSpec) : (array) $ruleSpec;
            $hasValue = array_key_exists($field, $this->data);
            $value = $hasValue ? $this->data[$field] : null;
            $isEmpty = $value === null || (is_string($value) && trim($value) === '');

            $isNullable = in_array('nullable', $ruleList, true);
            $isRequired = in_array('required', $ruleList, true);

            if ($isEmpty) {
                if ($isRequired) {
                    $this->addError($field, $this->label($field) . ' is required');
                }
                if ($isNullable || !$isRequired) {
                    continue;
                }
            }

            foreach ($ruleList as $rule) {
                if ($rule === 'required' || $rule === 'nullable' || $rule === '') {
                    continue;
                }

                $param = null;
                if (str_contains($rule, ':')) {
                    [$ruleName, $param] = explode(':', $rule, 2);
                } else {
                    $ruleName = $rule;
                }

                $this->applyRule($field, $value, $ruleName, $param);
            }
        }

        return empty($this->errors);
    }

    private function applyRule(string $field, mixed $value, string $ruleName, ?string $param): void
    {
        $label = $this->label($field);

        switch ($ruleName) {
            case 'string':
                if (!is_string($value)) {
                    $this->addError($field, "{$label} must be a valid text value");
                }
                break;

            case 'numeric':
                if (!is_numeric($value)) {
                    $this->addError($field, "{$label} must be a valid number");
                }
                break;

            case 'integer':
                if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                    $this->addError($field, "{$label} must be a whole number");
                }
                break;

            case 'min':
                if (!is_numeric($value) || (float) $value < (float) $param) {
                    $this->addError($field, "{$label} must be at least {$param}");
                }
                break;

            case 'max':
                if (!is_numeric($value) || (float) $value > (float) $param) {
                    $this->addError($field, "{$label} must not exceed {$param}");
                }
                break;

            case 'min_len':
                if (!is_scalar($value) || mb_strlen(trim((string) $value), 'UTF-8') < (int) $param) {
                    $this->addError($field, "{$label} must be at least {$param} characters");
                }
                break;

            case 'max_len':
                if (!is_scalar($value) || mb_strlen(trim((string) $value), 'UTF-8') > (int) $param) {
                    $this->addError($field, "{$label} must not exceed {$param} characters");
                }
                break;

            case 'email':
                if (!is_string($value) || filter_var(trim($value), FILTER_VALIDATE_EMAIL) === false) {
                    $this->addError($field, "{$label} must be a valid email address");
                }
                break;

            case 'mobile':
                if (normalize_indian_mobile($value) === null) {
                    $this->addError($field, "{$label} must be a valid 10-digit Indian mobile number");
                }
                break;

            case 'date':
                if (!is_string($value)) {
                    $this->addError($field, "{$label} must be a valid date (YYYY-MM-DD)");
                    break;
                }
                $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
                if (!$dt || $dt->format('Y-m-d') !== $value) {
                    $this->addError($field, "{$label} must be a valid date in YYYY-MM-DD format");
                }
                break;

            case 'in':
                $allowed = array_map('trim', explode(',', (string) $param));
                if (!in_array((string) $value, $allowed, true)) {
                    $this->addError($field, "{$label} must be one of: " . implode(', ', $allowed));
                }
                break;

            case 'boolean':
                if (!is_bool($value) && !in_array($value, [0, 1, '0', '1', 'true', 'false'], true)) {
                    $this->addError($field, "{$label} must be a boolean value");
                }
                break;

            case 'uuid':
                if (!is_string($value) || preg_match('/^[A-Za-z0-9_-]{8,64}$/', $value) !== 1) {
                    $this->addError($field, "{$label} must be a valid client identifier");
                }
                break;
        }
    }

    private function addError(string $field, string $message): void
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
    }

    private function label(string $field): string
    {
        return ucfirst(str_replace('_', ' ', $field));
    }

    public function passes(): bool
    {
        return empty($this->errors);
    }

    public function fails(): bool
    {
        return !empty($this->errors);
    }

    public function errors(): array
    {
        return $this->errors;
    }
}
