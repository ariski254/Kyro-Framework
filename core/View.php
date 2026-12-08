<?php

declare(strict_types=1);

namespace Core;

use InvalidArgumentException;

/**
 * Isolated PHP view renderer with nested frame stack, shared globals, and path-traversal protection.
 */
class View {
    /** @var array<string, mixed> */
    private static array $shared = [];

    /** @var array<int, array{layout: ?string, sections: array<string, string>, currentSection: ?string}> */
    private static array $frameStack = [];

    public static function share(string|array $key, mixed $value = null): void {
        if (is_array($key)) {
            self::$shared = array_merge(self::$shared, $key);
            return;
        }
        self::$shared[$key] = $value;
    }

    public static function reset(): void {
        self::$shared = [];
        self::$frameStack = [];
    }

    public static function render(string $view, array $data = []): string {
        $viewPath = self::resolvePath($view);
        if (!is_file($viewPath)) {
            throw new \RuntimeException("View [{$view}] tidak ditemukan di {$viewPath}");
        }

        self::$frameStack[] = [
            'layout' => null,
            'sections' => [],
            'currentSection' => null,
        ];

        try {
            $mergedData = array_merge(self::$shared, $data);
            $content = self::evaluateTemplate($viewPath, $mergedData);

            $frameIndex = count(self::$frameStack) - 1;
            $layout = self::$frameStack[$frameIndex]['layout'];

            if ($layout !== null) {
                $layoutPath = self::resolvePath($layout);
                self::$frameStack[$frameIndex]['layout'] = null;
                if (is_file($layoutPath)) {
                    if (!isset(self::$frameStack[$frameIndex]['sections']['content'])) {
                        self::$frameStack[$frameIndex]['sections']['content'] = $content;
                    }
                    $content = self::evaluateTemplate($layoutPath, $mergedData);
                }
            }

            return $content;
        } finally {
            array_pop(self::$frameStack);
        }
    }

    public static function include(string $partial, array $data = []): string {
        $path = self::resolvePath($partial);
        if (!is_file($path)) {
            throw new \RuntimeException("Partial view [{$partial}] tidak ditemukan di {$path}");
        }
        return self::evaluateTemplate($path, array_merge(self::$shared, $data));
    }

    public static function layout(string $layout): void {
        $idx = count(self::$frameStack) - 1;
        if ($idx >= 0) {
            self::$frameStack[$idx]['layout'] = $layout;
        }
    }

    public static function startSection(string $name): void {
        $idx = count(self::$frameStack) - 1;
        if ($idx < 0) {
            throw new \RuntimeException('Tidak ada frame view aktif.');
        }
        self::$frameStack[$idx]['currentSection'] = $name;
        ob_start();
    }

    public static function endSection(): void {
        $idx = count(self::$frameStack) - 1;
        if ($idx < 0 || self::$frameStack[$idx]['currentSection'] === null) {
            throw new \RuntimeException('Tidak ada section yang sedang dibuka.');
        }
        $name = self::$frameStack[$idx]['currentSection'];
        self::$frameStack[$idx]['sections'][$name] = (string)ob_get_clean();
        self::$frameStack[$idx]['currentSection'] = null;
    }

    public static function yield(string $name, string $default = ''): string {
        $idx = count(self::$frameStack) - 1;
        if ($idx < 0) {
            return $default;
        }
        return self::$frameStack[$idx]['sections'][$name] ?? $default;
    }

    private static function evaluateTemplate(string $__kyroTemplatePath, array $__kyroTemplateData): string {
        $runner = static function (string $__path, array $__vars): string {
            extract($__vars, EXTR_SKIP);
            ob_start();
            require $__path;
            return (string)ob_get_clean();
        };
        return $runner($__kyroTemplatePath, $__kyroTemplateData);
    }

    private static function resolvePath(string $view): string {
        if ($view === '' || str_contains($view, '..') || str_contains($view, "\0")) {
            throw new InvalidArgumentException("Invalid view path [{$view}].");
        }
        $normalized = str_replace('.', '/', trim($view, '/.'));
        return dirname(__DIR__) . '/app/Views/' . $normalized . '.php';
    }
}
