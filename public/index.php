<?php

declare(strict_types=1);

$baseDir = dirname(__DIR__);

if (is_file($baseDir . '/vendor/autoload.php')) {
    require_once $baseDir . '/vendor/autoload.php';
} else {
    require_once $baseDir . '/core/Autoloader.php';
    \Core\Autoloader::register($baseDir);
}

use Core\App;

$app = new App($baseDir);
$app->run();
