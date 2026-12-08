<?php

declare(strict_types=1);

namespace Tests\Unit;

use Core\App;
use Core\Config;
use Core\Exceptions\ValidationException;
use Core\Middleware;
use Core\Request;
use Core\Response;
use Core\Router;
use Core\Session;
use Core\Validator;
use Tests\TestCase;

class DummyProbeController {
    public function index(Request $request): Response {
        return Response::json(['ok' => true, 'query' => $request->query('q')]);
    }

    public function show(string $id): Response {
        return Response::json(['id' => $id]);
    }
}

class DummyParamMiddleware implements Middleware {
    public function handle(Request $request, \Closure $next, string ...$roles) {
        $res = $next($request);
        if ($res instanceof Response) {
            $res->header('X-Roles-Checked', implode(',', $roles));
        }
        return $res;
    }
}

class RoutingAndHttpTest extends TestCase {
    protected function setUp(): void {
        Config::reset();
        Router::reset();
        App::resetInstance();
        Session::useArrayDriver();
    }

    protected function tearDown(): void {
        Router::reset();
        Config::reset();
        App::resetInstance();
    }

    public function testStaticRoutesMatchAndDynamicConstraintsFilterInvalidParams(): void {
        Router::get('/users/profile', fn () => Response::json(['route' => 'static-profile']));
        Router::get('/users/{id:\d+}', [DummyProbeController::class, 'show']);

        $app = new App(dirname(__DIR__, 2));

        $staticRes = Router::resolve(new Request([], [], [], [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/users/profile',
            'HTTP_ACCEPT' => 'application/json',
        ]), $app);
        $this->assertSame(200, $staticRes->getStatusCode());
        $this->assertStringContains('static-profile', $staticRes->getContent());

        $validDyn = Router::resolve(new Request([], [], [], [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/users/42',
            'HTTP_ACCEPT' => 'application/json',
        ]), $app);
        $this->assertSame(200, $validDyn->getStatusCode());
        $this->assertStringContains('"id": "42"', $validDyn->getContent());

        $invalidDyn = Router::resolve(new Request([], [], [], [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/users/not-a-number',
            'HTTP_ACCEPT' => 'application/json',
        ]), $app);
        $this->assertSame(404, $invalidDyn->getStatusCode());
    }

    public function testMethodNotAllowedReturns405WithAllowHeader(): void {
        Router::get('/orders', fn () => Response::json(['orders' => []]));
        Router::post('/orders', fn () => Response::json(['created' => true], 201));

        $app = new App(dirname(__DIR__, 2));
        $res = Router::resolve(new Request([], [], [], [
            'REQUEST_METHOD' => 'DELETE',
            'REQUEST_URI' => '/orders',
            'HTTP_ACCEPT' => 'application/json',
        ]), $app);

        $this->assertSame(405, $res->getStatusCode());
        $allow = $res->getHeader('Allow');
        $this->assertNotNull($allow);
        $this->assertStringContains('GET', $allow);
        $this->assertStringContains('POST', $allow);
    }

    public function testParameterizedMiddlewareAliasAndDependencyInjectionWork(): void {
        Router::aliasMiddleware('role', DummyParamMiddleware::class);
        Router::get('/admin/audit', [DummyProbeController::class, 'index'])
            ->middleware('role:admin,auditor');

        $app = new App(dirname(__DIR__, 2));
        $res = Router::resolve(new Request(['q' => 'logs'], [], [], [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/admin/audit',
        ]), $app);

        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame('admin,auditor', $res->getHeader('X-Roles-Checked'));
        $this->assertStringContains('"query": "logs"', $res->getContent());
    }

    public function testRouteCacheCompilesAndDispatchesStaticAndNamedRoutes(): void {
        $cacheFile = sys_get_temp_dir() . '/kyro_route_cache_' . uniqid('', true) . '.php';
        try {
            Router::get('/ping', [DummyProbeController::class, 'index'])->name('ping');
            Router::get('/items/{id:\d+}', [DummyProbeController::class, 'show'])->name('items.show');
            $this->assertTrue(Router::writeCache($cacheFile));

            Router::reset();
            $this->assertTrue(Router::loadCache($cacheFile));

            $app = new App(dirname(__DIR__, 2));
            $res = Router::resolve(new Request([], [], [], [
                'REQUEST_METHOD' => 'GET',
                'REQUEST_URI' => '/items/99',
            ]), $app);

            $this->assertSame(200, $res->getStatusCode());
            $this->assertStringContains('"id": "99"', $res->getContent());
            $this->assertStringContains('/items/99', Router::url('items.show', ['id' => 99]));
        } finally {
            if (is_file($cacheFile)) {
                @unlink($cacheFile);
            }
        }
    }

    public function testRequestIpIgnoresUntrustedForwardedHeadersAndRespectsTrustedCidrProxies(): void {
        Config::set('security.trusted_proxies', []);
        $spoofed = new Request([], [], [], [
            'REMOTE_ADDR' => '203.0.113.50',
            'HTTP_X_FORWARDED_FOR' => '127.0.0.1',
            'HTTP_CF_CONNECTING_IP' => '127.0.0.1',
        ]);
        $this->assertSame('203.0.113.50', $spoofed->ip());

        Config::set('security.trusted_proxies', ['10.0.0.0/8']);
        $proxied = new Request([], [], [], [
            'REMOTE_ADDR' => '10.1.2.3',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.77, 10.1.2.1',
        ]);
        $this->assertSame('198.51.100.77', $proxied->ip());
    }

    public function testRequestMethodOverrideOnlyAcceptsSafeAllowlist(): void {
        $valid = new Request([], ['_method' => 'patch'], [], ['REQUEST_METHOD' => 'POST']);
        $this->assertSame('PATCH', $valid->method());

        $disallowed = new Request([], ['_method' => 'TRACE'], [], ['REQUEST_METHOD' => 'POST']);
        $this->assertSame('POST', $disallowed->method());
    }

    public function testResponseGuardsAgainstHeaderCrlfInjection(): void {
        $this->assertThrows(
            \InvalidArgumentException::class,
            fn () => Response::make('ok')->header('X-Test', "abc\r\nInjected: evil"),
            'CR/LF'
        );
    }

    public function testValidatorSupportsUtf8AndThrowsValidationExceptionInsteadOfExiting(): void {
        $req = new Request([], [], [], [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/submit',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], json_encode([
            'name' => 'A',
            'email' => 'not-an-email',
            'role' => 'superuser',
            'password' => 'secret123',
            'password_confirmation' => 'mismatch',
        ]));

        $this->assertThrows(ValidationException::class, function () use ($req) {
            $req->validate([
                'name' => 'required|string|min:3',
                'email' => 'required|email',
                'role' => 'required|in:admin,member',
                'password' => 'required|min:6|confirmed',
            ]);
        });

        $valid = Validator::make([
            'title' => 'Café',
            'qty' => '5',
            'uuid' => '550e8400-e29b-41d4-a716-446655440000',
        ], [
            'title' => 'required|string|min:4|max:4',
            'qty' => 'required|integer|between:1,10',
            'uuid' => 'required|uuid',
        ]);
        $this->assertSame('Café', $valid['title']);
        $this->assertSame(5, $valid['qty']);
    }
}
