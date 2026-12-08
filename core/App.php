<?php

declare(strict_types=1);

namespace Core;

use Throwable;

/**
 * Central application kernel owning container bindings, config/env boot, and HTTP lifecycle.
 */
class App extends Container {
    private static ?self $instance = null;
    public string $version = '2.0.0';
    private string $basePath;
    private bool $booted = false;
    private bool $routesLoaded = false;

    /** @var array<int, class-string> */
    protected array $globalMiddlewares = [];

    public function __construct(?string $basePath = null) {
        $this->basePath = rtrim($basePath ?? dirname(__DIR__), '/\\');
        self::$instance = $this;
        $this->instance(self::class, $this);
        $this->instance(Container::class, $this);
        $this->bootstrap();
    }

    public static function getInstance(?string $basePath = null): self {
        if (!self::$instance) {
            self::$instance = new self($basePath);
        }
        return self::$instance;
    }

    public static function resetInstance(): void {
        Request::setInstance(null);
        if (self::$instance !== null) {
            self::$instance->flush();
            self::$instance = null;
        }
    }

    public function basePath(string $path = ''): string {
        if ($path === '') {
            return $this->basePath;
        }
        return $this->basePath . '/' . ltrim($path, '/');
    }

    public function bootstrap(): void {
        if ($this->booted) {
            return;
        }

        Env::load($this->basePath('.env'));
        Config::load($this->basePath);
        ExceptionHandler::register();
        date_default_timezone_set((string)Config::get('app.timezone', 'UTC'));

        $this->registerCoreBindings();
        $this->booted = true;
    }

    protected function registerCoreBindings(): void {
        $this->singleton(Request::class, fn () => Request::capture());
        $this->globalMiddlewares = [
            Middlewares\RequestIdMiddleware::class,
            Middlewares\SecurityHeadersMiddleware::class,
            Middlewares\CorsMiddleware::class,
        ];
        $defaults = [
            'csrf' => Middlewares\CsrfMiddleware::class,
            'cors' => Middlewares\CorsMiddleware::class,
            'auth' => Middlewares\AuthMiddleware::class,
            'throttle' => Middlewares\ThrottleMiddleware::class,
            'security' => Middlewares\SecurityHeadersMiddleware::class,
        ];
        if (class_exists(\App\Middlewares\RoleMiddleware::class)) {
            $defaults['role'] = \App\Middlewares\RoleMiddleware::class;
        }
        foreach ($defaults as $alias => $class) {
            if (!Router::hasMiddlewareAlias($alias)) {
                Router::aliasMiddleware($alias, $class);
            }
        }
    }

    public function setGlobalMiddlewares(array $middlewares): void {
        $this->globalMiddlewares = $middlewares;
    }

    public function getGlobalMiddlewares(): array {
        return $this->globalMiddlewares;
    }

    public function handle(?Request $request = null): Response {
        $request = $request ?? Request::capture();
        $this->instance(Request::class, $request);

        try {
            $this->loadRoutes();

            $coreDispatch = function (Request $req): Response {
                try {
                    return $this->dispatchToRouter($req);
                } catch (Throwable $e) {
                    return ExceptionHandler::toResponse($e, $req);
                }
            };

            $pipeline = array_reduce(
                array_reverse($this->globalMiddlewares),
                fn (callable $next, string $middlewareClass): callable => function (Request $req) use ($next, $middlewareClass): Response {
                    $instance = $this->make($middlewareClass);
                    $res = $instance->handle($req, $next);
                    return $this->normalizeResponse($res);
                },
                $coreDispatch
            );

            return $pipeline($request);
        } catch (Throwable $e) {
            return ExceptionHandler::toResponse($e, $request);
        }
    }

    public function run(): void {
        if (php_sapi_name() !== 'cli') {
            Session::start();
        }

        $request = Request::capture();
        $response = $this->handle($request);
        $response->send();
    }

    public function loadRoutes(bool $force = false): void {
        if ($this->routesLoaded && !$force) {
            return;
        }

        $cacheFile = $this->basePath('storage/cache/routes.php');
        if (!$force && is_file($cacheFile) && method_exists(Router::class, 'loadCache')) {
            if (Router::loadCache($cacheFile)) {
                $this->routesLoaded = true;
                return;
            }
        }

        $webRoutes = $this->basePath('routes/web.php');
        if (is_file($webRoutes)) {
            require $webRoutes;
        }

        $apiRoutes = $this->basePath('routes/api.php');
        if (is_file($apiRoutes)) {
            Router::group(['prefix' => '/api'], function () use ($apiRoutes): void {
                require $apiRoutes;
            });
        }

        $this->routesLoaded = true;
    }

    private function dispatchToRouter(Request $request): Response {
        if (method_exists(Router::class, 'resolve')) {
            return Router::resolve($request, $this);
        }

        ob_start();
        $result = Router::dispatch($request);
        $buffered = ob_get_clean();

        if ($result instanceof Response) {
            return $result;
        }
        if (is_array($result) || is_object($result)) {
            return Response::json($result);
        }
        if (is_string($result) || is_numeric($result)) {
            return Response::make((string)$result);
        }
        return Response::make($buffered !== false ? $buffered : '');
    }

    private function normalizeResponse(mixed $res): Response {
        if ($res instanceof Response) {
            return $res;
        }
        if (is_array($res) || is_object($res)) {
            return Response::json($res);
        }
        return Response::make((string)$res);
    }
}
