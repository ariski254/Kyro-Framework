<?php

use Core\Env;

return [
    'default' => Env::string('CACHE_DRIVER', 'file'),
    'prefix' => Env::string('CACHE_PREFIX', 'kyro_'),
    'path' => dirname(__DIR__) . '/storage/cache/data',
];
