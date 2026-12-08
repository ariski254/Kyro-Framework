<?php

declare(strict_types=1);

namespace Core;

use RuntimeException;

/**
 * Authenticated AES-256-GCM symmetric encryption keyed from APP_KEY.
 */
class Crypto {
    private const CIPHER = 'aes-256-gcm';

    public static function encrypt(mixed $value): string {
        $key = self::deriveKey();
        $iv = random_bytes(12);
        $tag = '';
        $plaintext = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($plaintext === false) {
            throw new RuntimeException('Failed to serialize value for encryption.');
        }

        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false || $tag === '') {
            throw new RuntimeException('Encryption failed.');
        }

        $envelope = json_encode([
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
            'val' => base64_encode($ciphertext),
        ]);

        return rtrim(strtr(base64_encode((string)$envelope), '+/', '-_'), '=');
    }

    public static function decrypt(string $payload): mixed {
        $key = self::deriveKey();
        $raw = base64_decode(strtr($payload, '-_', '+/'), true);
        if ($raw === false) {
            throw new RuntimeException('Invalid encrypted payload.');
        }

        $envelope = json_decode($raw, true);
        if (!is_array($envelope) || !isset($envelope['iv'], $envelope['tag'], $envelope['val'])) {
            throw new RuntimeException('Malformed encrypted envelope.');
        }

        $iv = base64_decode((string)$envelope['iv'], true);
        $tag = base64_decode((string)$envelope['tag'], true);
        $ciphertext = base64_decode((string)$envelope['val'], true);

        if ($iv === false || $tag === false || $ciphertext === false || strlen($iv) !== 12 || strlen($tag) !== 16) {
            throw new RuntimeException('Corrupted encrypted payload components.');
        }

        $plaintext = openssl_decrypt($ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($plaintext === false) {
            throw new RuntimeException('Decryption failed or MAC tag mismatch.');
        }

        $decoded = json_decode($plaintext, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $plaintext;
    }

    public static function deriveKey(): string {
        $appKey = (string)Config::get('app.key', '');
        if ($appKey === '') {
            throw new RuntimeException('APP_KEY is not configured.');
        }

        if (str_starts_with($appKey, 'base64:')) {
            $decoded = base64_decode(substr($appKey, 7), true);
            if ($decoded !== false && strlen($decoded) === 32) {
                return $decoded;
            }
        }

        return hash('sha256', $appKey, true);
    }
}
