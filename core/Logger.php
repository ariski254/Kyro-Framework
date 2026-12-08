<?php

declare(strict_types=1);

namespace Core;

/**
 * PSR-3-style structured logger with automatic secret redaction and daily/JSON/stderr channels.
 */
class Logger {
    private const LEVELS = [
        'debug' => 100,
        'info' => 200,
        'notice' => 250,
        'warning' => 300,
        'error' => 400,
        'critical' => 500,
        'alert' => 550,
        'emergency' => 600,
    ];

    private static array $sharedContext = [];

    public static function setSharedContext(array $context): void {
        self::$sharedContext = $context;
    }

    public static function reset(): void {
        self::$sharedContext = [];
    }

    public static function debug(string $message, array $context = []): void { self::log('debug', $message, $context); }
    public static function info(string $message, array $context = []): void { self::log('info', $message, $context); }
    public static function notice(string $message, array $context = []): void { self::log('notice', $message, $context); }
    public static function warning(string $message, array $context = []): void { self::log('warning', $message, $context); }
    public static function error(string $message, array $context = []): void { self::log('error', $message, $context); }
    public static function critical(string $message, array $context = []): void { self::log('critical', $message, $context); }
    public static function alert(string $message, array $context = []): void { self::log('alert', $message, $context); }
    public static function emergency(string $message, array $context = []): void { self::log('emergency', $message, $context); }

    public static function log(string $level, string $message, array $context = []): void {
        $level = strtolower($level);
        $minLevel = strtolower((string)Config::get('logging.level', 'info'));

        if ((self::LEVELS[$level] ?? 200) < (self::LEVELS[$minLevel] ?? 200)) {
            return;
        }

        $channel = (string)Config::get('logging.channel', 'daily');
        $redactKeys = array_map('strtolower', (array)Config::get('logging.redact_keys', [
            'password', 'password_confirmation', 'token', 'secret', 'api_key', 'authorization',
        ]));

        $merged = array_merge(self::$sharedContext, $context);
        $sanitized = self::redact($merged, $redactKeys);

        $record = [
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'level' => strtoupper($level),
            'message' => $message,
            'context' => $sanitized,
        ];

        $line = ($channel === 'json' || $channel === 'stderr')
            ? (string)json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : sprintf(
                '[%s] %s: %s %s',
                $record['timestamp'],
                $record['level'],
                $message,
                empty($sanitized) ? '' : (string)json_encode($sanitized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            );

        if ($channel === 'stderr') {
            @fwrite(STDERR, $line . "\n");
            return;
        }

        $logDir = (string)Config::get('logging.path', dirname(__DIR__) . '/storage/logs');
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        $fileName = $channel === 'single'
            ? 'kyro.log'
            : 'kyro-' . date('Y-m-d') . '.log';

        @file_put_contents($logDir . '/' . $fileName, $line . "\n", FILE_APPEND | LOCK_EX);
    }

    private static function redact(array $data, array $redactKeys): array {
        $out = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && in_array(strtolower($k), $redactKeys, true)) {
                $out[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $out[$k] = self::redact($v, $redactKeys);
            } else {
                $out[$k] = $v;
            }
        }
        return $out;
    }
}
