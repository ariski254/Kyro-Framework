<?php

declare(strict_types=1);

namespace Tests;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use Throwable;

class TestRunner {
    public static function run(string $testDir, ?string $filter = null): int {
        $files = self::discoverTestFiles($testDir);
        $passed = 0;
        $failed = 0;
        $failures = [];
        $start = hrtime(true);

        foreach ($files as $file) {
            require_once $file;
        }

        foreach (get_declared_classes() as $class) {
            if (!is_subclass_of($class, TestCase::class)) {
                continue;
            }
            $ref = new ReflectionClass($class);
            if ($ref->isAbstract()) {
                continue;
            }

            foreach ($ref->getMethods() as $method) {
                $name = $method->getName();
                if (!str_starts_with($name, 'test')) {
                    continue;
                }
                if ($filter !== null && !str_contains($class . '::' . $name, $filter)) {
                    continue;
                }

                $instance = new $class();
                try {
                    $instance->runTestMethod($name);
                    $passed++;
                    echo "\033[32m.\033[0m";
                } catch (Throwable $e) {
                    $failed++;
                    echo "\033[31mF\033[0m";
                    $failures[] = [
                        'test' => "{$class}::{$name}",
                        'error' => $e->getMessage(),
                        'file' => $e->getFile() . ':' . $e->getLine(),
                    ];
                }
            }
        }

        $elapsedMs = (hrtime(true) - $start) / 1_000_000;
        echo "\n\n";

        foreach ($failures as $failure) {
            echo "\033[31mFAIL\033[0m {$failure['test']}\n";
            echo "  {$failure['error']}\n";
            echo "  at {$failure['file']}\n\n";
        }

        $total = $passed + $failed;
        $color = $failed === 0 ? "\033[32m" : "\033[31m";
        printf("%sTests: %d passed, %d failed, %d total (%.2f ms)\033[0m\n", $color, $passed, $failed, $total, $elapsedMs);

        return $failed === 0 ? 0 : 1;
    }

    private static function discoverTestFiles(string $dir): array {
        if (!is_dir($dir)) {
            return [];
        }
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), 'Test.php')) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);
        return $files;
    }
}
