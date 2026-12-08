<?php

declare(strict_types=1);

namespace Core;

use Closure;
use Core\Exceptions\HttpException;
use LogicException;

/**
 * High-speed router with O(1) static path lookup, segment-indexed dynamic buckets, and cache support.
 */
class Router {
    /** @var Route[] */
    protected static array $routes = [];

    /** @var array<string, array<string, Route>> */
    protected static array $staticMap = [];

    /** @var array<string, array<string, Route[]>> */
    protected static array $dynamicBuckets = [];

    /** @var array<string, Route> */
    protected static array $namedRoutes = [];

    protected static array $groupStack = [];
    protected static array $middlewareAliases = [];
    protected static mixed $fallbackAction = null;

    public static function reset(): void {
        self::$routes = [];
        self::$staticMap = [];
        self::$dynamicBuckets = [];
        self::$namedRoutes = [];
        self::$groupStack = [];
        self::$middlewareAliases = [];
        self::$fallbackAction = null;
    }

    public static function aliasMiddleware(string $alias, string $class): void {
        self::$middlewareAliases[$alias] = $class;
    }

    public static function hasMiddlewareAlias(string $alias): bool {
        return isset(self::$middlewareAliases[$alias]);
    }

    public static function get(string $uri, mixed $action): Route {
        return self::addRoute(['GET'], $uri, $action);
    }

    public static function post(string $uri, mixed $action): Route {
        return self::addRoute(['POST'], $uri, $action);
    }

    public static function put(string $uri, mixed $action): Route {
        return self::addRoute(['PUT'], $uri, $action);
    }

    public static function patch(string $uri, mixed $action): Route {
        return self::addRoute(['PATCH'], $uri, $action);
    }

    public static function delete(string $uri, mixed $action): Route {
        return self::addRoute(['DELETE'], $uri, $action);
    }

    public static function options(string $uri, mixed $action): Route {
        return self::addRoute(['OPTIONS'], $uri, $action);
    }

