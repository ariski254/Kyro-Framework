<?php

declare(strict_types=1);

use Core\App;
use Core\Auth;
use Core\Cache;
use Core\Config;
use Core\Csrf;
use Core\Env;
use Core\Events;
use Core\Exceptions\HttpException;
use Core\Logger;
use Core\Request;
use Core\Response;
use Core\Router;
use Core\Session;

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed {
        return Env::get($key, $default);
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed {
        return Config::get($key, $default);
    }
}

if (!function_exists('app')) {
    function app(?string $abstract = null): mixed {
        $instance = App::getInstance();
        return $abstract === null ? $instance : $instance->make($abstract);
    }
}

if (!function_exists('request')) {
    function request(?string $key = null, mixed $default = null): mixed {
        $req = App::getInstance()->make(Request::class);
        return $key === null ? $req : $req->input($key, $default);
    }
}

if (!function_exists('response')) {
    function response(string $content = '', int $status = 200, array $headers = []): Response {
        return Response::make($content, $status, $headers);
    }
}

if (!function_exists('json')) {
    function json(mixed $data, int $status = 200, array $headers = []): Response {
        return Response::json($data, $status, $headers);
    }
}

if (!function_exists('view')) {
    function view(string $view, array $data = [], int $status = 200): Response {
        return Response::view($view, $data, $status);
    }
}

if (!function_exists('redirect')) {
    function redirect(string $url, int $status = 302): Response {
        return Response::redirect($url, $status);
    }
}

if (!function_exists('abort')) {
    function abort(int $code, string $message = '', array $headers = []): never {
        throw new HttpException($code, $message, $headers);
    }
}

if (!function_exists('session')) {
    function session(?string $key = null, mixed $default = null): mixed {
        if ($key === null) {
            return new class {
                public function get(string $key, mixed $default = null): mixed { return Session::get($key, $default); }
                public function set(string $key, mixed $val): void { Session::set($key, $val); }
                public function has(string $key): bool { return Session::has($key); }
                public function flash(string $key, mixed $val): void { Session::flash($key, $val); }
            };
        }
        return Session::get($key, $default);
    }
}

if (!function_exists('auth')) {
    function auth(): ?array {
        return Auth::user();
    }
}

if (!function_exists('cache')) {
    function cache(?string $key = null, mixed $default = null): mixed {
        if ($key === null) {
            return new class {
                public function get(string $key, mixed $default = null): mixed { return Cache::get($key, $default); }
                public function set(string $key, mixed $val, ?int $ttl = null): bool { return Cache::set($key, $val, $ttl); }
                public function remember(string $key, int $ttl, Closure $cb): mixed { return Cache::remember($key, $ttl, $cb); }
                public function delete(string $key): bool { return Cache::delete($key); }
            };
        }
        return Cache::get($key, $default);
    }
}

if (!function_exists('logger')) {
    function logger(string $message, array $context = [], string $level = 'info'): void {
        Logger::log($level, $message, $context);
    }
}

if (!function_exists('event')) {
    function event(string $name, mixed $payload = null): array {
        return Events::dispatch($name, $payload);
    }
}

if (!function_exists('old')) {
    function old(string $key, mixed $default = null): mixed {
        $old = Session::getFlash('old', []);
        return is_array($old) ? ($old[$key] ?? $default) : $default;
    }
}

if (!function_exists('errors')) {
    function errors(?string $field = null): array {
        $all = Session::getFlash('errors', []);
        if (!is_array($all)) {
            return [];
        }
        return $field === null ? $all : ($all[$field] ?? []);
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string {
        return Csrf::token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string {
        return Csrf::field();
    }
}

if (!function_exists('route')) {
    function route(string $name, array $params = []): string {
        return Router::url($name, $params);
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string {
        $base = rtrim((string)Config::get('app.url', 'http://localhost:8000'), '/');
        $path = ltrim($path, '/');
        return $path !== '' ? "{$base}/{$path}" : $base;
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string {
        return url(ltrim($path, '/'));
    }
}

if (!function_exists('e')) {
    function e(string|int|float|null $value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('dump')) {
    function dump(mixed ...$vars): void {
        foreach ($vars as $var) {
            if (php_sapi_name() === 'cli') {
                var_dump($var);
            } else {
                echo '<pre style="background:#0f172a;color:#38bdf8;padding:1rem;border-radius:8px;font-family:monospace;margin:0.5rem 0;border:1px solid #1e293b;">';
                var_dump($var);
                echo '</pre>';
            }
        }
    }
}

if (!function_exists('dd')) {
    function dd(mixed ...$vars): never {
        dump(...$vars);
        exit(1);
    }
}
