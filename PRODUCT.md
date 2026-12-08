# Kyro PHP Framework

Kyro is a zero-dependency, lightweight, enterprise-ready PHP 8.2+ MVC framework designed for speed, security, and maintainability.

## Target Audience
Backend and platform engineers building web applications, REST APIs, and internal enterprise services in PHP without heavy external runtime bloat.

## Core Surfaces
- **Runtime Diagnostics & Welcome (`app/Views/home.php`)**: Confirms boot readiness, PHP/OPcache status, database connectivity, active route count, live `/api/health` readiness probe, and copyable `php kyro` CLI commands.
- **Error & Debug Surfaces (`app/Views/errors/404.php`, `core/ExceptionHandler.php`, `core/Middlewares/CsrfMiddleware.php`)**: Clear, accessible error recovery for end users in production and source-context stack inspection for engineers in debug mode.
