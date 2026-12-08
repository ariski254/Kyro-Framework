<?php

declare(strict_types=1);

namespace Tests\Unit;

use Core\App;
use Core\Autoloader;
use Core\Config;
use Core\Container;
use Core\Env;
use Core\Request;
use Core\Response;
use Core\Router;
use Tests\TestCase;

interface SampleMailerInterface {
    public function name(): string;
}

class SampleMailer implements SampleMailerInterface {
    public function name(): string {
        return 'smtp';
    }
}

class SampleService {
    public function __construct(public SampleMailerInterface $mailer) {
    }
}

class CoreFoundationTest extends TestCase {
    private string $tmpEnv;

    protected function setUp(): void {
        $this->tmpEnv = sys_get_temp_dir() . '/kyro_test_env_' . uniqid('', true);
        Env::reset();
        Config::reset();
        App::resetInstance();
    }

    protected function tearDown(): void {
        if (file_exists($this->tmpEnv)) {
            @unlink($this->tmpEnv);
        }
        Router::reset();
        Env::reset();
        Config::reset();
        App::resetInstance();
    }

    public function testAutoloaderClassExists(): void {
        $this->assertTrue(class_exists(Autoloader::class));
    }

    public function testContainerResolvesSingletonsAndAutowiresInterfaces(): void {
        $container = new Container();
        $container->singleton(SampleMailerInterface::class, SampleMailer::class);

        $first = $container->make(SampleService::class);
        $second = $container->make(SampleService::class);

        $this->assertInstanceOf(SampleService::class, $first);
        $this->assertSame('smtp', $first->mailer->name());
        $this->assertSame($first->mailer, $second->mailer);
    }

    public function testContainerDetectsCircularDependencies(): void {
        $container = new Container();
        $container->bind('a', fn (Container $c) => $c->make('b'));
        $container->bind('b', fn (Container $c) => $c->make('a'));

        $this->assertThrows(\RuntimeException::class, fn () => $container->make('a'), 'Circular dependency');
    }

    public function testEnvParsesQuotedInlineCommentsInterpolationAndTypes(): void {
        file_put_contents($this->tmpEnv, <<<ENV
# Comment line
APP_NAME="Kyro Enterprise"
APP_DEBUG=false
APP_PORT=8080 # inline comment
EMPTY_VAL=
HASH_IN_QUOTES="foo#bar"
GREETING="Hello \${APP_NAME}"
ENV);

        Env::load($this->tmpEnv, true);

        $this->assertSame('Kyro Enterprise', Env::string('APP_NAME'));
        $this->assertFalse(Env::bool('APP_DEBUG', true));
        $this->assertSame(8080, Env::int('APP_PORT'));
        $this->assertSame('', Env::string('EMPTY_VAL', 'fallback'));
        $this->assertSame('foo#bar', Env::string('HASH_IN_QUOTES'));
        $this->assertSame('Hello Kyro Enterprise', Env::string('GREETING'));
    }

    public function testConfigSupportsCompileAndLoadFromCache(): void {
        $cacheFile = sys_get_temp_dir() . '/kyro_cfg_cache_' . uniqid('', true) . '.php';
        try {
            Config::set('app.name', 'CachedKyro');
            Config::set('security.trusted_proxies', ['10.0.0.0/8']);
            $this->assertTrue(Config::writeCache($cacheFile));

            Config::reset();
            Config::loadFromCache($cacheFile);

            $this->assertSame('CachedKyro', Config::get('app.name'));
            $this->assertSame(['10.0.0.0/8'], Config::get('security.trusted_proxies'));
        } finally {
            if (file_exists($cacheFile)) {
                @unlink($cacheFile);
            }
        }
    }

    public function testAppHandlesRequestThroughLifecycleWithoutExit(): void {
        $app = new App(dirname(__DIR__, 2));
        $request = new Request(['ping' => '1'], [], [], [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/api/status',
            'HTTP_ACCEPT' => 'application/json',
        ]);

        $response = $app->handle($request);
        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContains('"framework": "Kyro"', $response->getContent());
    }
}
