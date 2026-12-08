<?php

declare(strict_types=1);

namespace Core\Middlewares;

use Closure;
use Core\Auth;
use Core\Middleware;
use Core\RateLimiter;
use Core\Request;
use Core\Response;

/**
 * Route throttling middleware (usage: throttle:<maxAttempts>,<decayMinutes>).
 */
class ThrottleMiddleware implements Middleware {
    public function handle(Request $request, Closure $next, string $maxAttempts = '60', string $decayMinutes = '1') {
        $limit = max(1, (int)$maxAttempts);
        $decaySeconds = max(1, (int)$decayMinutes) * 60;
        $identity = Auth::id() !== null ? 'user:' . Auth::id() : 'ip:' . $request->ip();
        $key = $identity . '|' . $request->method() . '|' . $request->uri();

        if (!RateLimiter::attempt($key, $limit, $decaySeconds)) {
            $retryAfter = max(1, RateLimiter::retryAfter($key));
            $headers = [
                'X-RateLimit-Limit' => (string)$limit,
                'X-RateLimit-Remaining' => '0',
                'Retry-After' => (string)$retryAfter,
            ];

            if ($request->wantsJson()) {
                return Response::json(['error' => 'Too Many Requests', 'retry_after' => $retryAfter], 429, $headers);
            }
            return Response::make('<h1>429 Too Many Requests</h1>', 429, array_merge($headers, [
                'Content-Type' => 'text/html; charset=UTF-8',
            ]));
        }

        $response = $next($request);
        if ($response instanceof Response) {
            $response->header('X-RateLimit-Limit', (string)$limit)
                ->header('X-RateLimit-Remaining', (string)RateLimiter::remaining($key, $limit));
        }

        return $response;
    }
}
