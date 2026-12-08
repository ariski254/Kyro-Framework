<?php

declare(strict_types=1);

namespace Core;

use RuntimeException;

/**
 * Zero-dependency HMAC-SHA256 JWT encoder and verifier.
 */
class Jwt {
    public static function encode(array $payload, ?int $ttlSeconds = 3600, ?string $secret = null): string {
        $key = $secret ?? Crypto::deriveKey();
        $now = time();

        $claims = array_merge([
            'iat' => $now,
        ], $payload);

        if ($ttlSeconds !== null && !isset($claims['exp'])) {
            $claims['exp'] = $now + $ttlSeconds;
        }

        $headerB64 = self::base64UrlEncode((string)json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payloadB64 = self::base64UrlEncode((string)json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $signature = hash_hmac('sha256', "{$headerB64}.{$payloadB64}", $key, true);

        return "{$headerB64}.{$payloadB64}." . self::base64UrlEncode($signature);
    }

    public static function decode(string $token, ?string $secret = null): array {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('Malformed JWT token.');
        }

        [$headerB64, $payloadB64, $sigB64] = $parts;
        $header = json_decode(self::base64UrlDecode($headerB64), true);
        if (!is_array($header) || ($header['alg'] ?? '') !== 'HS256') {
            throw new RuntimeException('Unsupported JWT algorithm.');
        }

        $key = $secret ?? Crypto::deriveKey();
        $expectedSig = hash_hmac('sha256', "{$headerB64}.{$payloadB64}", $key, true);
        $actualSig = self::base64UrlDecode($sigB64);

        if (!hash_equals($expectedSig, $actualSig)) {
            throw new RuntimeException('Signature verification failed.');
        }

        $claims = json_decode(self::base64UrlDecode($payloadB64), true);
        if (!is_array($claims)) {
            throw new RuntimeException('Invalid JWT claims.');
        }

        $now = time();
        if (isset($claims['nbf']) && $now < (int)$claims['nbf']) {
            throw new RuntimeException('Token not yet valid.');
        }
        if (isset($claims['exp']) && $now >= (int)$claims['exp']) {
            throw new RuntimeException('Token has expired.');
        }

        return $claims;
    }

    private static function base64UrlEncode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): string {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        if ($decoded === false) {
            throw new RuntimeException('Invalid base64url segment in JWT.');
        }
        return $decoded;
    }
}
