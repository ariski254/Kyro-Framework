<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middlewares\RoleMiddleware;
use Core\App;
use Core\Auth;
use Core\Cache;
use Core\Config;
use Core\Crypto;
use Core\Csrf;
use Core\Hash;
use Core\Jwt;
use Core\Middlewares\AuthMiddleware;
use Core\Middlewares\CorsMiddleware;
use Core\Middlewares\CsrfMiddleware;
use Core\Middlewares\RequestIdMiddleware;
use Core\Middlewares\SecurityHeadersMiddleware;
use Core\Middlewares\ThrottleMiddleware;
use Core\RateLimiter;
use Core\Request;
use Core\Response;
use Core\Router;
use Core\Session;
use Tests\TestCase;

class SecurityAndMiddlewareTest extends TestCase {
    protected function setUp(): void {
        Config::reset();
        Router::reset();
        App::resetInstance();
        Session::useArrayDriver();
        Cache::useArrayDriver();
        Auth::logout();
        Config::set('app.key', 'base64:' . base64_encode(random_bytes(32)));
    }

    protected function tearDown(): void {
        Auth::logout();
        Router::reset();
        Config::reset();
        App::resetInstance();
    }

    public function testCryptoEncryptsAndDetectsTampering(): void {
        $cipher = Crypto::encrypt(['user_id' => 7, 'scope' => 'billing']);
        $this->assertStringNotContains('billing', $cipher);
        $this->assertSame(['user_id' => 7, 'scope' => 'billing'], Crypto::decrypt($cipher));

        $tampered = substr($cipher, 0, -4) . 'AAAA';
        $this->assertThrows(\RuntimeException::class, fn () => Crypto::decrypt($tampered));
    }

    public function testJwtSignsVerifiesAndRejectsExpiredOrTamperedTokens(): void {
        $token = Jwt::encode(['sub' => 42, 'role' => 'admin'], 300);
        $claims = Jwt::decode($token);

        $this->assertSame(42, $claims['sub']);
        $this->assertSame('admin', $claims['role']);

        $parts = explode('.', $token);
        $badToken = $parts[0] . '.' . $parts[1] . '.invalid_sig';
        $this->assertThrows(\RuntimeException::class, fn () => Jwt::decode($badToken), 'Signature');

        $expired = Jwt::encode(['sub' => 42], -10);
        $this->assertThrows(\RuntimeException::class, fn () => Jwt::decode($expired), 'expired');
    }

    public function testHashUsesModernAlgorithmAndVerifiesPassword(): void {
        $hash = Hash::make('enterprise-pass-!99');
        $this->assertTrue(Hash::check('enterprise-pass-!99', $hash));
        $this->assertFalse(Hash::check('wrong-pass', $hash));
    }

    public function testCsrfMiddlewareBlocksMissingTokenAndAllowsValidHeaderOrField(): void {
        Router::post('/account/update', fn () => Response::json(['updated' => true]))
            ->middleware(CsrfMiddleware::class);

        $app = new App(dirname(__DIR__, 2));

        $blocked = Router::resolve(new Request([], [], [], [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/account/update',
            'HTTP_ACCEPT' => 'application/json',
        ]), $app);
        $this->assertSame(419, $blocked->getStatusCode());

        $token = Csrf::token();
        $allowed = Router::resolve(new Request([], ['_csrf_token' => $token], [], [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/account/update',
            'HTTP_ACCEPT' => 'application/json',
        ]), $app);
        $this->assertSame(200, $allowed->getStatusCode());
    }

    public function testCorsMiddlewareRespectsAllowedOriginsConfig(): void {
        Config::set('cors.allowed_origins', ['https://portal.enterprise.test']);
        Config::set('cors.supports_credentials', true);

        Router::get('/api/ping', fn () => Response::json(['pong' => true]))
            ->middleware(CorsMiddleware::class);

        $app = new App(dirname(__DIR__, 2));

        $allowed = Router::resolve(new Request([], [], [], [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/api/ping',
            'HTTP_ORIGIN' => 'https://portal.enterprise.test',
        ]), $app);
        $this->assertSame('https://portal.enterprise.test', $allowed->getHeader('Access-Control-Allow-Origin'));
        $this->assertSame('true', $allowed->getHeader('Access-Control-Allow-Credentials'));

        $blocked = Router::resolve(new Request([], [], [], [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/api/ping',
            'HTTP_ORIGIN' => 'https://evil.example',
        ]), $app);
        $this->assertNull($blocked->getHeader('Access-Control-Allow-Origin'));
    }

