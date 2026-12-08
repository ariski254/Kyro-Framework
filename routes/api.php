<?php

declare(strict_types=1);

use App\Controllers\ApiController;
use Core\Router;

Router::get('/status', [ApiController::class, 'status'])->name('api.status');
Router::get('/health', [ApiController::class, 'health'])->name('api.health');
Router::get('/user/{id:\d+}', [ApiController::class, 'user'])->name('api.user');
