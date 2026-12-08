<?php

declare(strict_types=1);

namespace Core;

/**
 * Thread-safe dotenv loader avoiding putenv() process-wide mutation.
 */
class Env {
    private static bool $loaded = false;
    private static array $vars = [];

    public static function load(?string $path = null, bool $force = false): void {
        if (self::$loaded && !$force) {
            return;
        }

        $filePath = $path ?? dirname(__DIR__) . '/.env';
        if (!is_file($filePath)) {
            self::$loaded = true;
            return;
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            self::$loaded = true;
            return;
        }

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (str_starts_with($line, 'export ')) {
                $line = ltrim(substr($line, 7));
            }

            $eqPos = strpos($line, '=');
            if ($eqPos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $eqPos));
            if ($key === '') {
                continue;
            }

            $rawValue = ltrim(substr($line, $eqPos + 1));
            $value = self::parseValue($rawValue);

            self::$vars[$key] = $value;
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        self::$loaded = true;
    }

    public static function reset(): void {
        foreach (array_keys(self::$vars) as $key) {
            unset($_ENV[$key], $_SERVER[$key]);
        }
        self::$vars = [];
        self::$loaded = false;
    }

    public static function get(string $key, mixed $default = null): mixed {
        if (!self::$loaded) {
            self::load();
        }

        if (array_key_exists($key, self::$vars)) {
            return self::$vars[$key];
        }
        if (array_key_exists($key, $_ENV)) {
            return $_ENV[$key];
        }
        if (array_key_exists($key, $_SERVER)) {
            return $_SERVER[$key];
        }

        $val = getenv($key);
        return $val !== false ? $val : $default;
    }

    public static function string(string $key, string $default = ''): string {
        $val = self::get($key, $default);
        if (is_bool($val)) {
            return $val ? 'true' : 'false';
        }
        return $val === null ? $default : (string)$val;
    }

    public static function int(string $key, int $default = 0): int {
        $val = self::get($key, null);
        return is_numeric($val) ? (int)$val : $default;
    }

    public static function float(string $key, float $default = 0.0): float {
        $val = self::get($key, null);
        return is_numeric($val) ? (float)$val : $default;
    }

    public static function bool(string $key, bool $default = false): bool {
        $val = self::get($key, null);
        if (is_bool($val)) {
            return $val;
        }
        if ($val === null) {
            return $default;
        }
        $normalized = strtolower(trim((string)$val));
        return match ($normalized) {
            '1', 'true', '(true)', 'yes', 'on' => true,
            '0', 'false', '(false)', 'no', 'off', '' => false,
            default => $default,
        };
    }

    private static function parseValue(string $raw): mixed {
        if ($raw === '') {
            return '';
        }

        $quote = $raw[0];
        if ($quote === '"' || $quote === "'") {
            $escaped = false;
            $len = strlen($raw);
            $buf = '';
            for ($i = 1; $i < $len; $i++) {
                $ch = $raw[$i];
                if ($quote === '"' && !$escaped && $ch === '\\') {
                    $escaped = true;
                    continue;
                }
                if (!$escaped && $ch === $quote) {
                    return $quote === '"' ? self::interpolate($buf) : $buf;
                }
                $buf .= $ch;
                $escaped = false;
            }
            return $quote === '"' ? self::interpolate($buf) : $buf;
        }

        $commentPos = strpos($raw, ' #');
        if ($commentPos === false) {
            $commentPos = strpos($raw, "\t#");
        }
        if ($commentPos !== false) {
            $raw = substr($raw, 0, $commentPos);
        }

        $value = trim($raw);
        $lower = strtolower($value);

        return match ($lower) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            'empty', '(empty)' => '',
            default => self::interpolate($value),
        };
    }

    private static function interpolate(string $value): string {
        if (!str_contains($value, '${')) {
            return $value;
        }

        return (string)preg_replace_callback('/\$\{([A-Z0-9_]+)\}/i', function (array $m): string {
            $name = $m[1];
            if (array_key_exists($name, self::$vars)) {
                return (string)self::$vars[$name];
            }
            if (array_key_exists($name, $_ENV)) {
                return (string)$_ENV[$name];
            }
            $envVal = getenv($name);
            return $envVal !== false ? $envVal : '';
        }, $value);
    }
}
