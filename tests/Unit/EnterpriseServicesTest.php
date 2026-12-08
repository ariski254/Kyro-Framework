<?php

declare(strict_types=1);

namespace Tests\Unit;

use Core\App;
use Core\Cache;
use Core\Config;
use Core\Database;
use Core\Events;
use Core\Job;
use Core\Logger;
use Core\Queue;
use Core\Request;
use Core\Router;
use Core\Session;
use Core\View;
use Tests\TestCase;

class SampleQueuedJob extends Job {
    public static array $processed = [];

    public function handle(array $payload): void {
        if (!empty($payload['fail'])) {
            throw new \RuntimeException('Simulated job failure');
        }
        self::$processed[] = $payload['order_id'] ?? null;
    }
}

class EnterpriseServicesTest extends TestCase {
    private string $tmpDir;

    protected function setUp(): void {
        $this->tmpDir = sys_get_temp_dir() . '/kyro_ent_' . uniqid('', true);
        mkdir($this->tmpDir, 0755, true);

        Config::reset();
        Router::reset();
        App::resetInstance();
        Events::reset();
        Logger::reset();
        Database::disconnect();
        Session::useArrayDriver();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
        ]);
        Config::set('cache.default', 'file');
        Config::set('cache.path', $this->tmpDir . '/cache');
        Config::set('logging.path', $this->tmpDir . '/logs');
        Config::set('logging.channel', 'json');
        Config::set('logging.level', 'info');
        Config::set('queue.default', 'database');

        SampleQueuedJob::$processed = [];
    }

    protected function tearDown(): void {
        Database::disconnect();
        Events::reset();
        Logger::reset();
        Router::reset();
        Config::reset();
        App::resetInstance();
        $this->removeDir($this->tmpDir);
    }

    public function testLoggerWritesStructuredJsonAndRedactsSecrets(): void {
        Logger::debug('Ignored below info threshold');
        Logger::info('User login attempt', [
            'email' => 'ops@corp.test',
            'password' => 'super-secret-password',
            'nested' => ['api_key' => 'sk_live_12345'],
        ]);

        $files = glob($this->tmpDir . '/logs/*.log') ?: [];
        $this->assertCount(1, $files);

        $content = (string)file_get_contents($files[0]);
        $this->assertStringNotContains('Ignored below info threshold', $content);
        $this->assertStringNotContains('super-secret-password', $content);
        $this->assertStringNotContains('sk_live_12345', $content);
        $this->assertStringContains('[REDACTED]', $content);
        $this->assertStringContains('ops@corp.test', $content);
    }

    public function testFileCachePersistsRespectsTtlAndRemembers(): void {
        Cache::useArrayDriver(false);
        $this->assertTrue(Cache::set('tenant_cfg', ['tier' => 'enterprise'], 60));
        $this->assertSame(['tier' => 'enterprise'], Cache::get('tenant_cfg'));

        $calls = 0;
        $v1 = Cache::remember('expensive', 60, function () use (&$calls) {
            $calls++;
            return 'computed-once';
        });
        $v2 = Cache::remember('expensive', 60, function () use (&$calls) {
            $calls++;
            return 'should-not-run';
        });

        $this->assertSame('computed-once', $v1);
        $this->assertSame('computed-once', $v2);
        $this->assertSame(1, $calls);

        Cache::set('expired_key', 'gone', -5);
        $this->assertNull(Cache::get('expired_key'));
    }

    public function testEventDispatcherInvokesListenersAndSupportsForget(): void {
        $received = [];
        Events::listen('invoice.paid', function (array $payload) use (&$received): void {
            $received[] = $payload['id'];
        });

        Events::dispatch('invoice.paid', ['id' => 'INV-001']);
        Events::forget('invoice.paid');
        Events::dispatch('invoice.paid', ['id' => 'INV-002']);

        $this->assertSame(['INV-001'], $received);
    }

    public function testDatabaseQueueProcessesJobsAndRecordsFailedJobsAfterMaxAttempts(): void {
        Queue::push(SampleQueuedJob::class, ['order_id' => 501]);
        $this->assertTrue(Queue::workOnce());
        $this->assertSame([501], SampleQueuedJob::$processed);

        Queue::push(SampleQueuedJob::class, ['fail' => true], 'default', 1);
        $this->assertFalse(Queue::workOnce());
        $this->assertSame(1, Database::raw('SELECT COUNT(*) AS c FROM failed_jobs')[0]['c']);
    }

    public function testViewIsolatesNestedPartialsAndBlocksPathTraversal(): void {
        $viewDir = dirname(__DIR__, 2) . '/app/Views/_test_tmp_' . uniqid();
        mkdir($viewDir, 0755, true);
        $relPrefix = basename($viewDir);

        try {
            file_put_contents($viewDir . '/layout.php', '<html><body><nav><?= \Core\View::yield("nav") ?></nav><main><?= \Core\View::yield("content") ?></main></body></html>');
            file_put_contents($viewDir . '/partial.php', '<span><?= e($item) ?></span>');
            file_put_contents($viewDir . '/page.php', '<?php \Core\View::layout("' . $relPrefix . '.layout"); \Core\View::startSection("nav"); ?>Menu<?php \Core\View::endSection(); ?><div><?= \Core\View::include("' . $relPrefix . '.partial", ["item" => "Widget"]) ?></div>');

            $rendered = View::render($relPrefix . '.page', ['viewPath' => 'hijack-attempt']);
            $this->assertStringContains('<nav>Menu</nav>', $rendered);
            $this->assertStringContains('<span>Widget</span>', $rendered);

            $this->assertThrows(\InvalidArgumentException::class, fn () => View::render('../config/app'));
        } finally {
            foreach (glob($viewDir . '/*.php') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($viewDir);
        }
    }

    public function testHealthEndpointReturnsStructuredDiagnostics(): void {
        $app = new App(dirname(__DIR__, 2));
        $res = $app->handle(new Request([], [], [], [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/api/health',
            'HTTP_ACCEPT' => 'application/json',
        ]));

        $this->assertSame(200, $res->getStatusCode());
        $body = json_decode($res->getContent(), true);
        $this->assertSame('ok', $body['status']);
        $this->assertArrayHasKey('checks', $body);
        $this->assertTrue($body['checks']['database']['connected']);
    }

    private function removeDir(string $dir): void {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
