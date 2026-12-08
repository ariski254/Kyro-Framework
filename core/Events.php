<?php

declare(strict_types=1);

namespace Core;

/**
 * Decoupled synchronous event dispatcher for domain hooks and listeners.
 */
class Events {
    /** @var array<string, list<callable>> */
    private static array $listeners = [];

    public static function listen(string $event, callable $listener): void {
        self::$listeners[$event][] = $listener;
    }

    public static function dispatch(string $event, mixed $payload = null): array {
        $responses = [];
        foreach (self::$listeners[$event] ?? [] as $listener) {
            $responses[] = $listener($payload);
        }
        return $responses;
    }

    public static function hasListeners(string $event): bool {
        return !empty(self::$listeners[$event]);
    }

    public static function forget(string $event): void {
        unset(self::$listeners[$event]);
    }

    public static function reset(): void {
        self::$listeners = [];
    }
}
