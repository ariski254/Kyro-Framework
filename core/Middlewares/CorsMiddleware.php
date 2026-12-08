<?php

declare(strict_types=1);

namespace Core\Middlewares;

use Closure;
use Core\Config;
use Core\Middleware;
use Core\Request;
use Core\Response;

/**
 * Config-driven CORS middleware supporting allowlisted origins, credentials, and preflight caching.
 */
class CorsMiddleware implements Middleware {
    public function handle(Request $request, Closure $next) {
        $origin = $request->header('Origin');
        $allowedOrigins = (array)Config::get('cors.allowed_origins', ['*']);
        $allowedMethods = implode(', ', (array)Config::get('cors.allowed_methods', ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']));
        $allowedHeaders = implode(', ', (array)Config::get('cors.allowed_headers', ['Content-Type', 'Authorization', 'X-Requested-With']));
        $exposedHeaders = implode(', ', (array)Config::get('cors.exposed_headers', []));
        $supportsCredentials = (bool)Config::get('cors.supports_credentials', false);
        $maxAge = (int)Config::get('cors.max_age', 86400);

        $matchedOrigin = $this->resolveAllowedOrigin(is_string($origin) ? $origin : null, $allowedOrigins, $supportsCredentials);

        if ($request->method() === 'OPTIONS') {
            $headers = [
                'Access-Control-Allow-Methods' => $allowedMethods,
                'Access-Control-Allow-Headers' => $allowedHeaders,
                'Access-Control-Max-Age' => (string)$maxAge,
                'Vary' => 'Origin',
            ];
            if ($matchedOrigin !== null) {
                $headers['Access-Control-Allow-Origin'] = $matchedOrigin;
            }
            if ($supportsCredentials && $matchedOrigin !== null) {
                $headers['Access-Control-Allow-Credentials'] = 'true';
            }
            return Response::noContent(204, $headers);
        }

        $response = $next($request);

        if ($response instanceof Response && $matchedOrigin !== null) {
            $response->header('Access-Control-Allow-Origin', $matchedOrigin)
                ->header('Access-Control-Allow-Methods', $allowedMethods)
                ->header('Access-Control-Allow-Headers', $allowedHeaders)
                ->header('Vary', 'Origin');

            if ($exposedHeaders !== '') {
                $response->header('Access-Control-Expose-Headers', $exposedHeaders);
            }
            if ($supportsCredentials) {
                $response->header('Access-Control-Allow-Credentials', 'true');
            }
        }

        return $response;
    }

    private function resolveAllowedOrigin(?string $origin, array $allowedOrigins, bool $supportsCredentials): ?string {
        if (in_array('*', $allowedOrigins, true)) {
            if ($supportsCredentials && $origin !== null && $origin !== '') {
                return $origin;
            }
            return '*';
        }

        if ($origin !== null && in_array($origin, $allowedOrigins, true)) {
            return $origin;
        }

        return null;
    }
}