    public function testThrottleMiddlewareLimitsExcessiveRequestsWithHeaders(): void {
        Router::aliasMiddleware('throttle', ThrottleMiddleware::class);
        Router::get('/api/heavy', fn () => Response::json(['ok' => true]))
            ->middleware('throttle:2,1');

        $app = new App(dirname(__DIR__, 2));
        $makeReq = fn () => new Request([], [], [], [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/api/heavy',
            'REMOTE_ADDR' => '198.51.100.20',
            'HTTP_ACCEPT' => 'application/json',
        ]);

        $r1 = Router::resolve($makeReq(), $app);
        $this->assertSame(200, $r1->getStatusCode());
        $this->assertSame('1', $r1->getHeader('X-RateLimit-Remaining'));

        $r2 = Router::resolve($makeReq(), $app);
        $this->assertSame(200, $r2->getStatusCode());
        $this->assertSame('0', $r2->getHeader('X-RateLimit-Remaining'));

        $r3 = Router::resolve($makeReq(), $app);
        $this->assertSame(429, $r3->getStatusCode());
        $this->assertNotNull($r3->getHeader('Retry-After'));
    }

    public function testAuthAndRoleMiddlewareProtectEndpointsWithJwt(): void {
        Router::aliasMiddleware('auth', AuthMiddleware::class);
        Router::aliasMiddleware('role', RoleMiddleware::class);
        Router::get('/api/admin/metrics', fn () => Response::json(['secret' => 1]))
            ->middleware(['auth', 'role:admin']);

        $app = new App(dirname(__DIR__, 2));

        $unauth = Router::resolve(new Request([], [], [], [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/api/admin/metrics',
            'HTTP_ACCEPT' => 'application/json',
        ]), $app);
        $this->assertSame(401, $unauth->getStatusCode());

        $memberToken = Jwt::encode(['sub' => 10, 'role' => 'member', 'email' => 'm@corp.test'], 300);
        $forbidden = Router::resolve(new Request([], [], [], [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/api/admin/metrics',
            'HTTP_AUTHORIZATION' => "Bearer {$memberToken}",
            'HTTP_ACCEPT' => 'application/json',
        ]), $app);
        $this->assertSame(403, $forbidden->getStatusCode());

        $adminToken = Jwt::encode(['sub' => 1, 'role' => 'admin', 'email' => 'a@corp.test'], 300);
        $ok = Router::resolve(new Request([], [], [], [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/api/admin/metrics',
            'HTTP_AUTHORIZATION' => "Bearer {$adminToken}",
            'HTTP_ACCEPT' => 'application/json',
        ]), $app);
        $this->assertSame(200, $ok->getStatusCode());
    }

    public function testSecurityHeadersAndRequestIdMiddlewaresPropagateTraceAndHardeningHeaders(): void {
        Router::get('/secure-check', fn (Request $req) => Response::json(['rid' => $req->attribute('request_id')]))
            ->middleware([RequestIdMiddleware::class, SecurityHeadersMiddleware::class]);

        $app = new App(dirname(__DIR__, 2));
        $res = Router::resolve(new Request([], [], [], [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/secure-check',
        ]), $app);

        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame('nosniff', $res->getHeader('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $res->getHeader('X-Frame-Options'));
        $rid = $res->getHeader('X-Request-ID');
        $this->assertNotNull($rid);
        $this->assertStringContains($rid, $res->getContent());
    }

    public function testValidationExceptionReturns422JsonThroughAppPipelineWithoutExit(): void {
        Router::post('/api/validate-probe', function (Request $req) {
            $req->validate(['email' => 'required|email']);
            return Response::json(['ok' => true]);
        });

        $app = new App(dirname(__DIR__, 2));
        $app->setGlobalMiddlewares([RequestIdMiddleware::class, SecurityHeadersMiddleware::class]);

        $res = $app->handle(new Request([], [], [], [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/api/validate-probe',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], json_encode(['email' => 'bad'])));

        $this->assertSame(422, $res->getStatusCode());
        $this->assertNotNull($res->getHeader('X-Request-ID'));
        $this->assertStringContains('"errors"', $res->getContent());
    }
}
