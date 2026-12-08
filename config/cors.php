<?php

use Core\Env;

return [
    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', Env::string('CORS_ALLOWED_ORIGINS', '*'))
    ))),
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_headers' => ['Content-Type', 'Authorization', 'X-Requested-With', 'X-CSRF-TOKEN', 'X-Request-ID'],
    'exposed_headers' => ['X-Request-ID', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', 'Retry-After'],
    'max_age' => 86400,
    'supports_credentials' => Env::bool('CORS_CREDENTIALS', false),
];
