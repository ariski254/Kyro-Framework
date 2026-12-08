<?php

declare(strict_types=1);

namespace Core;

/**
 * Session manager supporting configurable cookie names, regeneration, flash aging, and an in-memory driver for tests/CLI.
 */
class Session {
    private static bool $started = false;
    private static bool $useArray = false;
    private static array $memory = [];
    private static string $sessionId = '';

    public static function useArrayDriver(bool $enabled = true): void {
        self::$useArray = $enabled;
        self::$memory = [];
        self::$started = false;
        self::$sessionId = $enabled ? bin2hex(random_bytes(16)) : '';
    }

    public static function start(): void {
        if (self::$useArray) {
            if (!self::$started) {
                self::$started = true;
                self::ageFlash();
            }
            return;
        }

        if (self::$started || session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;
            return;
        }

        if (!headers_sent()) {
            $cookieName = (string)Config::get('session.cookie', 'kyro_session');
            if ($cookieName !== '') {
                session_name($cookieName);
            }

            $lifetime = (int)Config::get('session.lifetime', 120) * 60;
            session_set_cookie_params([
                'lifetime' => $lifetime,
                'path' => (string)Config::get('session.path', '/'),
                'domain' => (string)(Config::get('session.domain', '') ?? ''),
                'secure' => (bool)Config::get('session.secure', false),
                'httponly' => (bool)Config::get('session.http_only', true),
                'samesite' => ucfirst(strtolower((string)Config::get('session.same_site', 'Lax'))),
            ]);
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }

        self::$started = true;
        self::ageFlash();
    }

    public static function id(): string {
        self::start();
        return self::$useArray ? self::$sessionId : (string)session_id();
    }

    public static function regenerate(bool $deleteOld = true): bool {
        self::start();
        if (self::$useArray) {
            self::$sessionId = bin2hex(random_bytes(16));
            return true;
        }
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            return session_regenerate_id($deleteOld);
        }
        return false;
    }

    public static function set(string $key, mixed $value): void {
        self::start();
        if (self::$useArray) {
            self::$memory[$key] = $value;
            return;
        }
        $_SESSION[$key] = $value;
    }

    public static function get(string $key, mixed $default = null): mixed {
        self::start();
        $store = self::$useArray ? self::$memory : $_SESSION;
        if (array_key_exists($key, $store)) {
            return $store[$key];
        }
        return self::getFlash($key, $default);
    }

    public static function pull(string $key, mixed $default = null): mixed {
        $val = self::get($key, $default);
        self::remove($key);
        return $val;
    }

    public static function has(string $key): bool {
        self::start();
        $store = self::$useArray ? self::$memory : $_SESSION;
        return array_key_exists($key, $store) || isset($store['_flash']['old'][$key]);
    }

    public static function remove(string $key): void {
        self::start();
        if (self::$useArray) {
            unset(self::$memory[$key], self::$memory['_flash']['old'][$key], self::$memory['_flash']['new'][$key]);
            return;
        }
        unset($_SESSION[$key], $_SESSION['_flash']['old'][$key], $_SESSION['_flash']['new'][$key]);
    }

    public static function all(): array {
        self::start();
        return self::$useArray ? self::$memory : $_SESSION;
    }

    public static function flash(string $key, mixed $value): void {
        self::start();
        if (self::$useArray) {
            self::$memory['_flash']['new'][$key] = $value;
            return;
        }
        $_SESSION['_flash']['new'][$key] = $value;
    }

    public static function getFlash(string $key, mixed $default = null): mixed {
        self::start();
        $store = self::$useArray ? self::$memory : $_SESSION;
        return $store['_flash']['old'][$key] ?? $store['_flash']['new'][$key] ?? $default;
    }

    public static function reflash(): void {
        self::start();
        if (self::$useArray) {
            if (!empty(self::$memory['_flash']['old'])) {
                self::$memory['_flash']['new'] = array_merge(self::$memory['_flash']['old'], self::$memory['_flash']['new'] ?? []);
            }
            return;
        }
        if (!empty($_SESSION['_flash']['old'])) {
            $_SESSION['_flash']['new'] = array_merge($_SESSION['_flash']['old'], $_SESSION['_flash']['new'] ?? []);
        }
    }

    private static function ageFlash(): void {
        if (self::$useArray) {
            unset(self::$memory['_flash']['old']);
            if (isset(self::$memory['_flash']['new'])) {
                self::$memory['_flash']['old'] = self::$memory['_flash']['new'];
                unset(self::$memory['_flash']['new']);
            }
            return;
        }

        if (isset($_SESSION['_flash']['old'])) {
            unset($_SESSION['_flash']['old']);
        }
        if (isset($_SESSION['_flash']['new'])) {
            $_SESSION['_flash']['old'] = $_SESSION['_flash']['new'];
            unset($_SESSION['_flash']['new']);
        }
    }

    public static function destroy(): void {
        if (self::$useArray) {
            self::$memory = [];
            self::$started = false;
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_unset();
            @session_destroy();
            self::$started = false;
        }
    }
}
