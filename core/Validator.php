<?php

declare(strict_types=1);

namespace Core;

use Core\Exceptions\ValidationException;

/**
 * Rule-based data validator with UTF-8 length support and type normalization.
 */
class Validator {
    public static function make(array $data, array $rules, array $messages = []): array {
        $errors = [];
        $validated = [];

        foreach ($rules as $field => $fieldRules) {
            $ruleList = is_string($fieldRules) ? explode('|', $fieldRules) : (array)$fieldRules;
            $hasField = array_key_exists($field, $data);
            $val = $data[$field] ?? null;

            if (in_array('sometimes', $ruleList, true) && !$hasField) {
                continue;
            }

            $nullable = in_array('nullable', $ruleList, true);
            $isNumericRule = in_array('numeric', $ruleList, true) || in_array('integer', $ruleList, true);
            $isArrayRule = in_array('array', $ruleList, true);

            foreach ($ruleList as $rawRule) {
                $rule = (string)$rawRule;
                if ($rule === '' || $rule === 'nullable' || $rule === 'sometimes') {
                    continue;
                }

                $param = null;
                if (str_contains($rule, ':')) {
                    [$rule, $param] = explode(':', $rule, 2);
                }

                if ($rule === 'required') {
                    if ($val === null || $val === '' || (is_array($val) && empty($val))) {
                        $errors[$field][] = $messages["{$field}.required"] ?? "Kolom {$field} wajib diisi.";
                    }
                    continue;
                }

                if (($val === null || $val === '') && ($nullable || !in_array('required', $ruleList, true))) {
                    continue;
                }

                $error = self::evaluateRule($field, $val, $rule, $param, $data, $isNumericRule, $isArrayRule, $messages);
                if ($error !== null) {
                    $errors[$field][] = $error;
                }
            }

            if (!isset($errors[$field])) {
                $validated[$field] = self::castValue($val, $ruleList);
            }
        }

        if (!empty($errors)) {
            throw new ValidationException($errors);
        }

        return $validated;
    }

