<?php

use Core\Env;

return [
    'trusted_proxies' => array_values(array_filter(array_map(
        'trim',
        explode(',', Env::string('TRUSTED_PROXIES', ''))
    ))),
    'csrf_except' => [
        '/api/*',
    ],
    'headers' => [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'geolocation=(), microphone=(), camera=()',
    ],
    'hsts' => Env::bool('SECURITY_HSTS', false),
    'rate_limit' => [
        'max_attempts' => Env::int('RATE_LIMIT_MAX', 60),
        'decay_minutes' => Env::int('RATE_LIMIT_DECAY_MINUTES', 1),
    ],
];
