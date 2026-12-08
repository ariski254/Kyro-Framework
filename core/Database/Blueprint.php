<?php

declare(strict_types=1);

namespace Core\Database;

use Core\Database;
use InvalidArgumentException;

/**
 * Cross-driver table column and constraint definition builder for Schema migrations.
 */
class Blueprint {
    private string $table;
    private string $driver;
    private array $columns = [];
    private array $indexes = [];
    private ?int $lastColIndex = null;

    public function __construct(string $table, ?string $driver = null) {
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $table) !== 1) {
            throw new InvalidArgumentException("Invalid table name [{$table}].");
        }
        $this->table = $table;
        $this->driver = $driver ?? Database::driver();
    }

    public function id(string $name = 'id'): self {
        return $this->addColumn($name, 'id');
    }

    public function string(string $name, int $length = 255): self {
        return $this->addColumn($name, 'string', ['length' => $length]);
    }

    public function text(string $name): self {
        return $this->addColumn($name, 'text');
    }

    public function integer(string $name): self {
        return $this->addColumn($name, 'integer');
    }

    public function bigInteger(string $name): self {
        return $this->addColumn($name, 'bigInteger');
    }

    public function decimal(string $name, int $precision = 12, int $scale = 2): self {
        return $this->addColumn($name, 'decimal', ['precision' => $precision, 'scale' => $scale]);
    }

    public function boolean(string $name): self {
        return $this->addColumn($name, 'boolean');
    }

    public function json(string $name): self {
        return $this->addColumn($name, 'json');
    }

    public function timestamp(string $name): self {
        return $this->addColumn($name, 'timestamp');
    }

    public function timestamps(): void {
        $this->timestamp('created_at')->nullable();
        $this->timestamp('updated_at')->nullable();
    }

    public function softDeletes(string $column = 'deleted_at'): void {
        $this->timestamp($column)->nullable();
    }

    public function foreignId(string $name): self {
        return $this->addColumn($name, 'bigInteger', ['foreign' => true]);
    }

    public function constrained(?string $table = null, string $column = 'id'): self {
        if ($this->lastColIndex !== null) {
            $colName = $this->columns[$this->lastColIndex]['name'];
            $targetTable = $table ?? (preg_replace('/_id$/', '', $colName) . 's');
            $this->columns[$this->lastColIndex]['references'] = [
                'table' => $targetTable,
                'column' => $column,
            ];
        }
        return $this;
    }

    public function nullable(bool $value = true): self {
        if ($this->lastColIndex !== null) {
            $this->columns[$this->lastColIndex]['nullable'] = $value;
        }
        return $this;
    }

    public function default(mixed $value): self {
        if ($this->lastColIndex !== null) {
            $this->columns[$this->lastColIndex]['hasDefault'] = true;
            $this->columns[$this->lastColIndex]['default'] = $value;
        }
        return $this;
    }

    public function unique(): self {
        if ($this->lastColIndex !== null) {
            $this->columns[$this->lastColIndex]['unique'] = true;
        }
        return $this;
    }

    public function index(string|array $columns): self {
        $cols = is_array($columns) ? $columns : [$columns];
        $this->indexes[] = ['type' => 'INDEX', 'columns' => $cols];
        return $this;
    }

    public function toSqlStatements(): array {
        $colDefs = [];
        $fkDefs = [];
        $postStatements = [];
        $q = fn (string $id): string => Database::quoteIdentifier($id, $this->driver);
        $qTable = $q($this->table);

        foreach ($this->columns as $col) {
            $colDefs[] = $this->compileColumn($col, $q);
            if (isset($col['references'])) {
                $ref = $col['references'];
                $fkDefs[] = "FOREIGN KEY ({$q($col['name'])}) REFERENCES {$q($ref['table'])}({$q($ref['column'])}) ON DELETE CASCADE";
            }
        }

        $body = implode(",\n    ", array_merge($colDefs, $fkDefs));
        $suffix = $this->driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        $statements = ["CREATE TABLE IF NOT EXISTS {$qTable} (\n    {$body}\n){$suffix}"];

        foreach ($this->indexes as $idx) {
            $cols = implode(', ', array_map($q, $idx['columns']));
            $idxName = 'idx_' . $this->table . '_' . implode('_', $idx['columns']);
            $postStatements[] = "CREATE INDEX IF NOT EXISTS {$q($idxName)} ON {$qTable} ({$cols})";
        }

        return array_merge($statements, $postStatements);
    }

    private function addColumn(string $name, string $type, array $options = []): self {
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException("Invalid column name [{$name}].");
        }
        $this->columns[] = array_merge([
            'name' => $name,
            'type' => $type,
            'nullable' => false,
            'hasDefault' => false,
            'default' => null,
            'unique' => false,
        ], $options);
        $this->lastColIndex = count($this->columns) - 1;
        return $this;
    }

    private function compileColumn(array $col, callable $q): string {
        $name = $q($col['name']);
        if ($col['type'] === 'id') {
            return match ($this->driver) {
                'sqlite' => "{$name} INTEGER PRIMARY KEY AUTOINCREMENT",
                'pgsql' => "{$name} BIGSERIAL PRIMARY KEY",
                default => "{$name} BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY",
            };
        }

        $sqlType = match ($col['type']) {
            'string' => 'VARCHAR(' . (int)($col['length'] ?? 255) . ')',
            'text' => 'TEXT',
            'integer' => 'INT',
            'bigInteger' => 'BIGINT',
            'decimal' => 'DECIMAL(' . (int)$col['precision'] . ',' . (int)$col['scale'] . ')',
            'boolean' => $this->driver === 'mysql' ? 'TINYINT(1)' : 'BOOLEAN',
            'json' => match ($this->driver) {
                'pgsql' => 'JSONB',
                'mysql' => 'JSON',
                default => 'TEXT',
            },
            'timestamp' => $this->driver === 'pgsql' ? 'TIMESTAMP' : 'DATETIME',
            default => 'TEXT',
        };

        $parts = [$name, $sqlType];
        $parts[] = $col['nullable'] ? 'NULL' : 'NOT NULL';

        if ($col['hasDefault']) {
            $parts[] = 'DEFAULT ' . $this->formatDefault($col['default']);
        }
        if ($col['unique']) {
            $parts[] = 'UNIQUE';
        }

        return implode(' ', $parts);
    }

    private function formatDefault(mixed $val): string {
        if ($val === null) {
            return 'NULL';
        }
        if (is_bool($val)) {
            if ($this->driver === 'pgsql') {
                return $val ? 'TRUE' : 'FALSE';
            }
            return $val ? '1' : '0';
        }
        if (is_int($val) || is_float($val)) {
            return (string)$val;
        }
        return "'" . str_replace("'", "''", (string)$val) . "'";
    }
}
