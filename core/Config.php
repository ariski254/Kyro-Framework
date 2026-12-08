<?php

declare(strict_types=1);

namespace Core;

/**
 * Hierarchical dot-notation configuration repository with atomic OPcache-friendly compilation.
 */
class Config {
    private static array $configs = [];
    private static bool $loaded = false;

    public static function load(?string $baseDir = null): void {
        if (self::$loaded) {
            return;
        }

        $root = $baseDir ?? dirname(__DIR__);
        $cacheFile = $root . '/storage/cache/config.php';

        if (is_file($cacheFile)) {
            $cached = require $cacheFile;
            if (is_array($cached)) {
                self::$configs = $cached;
                self::$loaded = true;
                return;
            }
        }

        $configDir = $root . '/config';
        if (is_dir($configDir)) {
            $files = glob($configDir . '/*.php') ?: [];
            sort($files);
            foreach ($files as $file) {
                $name = basename($file, '.php');
                self::$configs[$name] = require $file;
            }
        }

        self::$loaded = true;
    }

    public static function reset(): void {
        self::$configs = [];
        self::$loaded = false;
    }

    public static function loadFromCache(string $cacheFile): bool {
        if (!is_file($cacheFile)) {
            return false;
        }
        $data = require $cacheFile;
        if (!is_array($data)) {
            return false;
        }
        self::$configs = $data;
        self::$loaded = true;
        return true;
    }

    public static function writeCache(string $cacheFile): bool {
        self::load();
        $dir = dirname($cacheFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $export = "<?php\n\nreturn " . var_export(self::$configs, true) . ";\n";
        $tmp = $cacheFile . '.' . uniqid('tmp_', true);
        if (file_put_contents($tmp, $export, LOCK_EX) === false) {
            return false;
        }
        return rename($tmp, $cacheFile);
    }

    public static function get(string $key, mixed $default = null): mixed {
        self::load();

        $parts = explode('.', $key);
        $current = self::$configs;

        foreach ($parts as $part) {
            if (!is_array($current) || !array_key_exists($part, $current)) {
                return $default;
            }
            $current = $current[$part];
        }

        return $current;
    }

    public static function has(string $key): bool {
        self::load();

        $parts = explode('.', $key);
        $current = self::$configs;
        foreach ($parts as $part) {
            if (!is_array($current) || !array_key_exists($part, $current)) {
                return false;
            }
            $current = $current[$part];
        }
        return true;
    }

    public static function set(string $key, mixed $value): void {
        self::load();

        $parts = explode('.', $key);
        $current = &self::$configs;

        foreach ($parts as $part) {
            if (!isset($current[$part]) || !is_array($current[$part])) {
                $current[$part] = [];
            }
            $current = &$current[$part];
        }

        $current = $value;
        self::$loaded = true;
    }

    public static function all(): array {
        self::load();
        return self::$configs;
    }
}
