<?php

declare(strict_types=1);

namespace App\Middlewares;

use Closure;
use Core\Auth;
use Core\Middleware;
use Core\Request;
use Core\Response;

/**
 * Enforces RBAC role membership on authenticated routes (usage: role:admin,auditor).
 */
class RoleMiddleware implements Middleware {
    public function handle(Request $request, Closure $next, string ...$roles) {
        $user = Auth::resolveFromRequest($request);
        if ($user === null) {
            return $request->wantsJson()
                ? Response::json(['error' => 'Unauthenticated.'], 401)
                : Response::redirect('/login', 302);
        }

        if (!empty($roles) && !Auth::hasRole(...$roles)) {
            if ($request->wantsJson()) {
                return Response::json(['error' => 'Forbidden: insufficient role permissions.'], 403);
            }
            return Response::make('<h1>403 Forbidden</h1>', 403, ['Content-Type' => 'text/html; charset=UTF-8']);
        }

        return $next($request);
    }
}
