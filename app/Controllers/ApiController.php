<?php

declare(strict_types=1);

namespace App\Controllers;

use Core\App;
use Core\Controller;
use Core\Database;
use Core\Request;
use Core\Response;

class ApiController extends Controller {
    public function status(): Response {
        return $this->json([
            'status' => 'success',
            'framework' => 'Kyro',
            'version' => App::getInstance()->version,
            'php_version' => PHP_VERSION,
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    public function health(Request $request): Response {
        $startNs = hrtime(true);
        $dbDriver = (string)config('database.default', 'mysql');
        $dbConnected = Database::ping();

        $storagePath = App::getInstance()->basePath('storage');
        $storageWritable = is_dir($storagePath) && is_writable($storagePath);
        $opcacheActive = function_exists('opcache_get_status') && (bool)@opcache_get_status(false);

        $strict = $request->query('strict') === '1';
        $healthy = $storageWritable && (!$strict || $dbConnected);
        $statusCode = $healthy ? 200 : 503;

        return $this->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'service' => (string)config('app.name', 'Kyro'),
            'version' => App::getInstance()->version,
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'checks' => [
                'database' => [
                    'driver' => $dbDriver,
                    'connected' => $dbConnected,
                ],
                'storage' => [
                    'writable' => $storageWritable,
                ],
                'opcache' => [
                    'enabled' => $opcacheActive,
                ],
            ],
            'metrics' => [
                'memory_mb' => round(memory_get_usage(true) / 1048576, 2),
                'latency_ms' => round((hrtime(true) - $startNs) / 1_000_000, 3),
            ],
        ], $statusCode);
    }

    public function user(string $id): Response {
        return $this->json([
            'user_id' => (int)$id,
            'name' => 'Developer Kyro',
            'email' => 'dev@kyro.local',
            'message' => "Detail user dengan ID: {$id}",
        ]);
    }
}
