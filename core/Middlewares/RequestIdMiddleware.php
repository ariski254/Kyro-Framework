<?php

declare(strict_types=1);

namespace Core\Middlewares;

use Closure;
use Core\Middleware;
use Core\Request;
use Core\Response;

/**
 * Generates or propagates a sanitized X-Request-ID correlation identifier.
 */
class RequestIdMiddleware implements Middleware {
    public function handle(Request $request, Closure $next) {
        $incoming = $request->header('X-Request-ID');
        $requestId = (is_string($incoming) && preg_match('/^[a-zA-Z0-9._-]{8,64}$/', $incoming))
            ? $incoming
            : $this->generateUuidV4();

        $request->setAttribute('request_id', $requestId);

        $response = $next($request);
        if ($response instanceof Response) {
            $response->header('X-Request-ID', $requestId);
        }

        return $response;
    }

    private function generateUuidV4(): string {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
