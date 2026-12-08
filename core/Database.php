<?php

declare(strict_types=1);

namespace Core;

use Closure;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

/**
 * Multi-driver PDO connection manager with savepoint transactions, identifier quoting, and query logging.
 */
class Database {
    /** @var array<string, PDO> */
    private static array $connections = [];

    /** @var array<string, int> */
    private static array $transactionDepth = [];

    private static bool $queryLogEnabled = false;

    /** @var array<int, array{sql: string, bindings: array, time_ms: float}> */
    private static array $queryLog = [];

    public static function connect(?string $name = null): PDO {
        $default = (string)Config::get('database.default', 'mysql');
        $name = $name ?? $default;

        if (isset(self::$connections[$name])) {
            return self::$connections[$name];
        }

        $config = Config::get("database.connections.{$name}");
        if (!is_array($config)) {
            throw new \RuntimeException("Koneksi database [{$name}] belum dikonfigurasi.");
        }

        $driver = (string)($config['driver'] ?? 'mysql');

        try {
            if ($driver === 'sqlite') {
                $dbPath = (string)$config['database'];
                if ($dbPath !== ':memory:' && !is_file($dbPath)) {
                    $dir = dirname($dbPath);
                    if (!is_dir($dir)) {
                        mkdir($dir, 0755, true);
                    }
                    touch($dbPath);
                }
                $pdo = new PDO("sqlite:{$dbPath}");
            } elseif ($driver === 'pgsql') {
                $host = $config['host'];
                $port = $config['port'] ?? 5432;
                $db = $config['database'];
                $dsn = "pgsql:host={$host};port={$port};dbname={$db}";
                $pdo = new PDO($dsn, (string)$config['username'], (string)$config['password'], $config['options'] ?? []);
            } else {
                $host = $config['host'];
                $port = $config['port'] ?? 3306;
                $db = $config['database'];
                $charset = $config['charset'] ?? 'utf8mb4';
                $dsn = "mysql:host={$host};port={$port};dbname={$db};charset={$charset}";
                $pdo = new PDO($dsn, (string)$config['username'], (string)$config['password'], $config['options'] ?? [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
            }

            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

            self::$connections[$name] = $pdo;
            self::$transactionDepth[$name] = 0;
            return $pdo;
        } catch (PDOException $e) {
            throw new \RuntimeException("Gagal menghubungkan ke database [{$name}]: " . $e->getMessage(), 0, $e);
        }
    }

    public static function driver(?string $name = null): string {
        $name = $name ?? (string)Config::get('database.default', 'mysql');
        return (string)Config::get("database.connections.{$name}.driver", 'mysql');
    }

    public static function pdo(?string $name = null): PDO {
        return self::connect($name);
    }

    public static function disconnect(?string $name = null): void {
        if ($name === null) {
            self::$connections = [];
            self::$transactionDepth = [];
            return;
        }
        unset(self::$connections[$name], self::$transactionDepth[$name]);
    }

    public static function reconnect(?string $name = null): PDO {
        self::disconnect($name);
        return self::connect($name);
    }

    public static function ping(?string $name = null): bool {
        try {
            $pdo = self::connect($name);
            $pdo->query('SELECT 1');
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function raw(string $query, array $params = [], ?string $name = null): array {
        $start = hrtime(true);
        $stmt = self::connect($name)->prepare($query);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        self::recordQuery($query, $params, $start);
        return $rows;
    }

    public static function statement(string $query, array $params = [], ?string $name = null): bool {
        $start = hrtime(true);
        $stmt = self::connect($name)->prepare($query);
        $ok = $stmt->execute($params);
        self::recordQuery($query, $params, $start);
        return $ok;
    }

    public static function executePrepared(string $query, array $params = [], ?string $name = null): \PDOStatement {
        $start = hrtime(true);
        $stmt = self::connect($name)->prepare($query);
        $stmt->execute($params);
        self::recordQuery($query, $params, $start);
        return $stmt;
    }

    public static function lastInsertId(?string $name = null): string {
        return (string)self::connect($name)->lastInsertId();
    }

    public static function beginTransaction(?string $name = null): bool {
        $name = $name ?? (string)Config::get('database.default', 'mysql');
        $pdo = self::connect($name);
        $depth = self::$transactionDepth[$name] ?? 0;

        if ($depth === 0) {
            $ok = $pdo->beginTransaction();
        } else {
            $sp = 'kyro_sp_' . $depth;
            $ok = $pdo->exec("SAVEPOINT {$sp}") !== false;
        }

        self::$transactionDepth[$name] = $depth + 1;
        return $ok;
    }

    public static function commit(?string $name = null): bool {
        $name = $name ?? (string)Config::get('database.default', 'mysql');
        $pdo = self::connect($name);
        $depth = self::$transactionDepth[$name] ?? 0;

        if ($depth <= 0) {
            return false;
        }

        $depth--;
        self::$transactionDepth[$name] = $depth;

        if ($depth === 0) {
            return $pdo->commit();
        }

        $sp = 'kyro_sp_' . $depth;
        return $pdo->exec("RELEASE SAVEPOINT {$sp}") !== false;
    }

    public static function rollBack(?string $name = null): bool {
        $name = $name ?? (string)Config::get('database.default', 'mysql');
        $pdo = self::connect($name);
        $depth = self::$transactionDepth[$name] ?? 0;

        if ($depth <= 0) {
            return false;
        }

        $depth--;
        self::$transactionDepth[$name] = $depth;

        if ($depth === 0) {
            return $pdo->rollBack();
        }

        $sp = 'kyro_sp_' . $depth;
        return $pdo->exec("ROLLBACK TO SAVEPOINT {$sp}") !== false;
    }

    public static function transaction(Closure $callback, ?string $name = null): mixed {
        self::beginTransaction($name);
        try {
            $result = $callback();
            self::commit($name);
            return $result;
        } catch (Throwable $e) {
            self::rollBack($name);
            throw $e;
        }
    }

    public static function enableQueryLog(): void {
        self::$queryLogEnabled = true;
    }

    public static function disableQueryLog(): void {
        self::$queryLogEnabled = false;
    }

    public static function getQueryLog(): array {
        return self::$queryLog;
    }

    public static function flushQueryLog(): void {
        self::$queryLog = [];
    }

    public static function recordQuery(string $sql, array $bindings, int $startNs): void {
        if (!self::$queryLogEnabled) {
            return;
        }
        self::$queryLog[] = [
            'sql' => $sql,
            'bindings' => $bindings,
            'time_ms' => round((hrtime(true) - $startNs) / 1_000_000, 3),
        ];
    }

    public static function quoteIdentifier(string $identifier, ?string $driver = null): string {
        $trimmed = trim($identifier);
        if ($trimmed === '*') {
            return '*';
        }

        $driver = $driver ?? self::driver();
        $q = $driver === 'mysql' ? '`' : '"';

        if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*|\.\*)?)(?:\s+as\s+([a-zA-Z_][a-zA-Z0-9_]*))?$/i', $trimmed, $m) !== 1) {
            throw new InvalidArgumentException("Invalid SQL identifier: [{$identifier}].");
        }

        $parts = explode('.', $m[1]);
        $quotedParts = array_map(
            fn (string $p): string => $p === '*' ? '*' : "{$q}{$p}{$q}",
            $parts
        );
        $result = implode('.', $quotedParts);

        if (isset($m[2]) && $m[2] !== '') {
            $result .= " AS {$q}{$m[2]}{$q}";
        }

        return $result;
    }

    public static function createDatabaseIfNotExists(?string $name = null): bool {
        $default = (string)Config::get('database.default', 'mysql');
        $name = $name ?? $default;

        $config = Config::get("database.connections.{$name}");
        if (!is_array($config) || ($config['driver'] ?? 'mysql') !== 'mysql') {
            return false;
        }

        $db = (string)$config['database'];
        if (preg_match('/^[a-zA-Z0-9_]+$/', $db) !== 1) {
            throw new InvalidArgumentException("Unsafe database name [{$db}].");
        }

        $host = $config['host'];
        $port = $config['port'] ?? 3306;
        $user = (string)$config['username'];
        $pass = (string)$config['password'];

        $pdo = new PDO("mysql:host={$host};port={$port}", $user, $pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        return true;
    }
}
