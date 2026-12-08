<?php

declare(strict_types=1);

namespace App\Controllers;

use Core\App;
use Core\Controller;
use Core\Database;
use Core\Response;
use Core\Router;

class HomeController extends Controller {
    public function index(): Response {
        $dbStatus = false;
        $dbError = null;

        try {
            $dbStatus = Database::ping();
        } catch (\Throwable $e) {
            $dbError = $e->getMessage();
        }

        $routes = Router::getRoutes();
        $opcacheEnabled = function_exists('opcache_get_status') && (bool)@opcache_get_status(false);

        return $this->view('home', [
            'title' => 'Kyro Framework',
            'version' => 'v' . App::getInstance()->version,
            'php_version' => PHP_VERSION,
            'opcache_enabled' => $opcacheEnabled,
            'app_env' => config('app.env', 'local'),
            'app_debug' => (bool)config('app.debug', true),
            'db_status' => $dbStatus,
            'db_driver' => (string)config('database.default', 'mysql'),
            'db_error' => $dbError,
            'routes_count' => count($routes),
            'timezone' => (string)config('app.timezone', 'UTC'),
        ]);
    }

    public function hello(string $name = 'Developer'): Response {
        $safe = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        return Response::make("Halo, {$safe}. Selamat datang di Kyro Framework.", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
