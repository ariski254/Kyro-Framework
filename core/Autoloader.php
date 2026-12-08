<?php

declare(strict_types=1);

namespace Core;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Zero-dependency PSR-4 and classmap autoloader fallback when Composer is absent.
 */
class Autoloader {
    private static bool $registered = false;
    private static array $classMap = [];
    private static array $prefixes = [];

    public static function register(string $baseDir): void {
        $baseDir = rtrim($baseDir, '/\\');

        self::$prefixes = [
            'Core\\' => $baseDir . '/core/',
            'App\\' => $baseDir . '/app/',
            'Tests\\' => $baseDir . '/tests/',
        ];

        $classMapFile = $baseDir . '/storage/cache/classmap.php';
        if (is_file($classMapFile)) {
            $loaded = require $classMapFile;
            if (is_array($loaded)) {
                self::$classMap = $loaded;
            }
        }

        if (!self::$registered) {
            spl_autoload_register([self::class, 'loadClass'], true, false);
            self::$registered = true;
        }

        $helpers = $baseDir . '/core/helpers.php';
        if (is_file($helpers)) {
            require_once $helpers;
        }
    }

    public static function loadClass(string $class): void {
        if (isset(self::$classMap[$class])) {
            $mapped = self::$classMap[$class];
            if (is_file($mapped)) {
                require_once $mapped;
                return;
            }
        }

        foreach (self::$prefixes as $prefix => $dir) {
            if (!str_starts_with($class, $prefix)) {
                continue;
            }

            $relative = substr($class, strlen($prefix));
            $file = $dir . str_replace('\\', '/', $relative) . '.php';
            if (is_file($file)) {
                require_once $file;
                return;
            }
        }
    }

    public static function generateClassMap(string $baseDir, string $outputPath): int {
        $baseDir = rtrim($baseDir, '/\\');
        $targets = [
            'Core\\' => $baseDir . '/core',
            'App\\' => $baseDir . '/app',
        ];

        $map = [];
        foreach ($targets as $prefix => $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
            foreach ($it as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $path = $file->getPathname();
                if ($path === $baseDir . '/core/helpers.php') {
                    continue;
                }
                $rel = substr($path, strlen($dir) + 1, -4);
                $class = $prefix . str_replace('/', '\\', $rel);
                $map[$class] = $path;
            }
        }

        ksort($map);
        $cacheDir = dirname($outputPath);
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0755, true);
        }

        $export = "<?php\n\nreturn " . var_export($map, true) . ";\n";
        $tmp = $outputPath . '.' . uniqid('tmp_', true);
        file_put_contents($tmp, $export, LOCK_EX);
        rename($tmp, $outputPath);

        self::$classMap = $map;
        return count($map);
    }
}
