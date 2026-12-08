<?php

declare(strict_types=1);

namespace Core;

use Closure;

/**
 * Atomic multi-driver cache supporting Array (tests), File (atomic rename), and APCu.
 */
class Cache {
    private static ?string $forcedDriver = null;
    /** @var array<string, array{value: mixed, expiresAt: ?int}> */
    private static array $memory = [];

    public static function useArrayDriver(bool $enabled = true): void {
        self::$forcedDriver = $enabled ? 'array' : null;
        self::$memory = [];
    }

    public static function get(string $key, mixed $default = null): mixed {
        $prefixed = self::prefixKey($key);
        $driver = self::driver();

        if ($driver === 'array') {
            $entry = self::$memory[$prefixed] ?? null;
            if ($entry === null) {
                return $default;
            }
            if ($entry['expiresAt'] !== null && $entry['expiresAt'] <= time()) {
                unset(self::$memory[$prefixed]);
                return $default;
            }
            return $entry['value'];
        }

        if ($driver === 'apcu' && function_exists('apcu_fetch')) {
            $ok = false;
            $val = apcu_fetch($prefixed, $ok);
            return $ok ? $val : $default;
        }

        $file = self::filePath($prefixed);
        if (!is_file($file)) {
            return $default;
        }

        $raw = @file_get_contents($file);
        if ($raw === false) {
            return $default;
        }

        $entry = @json_decode($raw, true);
        if (!is_array($entry) || !array_key_exists('value', $entry)) {
            return $default;
        }

        if ($entry['expiresAt'] !== null && (int)$entry['expiresAt'] <= time()) {
            @unlink($file);
            return $default;
        }

        return $entry['value'];
    }

    public static function set(string $key, mixed $value, ?int $ttlSeconds = null): bool {
        $prefixed = self::prefixKey($key);
        $expiresAt = $ttlSeconds !== null ? time() + $ttlSeconds : null;
        $driver = self::driver();

        if ($driver === 'array') {
            self::$memory[$prefixed] = [
                'value' => $value,
                'expiresAt' => $expiresAt,
            ];
            return true;
        }

        if ($driver === 'apcu' && function_exists('apcu_store')) {
            return (bool)apcu_store($prefixed, $value, $ttlSeconds ?? 0);
        }

        $file = self::filePath($prefixed);
        $dir = dirname($file);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $payload = json_encode(['value' => $value, 'expiresAt' => $expiresAt], JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            return false;
        }

        $tmp = $file . '.' . uniqid('tmp_', true);
        if (file_put_contents($tmp, $payload, LOCK_EX) === false) {
            return false;
        }
        return rename($tmp, $file);
    }

    public static function has(string $key): bool {
        $sentinel = new \stdClass();
        return self::get($key, $sentinel) !== $sentinel;
    }

    public static function delete(string $key): bool {
        $prefixed = self::prefixKey($key);
        $driver = self::driver();

        if ($driver === 'array') {
            unset(self::$memory[$prefixed]);
            return true;
        }

        if ($driver === 'apcu' && function_exists('apcu_delete')) {
            return (bool)apcu_delete($prefixed);
        }

        $file = self::filePath($prefixed);
        return is_file($file) ? @unlink($file) : true;
    }

    public static function clear(): bool {
        $driver = self::driver();
        if ($driver === 'array') {
            self::$memory = [];
            return true;
        }
        if ($driver === 'apcu' && function_exists('apcu_clear_cache')) {
            return (bool)apcu_clear_cache();
        }
        $dir = self::cacheDir();
        if (!is_dir($dir)) {
            return true;
        }
        foreach (glob($dir . '/*.cache') ?: [] as $file) {
            @unlink($file);
        }
        return true;
    }

    public static function remember(string $key, int $ttlSeconds, Closure $callback): mixed {
        $sentinel = new \stdClass();
        $existing = self::get($key, $sentinel);
        if ($existing !== $sentinel) {
            return $existing;
        }
        $value = $callback();
        self::set($key, $value, $ttlSeconds);
        return $value;
    }

    public static function increment(string $key, int $amount = 1, int $ttlSeconds = 60): int {
        $current = self::get($key);
        if ($current === null) {
            self::set($key, $amount, $ttlSeconds);
            return $amount;
        }
        $next = (int)$current + $amount;
        self::set($key, $next, $ttlSeconds);
        return $next;
    }

    public static function decrement(string $key, int $amount = 1, int $ttlSeconds = 60): int {
        return self::increment($key, -$amount, $ttlSeconds);
    }

    private static function driver(): string {
        return self::$forcedDriver ?? (string)Config::get('cache.default', 'file');
    }

    private static function prefixKey(string $key): string {
        $prefix = (string)Config::get('cache.prefix', 'kyro_');
        return $prefix . $key;
    }

    private static function cacheDir(): string {
        return (string)Config::get('cache.path', dirname(__DIR__) . '/storage/cache/data');
    }

    private static function filePath(string $prefixedKey): string {
        return self::cacheDir() . '/' . sha1($prefixedKey) . '.cache';
    }
}
