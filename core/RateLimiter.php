<?php

declare(strict_types=1);

namespace Core;

/**
 * Fixed-window rate limiter backed by Cache for IP/user/route throttling.
 */
class RateLimiter {
    public static function attempt(string $key, int $maxAttempts, int $decaySeconds): bool {
        $entry = Cache::get(self::cacheKey($key));
        $now = time();

        if (!is_array($entry) || (int)$entry['resetAt'] <= $now) {
            $entry = ['hits' => 1, 'resetAt' => $now + $decaySeconds];
            Cache::set(self::cacheKey($key), $entry, $decaySeconds);
            return true;
        }

        if ((int)$entry['hits'] >= $maxAttempts) {
            return false;
        }

        $entry['hits']++;
        $remainingTtl = max(1, (int)$entry['resetAt'] - $now);
        Cache::set(self::cacheKey($key), $entry, $remainingTtl);
        return true;
    }

    public static function remaining(string $key, int $maxAttempts): int {
        $entry = Cache::get(self::cacheKey($key));
        if (!is_array($entry) || (int)$entry['resetAt'] <= time()) {
            return $maxAttempts;
        }
        return max(0, $maxAttempts - (int)$entry['hits']);
    }

    public static function retryAfter(string $key): int {
        $entry = Cache::get(self::cacheKey($key));
        if (!is_array($entry)) {
            return 0;
        }
        return max(0, (int)$entry['resetAt'] - time());
    }

    public static function clear(string $key): void {
        Cache::delete(self::cacheKey($key));
    }

    private static function cacheKey(string $key): string {
        return 'ratelimit:' . sha1($key);
    }
}
