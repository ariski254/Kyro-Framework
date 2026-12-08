<?php

declare(strict_types=1);

namespace Core;

/**
 * Single route definition with compiled regex matching, inline constraints, and serialization.
 */
class Route {
    protected array $methods;
    protected string $uri;
    protected mixed $action;
    protected array $middlewares = [];
    protected ?string $name = null;
    protected ?string $regex = null;
    protected array $parameterNames = [];
    protected array $wheres = [];
    protected bool $isStatic = true;
    protected string $firstSegment = '';

    public function __construct(array $methods, string $uri, mixed $action) {
        $this->methods = array_values(array_unique(array_map('strtoupper', $methods)));
        if (in_array('GET', $this->methods, true) && !in_array('HEAD', $this->methods, true)) {
            $this->methods[] = 'HEAD';
        }

        $trimmed = trim($uri, '/');
        $this->uri = $trimmed === '' ? '/' : '/' . $trimmed;
        $this->action = $action;
        $this->compileRegex();
    }

    public function name(string $name): self {
        $this->name = $name;
        Router::registerNamedRoute($name, $this);
        return $this;
    }

    public function middleware(string|array $middleware): self {
        if (is_array($middleware)) {
            $this->middlewares = array_merge($this->middlewares, $middleware);
        } else {
            $this->middlewares[] = $middleware;
        }
        return $this;
    }

    public function where(string|array $name, ?string $pattern = null): self {
        if (is_array($name)) {
            foreach ($name as $k => $v) {
                $this->wheres[$k] = $v;
            }
        } elseif ($pattern !== null) {
            $this->wheres[$name] = $pattern;
        }
        $this->compileRegex();
        return $this;
    }

    public function whereNumber(string $name): self {
        return $this->where($name, '\d+');
    }

    public function whereAlphaNumeric(string $name): self {
        return $this->where($name, '[a-zA-Z0-9_-]+');
    }

    public function whereUuid(string $name): self {
        return $this->where($name, '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');
    }

    public function getMethods(): array {
        return $this->methods;
    }

    public function getUri(): string {
        return $this->uri;
    }

    public function getAction(): mixed {
        return $this->action;
    }

    public function getMiddlewares(): array {
        return $this->middlewares;
    }

    public function getName(): ?string {
        return $this->name;
    }

    public function isStatic(): bool {
        return $this->isStatic;
    }

    public function getFirstSegment(): string {
        return $this->firstSegment;
    }

    public function getNormalizedUri(): string {
        if ($this->uri === '/') {
            return '/';
        }
        return preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_-]*)(?::[^}]+)?\}/', '{$1}', $this->uri) ?? $this->uri;
    }

    protected function compileRegex(): void {
        $this->parameterNames = [];
        $this->isStatic = !str_contains($this->uri, '{');

        $segments = explode('/', ltrim($this->uri, '/'));
        $first = $segments[0] ?? '';
        $this->firstSegment = ($first === '' || str_contains($first, '{')) ? '*' : $first;

        if ($this->isStatic) {
            $this->regex = '#^' . preg_quote($this->uri, '#') . '$#';
            return;
        }

        $pattern = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_-]*)(?::([^}]+))?\}/',
            function (array $matches): string {
                $param = $matches[1];
                $this->parameterNames[] = $param;
                $constraint = $this->wheres[$param] ?? ($matches[2] ?? '[^/]+');
                return '(?P<' . $param . '>' . $constraint . ')';
            },
            $this->uri
        );

        $this->regex = '#^' . $pattern . '$#';
    }

    public function matches(string $requestMethod, string $requestUri, array &$parameters = []): bool {
        if (!in_array($requestMethod, $this->methods, true) && !in_array('ANY', $this->methods, true)) {
            return false;
        }

        return $this->matchesPath($requestUri, $parameters);
    }

    public function matchesPath(string $requestUri, array &$parameters = []): bool {
        $trimmed = trim($requestUri, '/');
        $cleanUri = $trimmed === '' ? '/' : '/' . $trimmed;

        if ($this->isStatic) {
            $parameters = [];
            return $cleanUri === $this->uri;
        }

        if ($this->regex !== null && preg_match($this->regex, $cleanUri, $matches)) {
            $parameters = [];
            foreach ($this->parameterNames as $paramName) {
                if (isset($matches[$paramName])) {
                    $parameters[$paramName] = $matches[$paramName];
                }
            }
            return true;
        }

        return false;
    }

    public function toArray(): array {
        return [
            'methods' => $this->methods,
            'uri' => $this->uri,
            'action' => $this->action,
            'middlewares' => $this->middlewares,
            'name' => $this->name,
            'wheres' => $this->wheres,
            'regex' => $this->regex,
            'parameterNames' => $this->parameterNames,
            'isStatic' => $this->isStatic,
            'firstSegment' => $this->firstSegment,
        ];
    }

    public static function fromArray(array $data): self {
        $route = new self($data['methods'], $data['uri'], $data['action']);
        $route->middlewares = $data['middlewares'] ?? [];
        $route->name = $data['name'] ?? null;
        $route->wheres = $data['wheres'] ?? [];
        $route->regex = $data['regex'] ?? null;
        $route->parameterNames = $data['parameterNames'] ?? [];
        $route->isStatic = (bool)($data['isStatic'] ?? true);
        $route->firstSegment = (string)($data['firstSegment'] ?? '*');
        return $route;
    }
}
