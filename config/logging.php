<?php

use Core\Env;

return [
    'channel' => Env::string('LOG_CHANNEL', 'daily'),
    'level' => Env::string('LOG_LEVEL', 'info'),
    'path' => dirname(__DIR__) . '/storage/logs',
    'redact_keys' => [
        'password',
        'password_confirmation',
        'token',
        'secret',
        'api_key',
        'authorization',
        'credit_card',
    ],
];