    private static function evaluateRule(
        string $field,
        mixed $val,
        string $rule,
        ?string $param,
        array $allData,
        bool $isNumeric,
        bool $isArray,
        array $messages
    ): ?string {
        $custom = $messages["{$field}.{$rule}"] ?? null;

        switch ($rule) {
            case 'string':
                return is_string($val) ? null : ($custom ?? "Kolom {$field} harus berupa teks.");

            case 'integer':
                return filter_var($val, FILTER_VALIDATE_INT) !== false
                    ? null
                    : ($custom ?? "Kolom {$field} harus berupa bilangan bulat.");

            case 'numeric':
                return is_numeric($val) ? null : ($custom ?? "Kolom {$field} harus berupa angka.");

            case 'boolean':
                $ok = is_bool($val) || in_array($val, [0, 1, '0', '1', 'true', 'false'], true);
                return $ok ? null : ($custom ?? "Kolom {$field} harus berupa boolean.");

            case 'array':
                return is_array($val) ? null : ($custom ?? "Kolom {$field} harus berupa array.");

            case 'email':
                return filter_var($val, FILTER_VALIDATE_EMAIL) !== false
                    ? null
                    : ($custom ?? "Kolom {$field} harus berupa alamat email yang valid.");

            case 'url':
                return filter_var($val, FILTER_VALIDATE_URL) !== false
                    ? null
                    : ($custom ?? "Kolom {$field} harus berupa URL yang valid.");

            case 'uuid':
                return is_string($val) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $val)
                    ? null
                    : ($custom ?? "Kolom {$field} harus berupa UUID yang valid.");

            case 'alpha':
                return is_string($val) && preg_match('/^[\pL\pM]+$/u', $val)
                    ? null
                    : ($custom ?? "Kolom {$field} hanya boleh berisi huruf.");

            case 'alpha_num':
                return is_string($val) && preg_match('/^[\pL\pM0-9]+$/u', $val)
                    ? null
                    : ($custom ?? "Kolom {$field} hanya boleh berisi huruf dan angka.");

            case 'alpha_dash':
                return is_string($val) && preg_match('/^[\pL\pM0-9_-]+$/u', $val)
                    ? null
                    : ($custom ?? "Kolom {$field} hanya boleh berisi huruf, angka, tanda hubung, dan garis bawah.");

            case 'min':
                $size = self::measure($val, $isNumeric, $isArray);
                return $size >= (float)$param
                    ? null
                    : ($custom ?? "Kolom {$field} minimal harus {$param}.");

            case 'max':
                $size = self::measure($val, $isNumeric, $isArray);
                return $size <= (float)$param
                    ? null
                    : ($custom ?? "Kolom {$field} maksimal adalah {$param}.");

            case 'between':
                [$min, $max] = array_pad(explode(',', (string)$param, 2), 2, '0');
                $size = self::measure($val, $isNumeric, $isArray);
                return ($size >= (float)$min && $size <= (float)$max)
                    ? null
                    : ($custom ?? "Kolom {$field} harus di antara {$min} dan {$max}.");

            case 'in':
                $allowed = explode(',', (string)$param);
                return in_array((string)$val, $allowed, true)
                    ? null
                    : ($custom ?? "Kolom {$field} yang dipilih tidak valid.");

            case 'not_in':
                $blocked = explode(',', (string)$param);
                return !in_array((string)$val, $blocked, true)
                    ? null
                    : ($custom ?? "Kolom {$field} yang dipilih tidak diperbolehkan.");

            case 'regex':
                return is_string($val) && @preg_match((string)$param, $val) === 1
                    ? null
                    : ($custom ?? "Format kolom {$field} tidak valid.");

            case 'date':
                return is_string($val) && strtotime($val) !== false
                    ? null
                    : ($custom ?? "Kolom {$field} bukan tanggal yang valid.");

            case 'confirmed':
                $confirmVal = $allData["{$field}_confirmation"] ?? null;
                return $val === $confirmVal
                    ? null
                    : ($custom ?? "Konfirmasi {$field} tidak cocok.");

            case 'same':
                return $val === ($allData[(string)$param] ?? null)
                    ? null
                    : ($custom ?? "Kolom {$field} harus sama dengan {$param}.");

            case 'different':
                return $val !== ($allData[(string)$param] ?? null)
                    ? null
                    : ($custom ?? "Kolom {$field} harus berbeda dari {$param}.");

            case 'unique':
                [$table, $col] = array_pad(explode(',', (string)$param, 2), 2, $field);
                $exists = QueryBuilder::table($table)->where($col, '=', $val)->count() > 0;
                return !$exists ? null : ($custom ?? "Nilai {$field} sudah digunakan.");

            case 'exists':
                [$table, $col] = array_pad(explode(',', (string)$param, 2), 2, $field);
                $exists = QueryBuilder::table($table)->where($col, '=', $val)->count() > 0;
                return $exists ? null : ($custom ?? "Nilai {$field} tidak ditemukan.");

            default:
                return null;
        }
    }

    private static function measure(mixed $val, bool $isNumeric, bool $isArray): float {
        if ($isArray && is_array($val)) {
            return (float)count($val);
        }
        if ($isNumeric && is_numeric($val)) {
            return (float)$val;
        }
        return (float)mb_strlen((string)$val, 'UTF-8');
    }

    private static function castValue(mixed $val, array $rules): mixed {
        if ($val === null) {
            return null;
        }
        if (in_array('integer', $rules, true) && filter_var($val, FILTER_VALIDATE_INT) !== false) {
            return (int)$val;
        }
        if (in_array('boolean', $rules, true)) {
            return filter_var($val, FILTER_VALIDATE_BOOLEAN);
        }
        return $val;
    }
}
