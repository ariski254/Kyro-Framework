<?php

declare(strict_types=1);

namespace Core\Middlewares;

use Closure;
use Core\Config;
use Core\Middleware;
use Core\Request;
use Core\Response;

/**
 * Applies enterprise HTTP security headers to outgoing responses.
 */
class SecurityHeadersMiddleware implements Middleware {
    public function handle(Request $request, Closure $next) {
        $response = $next($request);

        if ($response instanceof Response) {
            $headers = (array)Config::get('security.headers', [
                'X-Content-Type-Options' => 'nosniff',
                'X-Frame-Options' => 'SAMEORIGIN',
                'Referrer-Policy' => 'strict-origin-when-cross-origin',
            ]);

            foreach ($headers as $name => $value) {
                $response->header((string)$name, (string)$value);
            }

            if ((bool)Config::get('security.hsts', false)) {
                $response->header('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
            }
        }

        return $response;
    }
}
