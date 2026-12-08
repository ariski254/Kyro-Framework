<?php

use Core\Env;

return [
    'default' => Env::string('QUEUE_CONNECTION', 'database'),
    'retry_after' => Env::int('QUEUE_RETRY_AFTER', 90),
];
