<?php

declare(strict_types=1);

$baseDir = dirname(__DIR__);

if (file_exists($baseDir . '/vendor/autoload.php')) {
    require_once $baseDir . '/vendor/autoload.php';
}

if (file_exists($baseDir . '/core/Autoloader.php')) {
    require_once $baseDir . '/core/Autoloader.php';
    \Core\Autoloader::register($baseDir);
} else {
    spl_autoload_register(function (string $class) use ($baseDir): void {
        $prefixes = [
            'Core\\' => $baseDir . '/core/',
            'App\\' => $baseDir . '/app/',
            'Tests\\' => $baseDir . '/tests/',
        ];
        foreach ($prefixes as $prefix => $dir) {
            if (str_starts_with($class, $prefix)) {
                $rel = str_replace('\\', '/', substr($class, strlen($prefix)));
                $file = $dir . $rel . '.php';
                if (file_exists($file)) {
                    require_once $file;
                }
            }
        }
    });
    if (file_exists($baseDir . '/core/helpers.php')) {
        require_once $baseDir . '/core/helpers.php';
    }
}
