<?php

declare(strict_types=1);

namespace Core;

use App\Models\User;

/**
 * Unified session and stateless JWT authentication guard.
 */
class Auth {
    private static ?array $statelessUser = null;

    public static function login(Model|array $user): void {
        Session::regenerate(true);
        Csrf::rotate();
        $data = $user instanceof Model ? $user->toArray() : $user;
        unset($data['password']);
        Session::set('_auth_user', $data);
        self::$statelessUser = null;
    }

    public static function logout(): void {
        self::$statelessUser = null;
        Session::remove('_auth_user');
    }

    public static function check(): bool {
        return self::user() !== null;
    }

    public static function user(): ?array {
        if (self::$statelessUser !== null) {
            return self::$statelessUser;
        }
        $sessionUser = Session::get('_auth_user');
        return is_array($sessionUser) ? $sessionUser : null;
    }

    public static function id(): int|string|null {
        $user = self::user();
        return $user['id'] ?? $user['sub'] ?? null;
    }

    public static function hasRole(string ...$roles): bool {
        $user = self::user();
        if ($user === null) {
            return false;
        }
        $userRole = $user['role'] ?? null;
        if ($userRole === null) {
            return false;
        }
        return in_array((string)$userRole, $roles, true);
    }

    public static function attempt(string $email, string $password): bool {
        $user = User::where('email', '=', $email)->first();
        if (!$user) {
            return false;
        }

        $hash = (string)($user->password ?? '');
        if ($hash === '' || !Hash::check($password, $hash)) {
            return false;
        }

        if (Hash::needsRehash($hash)) {
            $user->password = Hash::make($password);
            $user->save();
        }

        self::login($user);
        return true;
    }

    public static function issueToken(Model|array $user, int $ttlSeconds = 3600): string {
        $data = $user instanceof Model ? $user->toArray() : $user;
        $claims = [
            'sub' => $data['id'] ?? $data['sub'] ?? null,
            'email' => $data['email'] ?? null,
            'role' => $data['role'] ?? 'member',
        ];
        return Jwt::encode($claims, $ttlSeconds);
    }

    public static function authenticateToken(string $token): ?array {
        try {
            $claims = Jwt::decode($token);
            self::$statelessUser = $claims;
            return $claims;
        } catch (\Throwable) {
            self::$statelessUser = null;
            return null;
        }
    }

    public static function resolveFromRequest(Request $request): ?array {
        $bearer = $request->bearerToken();
        if ($bearer !== null) {
            return self::authenticateToken($bearer);
        }
        return self::user();
    }
}
