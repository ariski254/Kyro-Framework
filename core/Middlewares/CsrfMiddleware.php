<?php

declare(strict_types=1);

namespace Core\Middlewares;

use Closure;
use Core\Config;
use Core\Csrf;
use Core\Middleware;
use Core\Request;
use Core\Response;

/**
 * Verifies CSRF token on state-changing requests outside configured exception paths.
 */
class CsrfMiddleware implements Middleware {
    public function handle(Request $request, Closure $next) {
        $readingMethods = ['GET', 'HEAD', 'OPTIONS'];

        if (!in_array($request->method(), $readingMethods, true) && !$this->isExcepted($request->uri())) {
            $token = $request->input('_csrf_token')
                ?? $request->header('X-CSRF-TOKEN')
                ?? $request->header('X-XSRF-TOKEN');

            if (!Csrf::validate(is_string($token) ? $token : null)) {
                if ($request->wantsJson()) {
                    return Response::json(['error' => 'CSRF token mismatch or expired.'], 419);
                }

                return Response::make(
                    '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>419 | Sesi Kedaluwarsa</title><style>body{font-family:ui-sans-serif,-apple-system,sans-serif;background:#f7f7f5;color:#111317;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px}@media(prefers-color-scheme:dark){body{background:#0b0c0e;color:#f4f4f5}main{background:#121418;border-color:rgba(255,255,255,.11)}a{background:#f4f4f5;color:#0b0c0e}}main{background:#fff;border:1px solid rgba(17,19,23,.12);border-radius:10px;padding:28px;max-width:440px;width:100%}h1{font-size:22px;margin:0 0 10px}p{font-size:15px;line-height:1.5;margin:0 0 20px;opacity:.8}a{display:inline-flex;align-items:center;min-height:44px;padding:0 16px;border-radius:7px;background:#111317;color:#fff;text-decoration:none;font-size:14px;font-weight:500}a:focus-visible{outline:2px solid #1d4ed8;outline-offset:3px}</style></head><body><main><h1>419 | Sesi Kedaluwarsa</h1><p>Token CSRF tidak valid atau sesi telah kedaluwarsa. Muat ulang halaman lalu coba kembali.</p><a href="/">Kembali ke Beranda</a></main></body></html>',
                    419,
                    ['Content-Type' => 'text/html; charset=UTF-8']
                );
            }
        }

        return $next($request);
    }

    private function isExcepted(string $uri): bool {
        $patterns = (array)Config::get('security.csrf_except', []);
        foreach ($patterns as $pattern) {
            if ($pattern === $uri) {
                return true;
            }
            $regex = '#^' . str_replace('\*', '.*', preg_quote((string)$pattern, '#')) . '$#';
            if (preg_match($regex, $uri) === 1) {
                return true;
            }
        }
        return false;
    }
}