    public static function any(string $uri, mixed $action): Route {
        return self::addRoute(['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], $uri, $action);
    }

    public static function match(array $methods, string $uri, mixed $action): Route {
        return self::addRoute($methods, $uri, $action);
    }

    public static function resource(string $uri, string $controller): void {
        $base = '/' . trim($uri, '/');
        $name = trim(str_replace('/', '.', $base), '.');
        self::get($base, [$controller, 'index'])->name("{$name}.index");
        self::get("{$base}/create", [$controller, 'create'])->name("{$name}.create");
        self::post($base, [$controller, 'store'])->name("{$name}.store");
        self::get("{$base}/{id}", [$controller, 'show'])->name("{$name}.show");
        self::get("{$base}/{id}/edit", [$controller, 'edit'])->name("{$name}.edit");
        self::match(['PUT', 'PATCH'], "{$base}/{id}", [$controller, 'update'])->name("{$name}.update");
        self::delete("{$base}/{id}", [$controller, 'destroy'])->name("{$name}.destroy");
    }

    public static function apiResource(string $uri, string $controller): void {
        $base = '/' . trim($uri, '/');
        $name = trim(str_replace('/', '.', $base), '.');
        self::get($base, [$controller, 'index'])->name("{$name}.index");
        self::post($base, [$controller, 'store'])->name("{$name}.store");
        self::get("{$base}/{id}", [$controller, 'show'])->name("{$name}.show");
        self::match(['PUT', 'PATCH'], "{$base}/{id}", [$controller, 'update'])->name("{$name}.update");
        self::delete("{$base}/{id}", [$controller, 'destroy'])->name("{$name}.destroy");
    }

    public static function fallback(mixed $action): void {
        self::$fallbackAction = $action;
    }

    public static function group(array $attributes, Closure $callback): void {
        self::$groupStack[] = $attributes;
        try {
            $callback();
        } finally {
            array_pop(self::$groupStack);
        }
    }

    protected static function addRoute(array $methods, string $uri, mixed $action): Route {
        $prefix = '';
        $groupMiddlewares = [];

        foreach (self::$groupStack as $group) {
            if (isset($group['prefix'])) {
                $prefix .= '/' . trim((string)$group['prefix'], '/');
            }
            if (isset($group['middleware'])) {
                $m = is_array($group['middleware']) ? $group['middleware'] : [$group['middleware']];
                $groupMiddlewares = array_merge($groupMiddlewares, $m);
            }
        }

        $trimmed = trim($prefix . '/' . trim($uri, '/'), '/');
        $fullUri = $trimmed === '' ? '/' : '/' . $trimmed;

        $route = new Route($methods, $fullUri, $action);

        if (!empty($groupMiddlewares)) {
            $route->middleware($groupMiddlewares);
        }

        self::$routes[] = $route;
        self::indexRoute($route);

        return $route;
    }

    public static function registerNamedRoute(string $name, Route $route): void {
        self::$namedRoutes[$name] = $route;
    }

    public static function url(string $name, array $params = []): string {
        if (!isset(self::$namedRoutes[$name])) {
            throw new \RuntimeException("Route dengan nama [{$name}] tidak terdaftar.");
        }

        $uri = self::$namedRoutes[$name]->getNormalizedUri();
        foreach ($params as $key => $val) {
            $uri = str_replace('{' . $key . '}', rawurlencode((string)$val), $uri);
        }

        return url($uri);
    }

    public static function getRoutes(): array {
        return self::$routes;
    }

    public static function writeCache(string $cacheFile): bool {
        $serialized = [];
        foreach (self::$routes as $route) {
            if ($route->getAction() instanceof Closure) {
                throw new LogicException("Cannot cache route [{$route->getUri()}] because its action is a Closure.");
            }
            $serialized[] = $route->toArray();
        }

        $payload = [
            'routes' => $serialized,
            'aliases' => self::$middlewareAliases,
        ];

        $dir = dirname($cacheFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $export = "<?php\n\nreturn " . var_export($payload, true) . ";\n";
        $tmp = $cacheFile . '.' . uniqid('tmp_', true);
        if (file_put_contents($tmp, $export, LOCK_EX) === false) {
            return false;
        }
        return rename($tmp, $cacheFile);
    }

    public static function loadCache(string $cacheFile, bool $replace = false): bool {
        if (!is_file($cacheFile)) {
            return false;
        }
        $payload = require $cacheFile;
        if (!is_array($payload) || !isset($payload['routes'])) {
            return false;
        }

        if ($replace) {
            self::reset();
        }
        self::$middlewareAliases = array_merge($payload['aliases'] ?? [], self::$middlewareAliases);
        foreach ($payload['routes'] as $item) {
            $route = Route::fromArray($item);
            self::$routes[] = $route;
            self::indexRoute($route);
            if ($route->getName() !== null) {
                self::$namedRoutes[$route->getName()] = $route;
            }
        }
        return true;
    }

    public static function dispatch(?Request $request = null): void {
        $request = $request ?? Request::capture();
        $response = self::resolve($request, App::getInstance());
        $response->send($request->method() === 'HEAD');
    }

    public static function resolve(Request $request, ?App $app = null): Response {
        $app = $app ?? App::getInstance();
        $app->instance(Request::class, $request);
        Request::setInstance($request);
        $uri = $request->uri();
        $method = $request->method();
        $parameters = [];

        $matchedRoute = self::findMatchingRoute($method, $uri, $parameters);

        if (!$matchedRoute) {
            $allowedMethods = self::findAllowedMethods($uri, $method);
            if (!empty($allowedMethods)) {
                $allowHeader = implode(', ', $allowedMethods);
                if ($request->wantsJson()) {
                    return Response::json(['error' => 'Method Not Allowed'], 405, ['Allow' => $allowHeader]);
                }
                return Response::make('<h1>405 Method Not Allowed</h1>', 405, [
                    'Content-Type' => 'text/html; charset=UTF-8',
                    'Allow' => $allowHeader,
                ]);
            }

            if (self::$fallbackAction !== null) {
                return self::normalizeResponse(self::invokeAction(self::$fallbackAction, [], $request, $app));
            }

            return self::notFoundResponse($request);
        }

        $middlewares = $matchedRoute->getMiddlewares();

        $actionClosure = function (Request $req) use ($matchedRoute, $parameters, $app): Response {
            $raw = self::invokeAction($matchedRoute->getAction(), $parameters, $req, $app);
            return self::normalizeResponse($raw);
        };

        $pipeline = array_reduce(
            array_reverse($middlewares),
            function (callable $next, mixed $middlewareSpec) use ($app): callable {
                return function (Request $req) use ($next, $middlewareSpec, $app): Response {
                    [$class, $args] = self::parseMiddlewareSpec($middlewareSpec);
                    $instance = $app->make($class);
                    $res = $instance->handle($req, $next, ...$args);
                    return self::normalizeResponse($res);
                };
            },
            $actionClosure
        );

        return $pipeline($request);
    }

    private static function indexRoute(Route $route): void {
        // Defer regex indexing until dispatch time if route constraints are mutated later?
        // Constraints update Route in-place, so static/dynamic bucket is still valid by URI shape.
        foreach ($route->getMethods() as $method) {
            if ($route->isStatic()) {
                self::$staticMap[$method][$route->getUri()] = $route;
            } else {
                self::$dynamicBuckets[$method][$route->getFirstSegment()][] = $route;
            }
        }
    }

    private static function findMatchingRoute(string $method, string $uri, array &$parameters): ?Route {
        if (isset(self::$staticMap[$method][$uri])) {
            $parameters = [];
            return self::$staticMap[$method][$uri];
        }

        $segments = explode('/', ltrim($uri, '/'));
        $first = $segments[0] ?? '';
        $candidateBuckets = [];

        if ($first !== '' && isset(self::$dynamicBuckets[$method][$first])) {
            $candidateBuckets[] = self::$dynamicBuckets[$method][$first];
        }
        if (isset(self::$dynamicBuckets[$method]['*'])) {
            $candidateBuckets[] = self::$dynamicBuckets[$method]['*'];
        }

        foreach ($candidateBuckets as $bucket) {
            foreach ($bucket as $route) {
                if ($route->matchesPath($uri, $parameters)) {
                    return $route;
                }
            }
        }

        return null;
    }

    private static function findAllowedMethods(string $uri, string $excludeMethod): array {
        $allowed = [];
        $allMethods = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

        foreach ($allMethods as $m) {
            if ($m === $excludeMethod) {
                continue;
            }
            $dummy = [];
            if (self::findMatchingRoute($m, $uri, $dummy) !== null) {
                $allowed[] = $m;
            }
        }

        return $allowed;
    }

    private static function parseMiddlewareSpec(mixed $spec): array {
        if (!is_string($spec)) {
            return [(string)$spec, []];
        }

        $name = $spec;
        $args = [];
        if (str_contains($spec, ':')) {
            [$name, $argStr] = explode(':', $spec, 2);
            $args = array_map('trim', explode(',', $argStr));
        }

        $class = self::$middlewareAliases[$name] ?? $name;
        return [$class, $args];
    }

    private static function invokeAction(mixed $action, array $parameters, Request $request, App $app): mixed {
        if ($action instanceof Closure || (is_callable($action) && !is_array($action) && !is_string($action))) {
            return $app->call($action, $parameters);
        }

        if (is_array($action) && count($action) === 2) {
            [$controllerClass, $methodName] = $action;
            if (!class_exists($controllerClass)) {
                throw new HttpException(500, "Controller [{$controllerClass}] tidak ditemukan.");
            }
            $controller = $app->make($controllerClass);
            if (!method_exists($controller, $methodName)) {
                throw new HttpException(500, "Method [{$methodName}] tidak ditemukan di [{$controllerClass}].");
            }
            return $app->call([$controller, $methodName], $parameters);
        }

        if (is_string($action) && str_contains($action, '@')) {
            [$controllerClass, $methodName] = explode('@', $action, 2);
            $fullClass = str_contains($controllerClass, '\\') ? $controllerClass : "App\\Controllers\\{$controllerClass}";
            if (!class_exists($fullClass)) {
                throw new HttpException(500, "Controller [{$fullClass}] tidak ditemukan.");
            }
            $controller = $app->make($fullClass);
            if (!method_exists($controller, $methodName)) {
                throw new HttpException(500, "Method [{$methodName}] tidak ditemukan di [{$fullClass}].");
            }
            return $app->call([$controller, $methodName], $parameters);
        }

        if (is_string($action) && class_exists($action)) {
            return $app->call([$app->make($action), '__invoke'], $parameters);
        }

        throw new \RuntimeException('Action rute tidak valid.');
    }

    private static function normalizeResponse(mixed $response): Response {
        if ($response instanceof Response) {
            return $response;
        }
        if (is_array($response) || is_object($response)) {
            return Response::json($response);
        }
        return Response::make((string)$response);
    }

    private static function notFoundResponse(Request $request): Response {
        if ($request->wantsJson()) {
            return Response::json(['error' => 'Endpoint tidak ditemukan.'], 404);
        }

        $custom404 = dirname(__DIR__) . '/app/Views/errors/404.php';
        if (is_file($custom404)) {
            return Response::view('errors.404', ['uri' => $request->uri()], 404);
        }

        return Response::make(
            '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>404 Not Found</title></head><body><h1>404</h1><p>Halaman tidak ditemukan.</p></body></html>',
            404,
            ['Content-Type' => 'text/html; charset=UTF-8']
        );
    }
}
