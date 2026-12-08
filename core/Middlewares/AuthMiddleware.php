<?php

declare(strict_types=1);

namespace Core\Middlewares;

use Closure;
use Core\Auth;
use Core\Middleware;
use Core\Request;
use Core\Response;

/**
 * Requires a valid authenticated session or Bearer JWT token.
 */
class AuthMiddleware implements Middleware {
    public function handle(Request $request, Closure $next) {
        $user = Auth::resolveFromRequest($request);
        if ($user === null) {
            if ($request->wantsJson()) {
                return Response::json(['error' => 'Unauthenticated.'], 401);
            }
            return Response::redirect('/login', 302);
        }

        $request->setAttribute('auth_user', $user);
        return $next($request);
    }
}
