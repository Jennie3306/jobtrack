<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Small rule-based validator. Rules are strings like "required|string|max:150".
 *
 * Supported rules: required, nullable, string, email, min:N, max:N, in:a,b,c, date (Y-m-d), url.
 * Returns only the validated fields, trimmed; throws HttpException 422 with per-field messages.
 */
final class Validator
{
    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $rules
     * @param bool                  $partial When true (PATCH), fields that are absent are skipped.
     * @return array<string, mixed>
     */
    public static function validate(array $data, array $rules, bool $partial = false): array
    {
        $errors = [];
        $clean = [];

        foreach ($rules as $field => $ruleString) {
            $fieldRules = explode('|', $ruleString);
            $present = array_key_exists($field, $data);

            if ($partial && !$present) {
                continue;
            }

            $value = $data[$field] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            $isEmpty = $value === null || $value === '';

            if ($isEmpty) {
                if (in_array('required', $fieldRules, true)) {
                    $errors[$field] = "The $field field is required.";
                } elseif ($present) {
                    $clean[$field] = null;
                }
                continue;
            }

            $error = self::check($field, $value, $fieldRules);
            if ($error !== null) {
                $errors[$field] = $error;
                continue;
            }
            $clean[$field] = $value;
        }

        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        return $clean;
    }

    /** @param list<string> $rules */
    private static function check(string $field, mixed $value, array $rules): ?string
    {
        foreach ($rules as $rule) {
            [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);

            switch ($name) {
                case 'required':
                case 'nullable':
                    break;
                case 'string':
                    if (!is_string($value)) {
                        return "The $field field must be text.";
                    }
                    break;
                case 'email':
                    if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                        return "The $field field must be a valid email address.";
                    }
                    break;
                case 'min':
                    if (mb_strlen((string) $value) < (int) $arg) {
                        return "The $field field must be at least $arg characters.";
                    }
                    break;
                case 'max':
                    if (mb_strlen((string) $value) > (int) $arg) {
                        return "The $field field may not be longer than $arg characters.";
                    }
                    break;
                case 'in':
                    $allowed = explode(',', (string) $arg);
                    if (!in_array($value, $allowed, true)) {
                        return "The $field field must be one of: " . implode(', ', $allowed) . '.';
                    }
                    break;
                case 'date':
                    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);
                    if ($date === false || $date->format('Y-m-d') !== $value) {
                        return "The $field field must be a date in YYYY-MM-DD format.";
                    }
                    break;
                case 'url':
                    if (filter_var($value, FILTER_VALIDATE_URL) === false
                        || !preg_match('#^https?://#i', (string) $value)) {
                        return "The $field field must be a valid http(s) URL.";
                    }
                    break;
                default:
                    throw new \LogicException("Unknown validation rule: $name");
            }
        }
        return null;
    }
}
