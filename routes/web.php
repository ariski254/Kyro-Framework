<?php

declare(strict_types=1);

use App\Controllers\ApiController;
use App\Controllers\HomeController;
use Core\Router;

Router::get('/', [HomeController::class, 'index'])->name('home');
Router::get('/hello', [HomeController::class, 'hello'])->name('hello');
Router::get('/hello/{name}', [HomeController::class, 'hello'])->name('hello.name');
Router::get('/health', [ApiController::class, 'health'])->name('health');
