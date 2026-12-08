<?php

declare(strict_types=1);

namespace Core;

/**
 * Adaptive password hasher favoring Argon2id when available and Bcrypt otherwise.
 */
class Hash {
    public static function make(string $value): string {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($value, PASSWORD_ARGON2ID, [
                'memory_cost' => 65536,
                'time_cost' => 3,
                'threads' => 1,
            ]);
        }

        return password_hash($value, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function check(string $value, string $hashedValue): bool {
        return password_verify($value, $hashedValue);
    }

    public static function needsRehash(string $hashedValue): bool {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_needs_rehash($hashedValue, PASSWORD_ARGON2ID, [
                'memory_cost' => 65536,
                'time_cost' => 3,
                'threads' => 1,
            ]);
        }

        return password_needs_rehash($hashedValue, PASSWORD_BCRYPT, ['cost' => 12]);
    }
}
