<?php

declare(strict_types=1);

namespace Core\Database;

use Closure;
use Core\Database;

/**
 * Cross-driver DDL facade for creating, inspecting, and dropping database tables.
 */
class Schema {
    public static function create(string $table, Closure $callback, ?string $connection = null): void {
        $driver = Database::driver($connection);
        $blueprint = new Blueprint($table, $driver);
        $callback($blueprint);

        foreach ($blueprint->toSqlStatements() as $sql) {
            Database::statement($sql, [], $connection);
        }
    }

    public static function dropIfExists(string $table, ?string $connection = null): void {
        $driver = Database::driver($connection);
        $qTable = Database::quoteIdentifier($table, $driver);
        Database::statement("DROP TABLE IF EXISTS {$qTable}", [], $connection);
    }

    public static function hasTable(string $table, ?string $connection = null): bool {
        $driver = Database::driver($connection);
        if ($driver === 'sqlite') {
            $rows = Database::raw("SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?", [$table], $connection);
            return !empty($rows);
        }
        if ($driver === 'pgsql') {
            $rows = Database::raw("SELECT tablename FROM pg_tables WHERE schemaname = 'public' AND tablename = ?", [$table], $connection);
            return !empty($rows);
        }
        $rows = Database::raw('SHOW TABLES LIKE ?', [$table], $connection);
        return !empty($rows);
    }
}
