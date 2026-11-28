<?php
declare(strict_types=1);

namespace App\Core;

class Validator
{
    private array $errors = [];

    public function required(string $field, mixed $value, string $label): self
    {
        if ($value === null || (is_string($value) && trim($value) === '') || (is_array($value) && count($value) === 0)) {
            $this->errors[$field] = "{$label} is required.";
        }
        return $this;
    }

    public function email(string $field, ?string $value, string $label = 'Email'): self
    {
        if ($value !== null && trim($value) !== '' && !filter_var(trim($value), FILTER_VALIDATE_EMAIL)) {
            $this->errors[$field] = "{$label} must be a valid email address.";
        }
        return $this;
    }

    public function minLength(string $field, ?string $value, int $min, string $label): self
    {
        if ($value !== null && mb_strlen(trim($value)) < $min) {
            $this->errors[$field] = "{$label} must be at least {$min} characters.";
        }
        return $this;
    }

    public function positiveNumber(string $field, mixed $value, string $label): self
    {
        if (!is_numeric($value) || (float) $value <= 0) {
            $this->errors[$field] = "{$label} must be a number greater than zero.";
        }
        return $this;
    }

    public function nonNegativeNumber(string $field, mixed $value, string $label): self
    {
        if (!is_numeric($value) || (float) $value < 0) {
            $this->errors[$field] = "{$label} must be zero or greater.";
        }
        return $this;
    }

    public function inList(string $field, mixed $value, array $allowed, string $label): self
    {
        if (!in_array($value, $allowed, true)) {
            $this->errors[$field] = "{$label} contains an invalid selection.";
        }
        return $this;
    }

    public function date(string $field, ?string $value, string $label): self
    {
        if ($value !== null && trim($value) !== '' && strtotime($value) === false) {
            $this->errors[$field] = "{$label} must be a valid date.";
        }
        return $this;
    }

    public function addError(string $field, string $message): self
    {
        $this->errors[$field] = $message;
        return $this;
    }

    public function fails(): bool
    {
        return !empty($this->errors);
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): string
    {
        return (string) (reset($this->errors) ?: 'Validation failed.');
    }
}
