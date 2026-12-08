<?php

declare(strict_types=1);

namespace Core;

use Closure;
use ReflectionClass;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use RuntimeException;

/**
 * Lightweight PSR-11-style DI container with cached reflection metadata.
 */
class Container {
    /** @var array<string, array{concrete: mixed, shared: bool}> */
    protected array $bindings = [];

    /** @var array<string, mixed> */
    protected array $instances = [];

    /** @var array<string, string> */
    protected array $aliases = [];

    /** @var array<string, bool> */
    private array $buildStack = [];

    /** @var array<string, list<array{name: string, type: ?string, builtin: bool, hasDefault: bool, default: mixed, nullable: bool}>> */
    private static array $constructorMeta = [];

    public function bind(string $abstract, mixed $concrete = null, bool $shared = false): void {
        unset($this->instances[$abstract]);
        $this->bindings[$abstract] = [
            'concrete' => $concrete ?? $abstract,
            'shared' => $shared,
        ];
    }

    public function singleton(string $abstract, mixed $concrete = null): void {
        $this->bind($abstract, $concrete, true);
    }

    public function instance(string $abstract, mixed $instance): mixed {
        unset($this->aliases[$abstract]);
        $this->instances[$abstract] = $instance;
        return $instance;
    }

    public function alias(string $abstract, string $alias): void {
        $this->aliases[$alias] = $abstract;
    }

    public function bound(string $abstract): bool {
        $abstract = $this->resolveAlias($abstract);
        return isset($this->bindings[$abstract]) || isset($this->instances[$abstract]);
    }

    public function has(string $id): bool {
        return $this->bound($id) || class_exists($id);
    }

    public function get(string $id): mixed {
        return $this->make($id);
    }

    public function make(string $abstract, array $parameters = []): mixed {
        $abstract = $this->resolveAlias($abstract);

        if (isset($this->instances[$abstract]) && empty($parameters)) {
            return $this->instances[$abstract];
        }

        $concrete = $this->bindings[$abstract]['concrete'] ?? $abstract;
        $shared = $this->bindings[$abstract]['shared'] ?? false;

        if ($concrete instanceof Closure) {
            $object = $this->guardCircular($abstract, fn () => $concrete($this, $parameters));
        } elseif ($concrete === $abstract) {
            $object = $this->build($concrete, $parameters);
        } else {
            $object = $this->make((string)$concrete, $parameters);
        }

        if ($shared && empty($parameters)) {
            $this->instances[$abstract] = $object;
        }

        return $object;
    }

    public function call(callable|array $callable, array $parameters = []): mixed {
        if (is_array($callable)) {
            [$target, $method] = $callable;
            $instance = is_object($target) ? $target : $this->make((string)$target);
            $ref = new ReflectionMethod($instance, $method);
            $args = $this->resolveCallableParameters($ref->getParameters(), $parameters);
            return $ref->invokeArgs($instance, $args);
        }

        if ($callable instanceof Closure || is_string($callable)) {
            $ref = new ReflectionFunction($callable);
            $args = $this->resolveCallableParameters($ref->getParameters(), $parameters);
            return $ref->invokeArgs($args);
        }

        return $callable(...array_values($parameters));
    }

    public function flush(): void {
        $this->bindings = [];
        $this->instances = [];
        $this->aliases = [];
        $this->buildStack = [];
    }

    protected function resolveAlias(string $abstract): string {
        while (isset($this->aliases[$abstract])) {
            $abstract = $this->aliases[$abstract];
        }
        return $abstract;
    }

    protected function build(string $concrete, array $parameters = []): mixed {
        if (!class_exists($concrete)) {
            throw new RuntimeException("Target class [{$concrete}] does not exist.");
        }

        return $this->guardCircular($concrete, function () use ($concrete, $parameters) {
            $meta = self::$constructorMeta[$concrete] ?? null;

            if ($meta === null) {
                $ref = new ReflectionClass($concrete);
                if (!$ref->isInstantiable()) {
                    throw new RuntimeException("Class [{$concrete}] is not instantiable.");
                }
                $ctor = $ref->getConstructor();
                $meta = [];
                if ($ctor !== null) {
                    foreach ($ctor->getParameters() as $param) {
                        $type = $param->getType();
                        $typeName = ($type instanceof ReflectionNamedType) ? $type->getName() : null;
                        $builtin = ($type instanceof ReflectionNamedType) ? $type->isBuiltin() : true;
                        $hasDefault = $param->isDefaultValueAvailable();
                        $meta[] = [
                            'name' => $param->getName(),
                            'type' => $typeName,
                            'builtin' => $builtin,
                            'hasDefault' => $hasDefault,
                            'default' => $hasDefault ? $param->getDefaultValue() : null,
                            'nullable' => $param->allowsNull(),
                        ];
                    }
                }
                self::$constructorMeta[$concrete] = $meta;
            }

            if (empty($meta)) {
                return new $concrete();
            }

            $args = [];
            foreach ($meta as $param) {
                if (array_key_exists($param['name'], $parameters)) {
                    $args[] = $parameters[$param['name']];
                    continue;
                }
                if ($param['type'] !== null && !$param['builtin']) {
                    $args[] = $this->make($param['type']);
                    continue;
                }
                if ($param['hasDefault']) {
                    $args[] = $param['default'];
                    continue;
                }
                if ($param['nullable']) {
                    $args[] = null;
                    continue;
                }
                throw new RuntimeException("Cannot resolve dependency [\${$param['name']}] in [{$concrete}].");
            }

            return new $concrete(...$args);
        });
    }

    /**
     * @param ReflectionParameter[] $reflectionParams
     */
    private function resolveCallableParameters(array $reflectionParams, array $provided): array {
        $args = [];
        $positional = [];
        foreach ($provided as $k => $v) {
            if (is_int($k)) {
                $positional[] = $v;
            }
        }
        $posIdx = 0;

        foreach ($reflectionParams as $param) {
            $name = $param->getName();
            if (array_key_exists($name, $provided)) {
                $args[] = $provided[$name];
                continue;
            }

            $type = $param->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $typeName = $type->getName();
                if ($this->has($typeName)) {
                    $args[] = $this->make($typeName);
                    continue;
                }
            }

            if ($posIdx < count($positional)) {
                $args[] = $positional[$posIdx++];
                continue;
            }

            if ($param->isDefaultValueAvailable()) {
                $args[] = $param->getDefaultValue();
                continue;
            }

            if ($param->allowsNull()) {
                $args[] = null;
                continue;
            }

            throw new RuntimeException("Missing required parameter [\${$name}].");
        }

        return $args;
    }

    private function guardCircular(string $key, callable $factory): mixed {
        if (isset($this->buildStack[$key])) {
            $chain = implode(' -> ', array_keys($this->buildStack)) . ' -> ' . $key;
            throw new RuntimeException("Circular dependency detected: {$chain}");
        }

        $this->buildStack[$key] = true;
        try {
            return $factory();
        } finally {
            unset($this->buildStack[$key]);
        }
    }
}
