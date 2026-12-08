<?php

declare(strict_types=1);

namespace Core;

/**
 * Synchronizer CSRF token generator and constant-time validator.
 */
class Csrf {
    public static function token(): string {
        Session::start();
        if (!Session::has('_csrf_token')) {
            Session::set('_csrf_token', bin2hex(random_bytes(32)));
        }
        return (string)Session::get('_csrf_token');
    }

    public static function rotate(): string {
        Session::start();
        $token = bin2hex(random_bytes(32));
        Session::set('_csrf_token', $token);
        return $token;
    }

    public static function field(): string {
        $token = self::token();
        return '<input type="hidden" name="_csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
    }

    public static function validate(?string $token): bool {
        if ($token === null || $token === '') {
            return false;
        }
        $sessionToken = Session::get('_csrf_token');
        if (!is_string($sessionToken) || $sessionToken === '') {
            return false;
        }
        return hash_equals($sessionToken, $token);
    }
}
