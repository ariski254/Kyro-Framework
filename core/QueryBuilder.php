<?php

declare(strict_types=1);

namespace Core;

use Closure;
use Core\Database\Relation;
use InvalidArgumentException;

/**
 * Driver-aware, injection-safe fluent SQL query builder and hydrator.
 */
class QueryBuilder {
    protected string $table = '';
    protected array $columns = ['*'];
    protected bool $distinct = false;
    protected array $joins = [];
    protected array $wheres = [];
    protected array $bindings = [];
    protected array $groups = [];
    protected array $havings = [];
    protected array $havingBindings = [];
    protected array $orders = [];
    protected ?int $limit = null;
    protected ?int $offset = null;
    protected bool $lockForUpdate = false;
    protected ?string $modelClass = null;
    protected array $eagerLoad = [];

    private const ALLOWED_OPERATORS = ['=', '!=', '<>', '<', '>', '<=', '>=', 'LIKE', 'NOT LIKE', 'ILIKE'];

    public function __construct(string $table, ?string $modelClass = null) {
        Database::quoteIdentifier($table);
        $this->table = $table;
        $this->modelClass = $modelClass;
    }

    public static function table(string $table): self {
        return new self($table);
    }

    public function select(string|array $columns = ['*']): self {
        $cols = is_array($columns) ? $columns : func_get_args();
        foreach ($cols as $c) {
            Database::quoteIdentifier((string)$c);
        }
        $this->columns = $cols;
        return $this;
    }

    public function distinct(): self {
        $this->distinct = true;
        return $this;
    }

    public function with(string|array $relations): self {
        $list = is_array($relations) ? $relations : func_get_args();
        $this->eagerLoad = array_values(array_unique(array_merge($this->eagerLoad, $list)));
        return $this;
    }

    public function join(string $table, string $first, string $operator, string $second, string $type = 'INNER'): self {
        $type = strtoupper($type);
        if (!in_array($type, ['INNER', 'LEFT', 'RIGHT'], true)) {
            throw new InvalidArgumentException("Invalid JOIN type [{$type}].");
        }
        $this->assertOperator($operator);
        Database::quoteIdentifier($table);
        Database::quoteIdentifier($first);
        Database::quoteIdentifier($second);

        $this->joins[] = [
            'type' => $type,
            'table' => $table,
            'first' => $first,
            'operator' => strtoupper($operator),
            'second' => $second,
        ];
        return $this;
    }

    public function leftJoin(string $table, string $first, string $operator, string $second): self {
        return $this->join($table, $first, $operator, $second, 'LEFT');
    }

    public function where(string|Closure $column, mixed $operator = null, mixed $value = null, string $boolean = 'AND'): self {
        if ($column instanceof Closure) {
            $nested = new self($this->table);
            $column($nested);
            if (!empty($nested->wheres)) {
                $this->wheres[] = [
                    'kind' => 'nested',
                    'boolean' => $boolean,
                    'query' => $nested,
                ];
                $this->bindings = array_merge($this->bindings, $nested->bindings);
            }
            return $this;
        }

        if ($value === null && $operator !== null) {
            $value = $operator;
            $operator = '=';
        }

        $op = strtoupper((string)$operator);
        $this->assertOperator($op);
        Database::quoteIdentifier($column);

        $this->wheres[] = [
            'kind' => 'basic',
            'boolean' => $boolean,
            'column' => $column,
            'operator' => $op,
        ];
        $this->bindings[] = $value;

        return $this;
    }

    public function orWhere(string|Closure $column, mixed $operator = null, mixed $value = null): self {
        return $this->where($column, $operator, $value, 'OR');
    }

    public function whereIn(string $column, array $values, string $boolean = 'AND', bool $not = false): self {
        Database::quoteIdentifier($column);
        $values = array_values($values);
        if (empty($values)) {
            $this->wheres[] = ['kind' => 'raw_bool', 'boolean' => $boolean, 'truthy' => $not];
            return $this;
        }

        $this->wheres[] = [
            'kind' => 'in',
            'boolean' => $boolean,
            'column' => $column,
            'count' => count($values),
            'not' => $not,
        ];
        $this->bindings = array_merge($this->bindings, $values);
        return $this;
    }

    public function whereNotIn(string $column, array $values): self {
        return $this->whereIn($column, $values, 'AND', true);
    }

    public function whereNull(string $column, string $boolean = 'AND', bool $not = false): self {
        Database::quoteIdentifier($column);
        $this->wheres[] = [
            'kind' => 'null',
            'boolean' => $boolean,
            'column' => $column,
            'not' => $not,
        ];
        return $this;
    }

    public function whereNotNull(string $column): self {
        return $this->whereNull($column, 'AND', true);
    }

    public function whereBetween(string $column, mixed $min, mixed $max, string $boolean = 'AND'): self {
        Database::quoteIdentifier($column);
        $this->wheres[] = [
            'kind' => 'between',
            'boolean' => $boolean,
            'column' => $column,
        ];
        $this->bindings[] = $min;
        $this->bindings[] = $max;
        return $this;
    }

    public function groupBy(string|array $columns): self {
        $cols = is_array($columns) ? $columns : func_get_args();
        foreach ($cols as $col) {
            Database::quoteIdentifier((string)$col);
            $this->groups[] = (string)$col;
        }
        return $this;
    }

    public function having(string $column, string $operator, mixed $value): self {
        Database::quoteIdentifier($column);
        $op = strtoupper($operator);
        $this->assertOperator($op);
        $this->havings[] = ['column' => $column, 'operator' => $op];
        $this->havingBindings[] = $value;
        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): self {
        Database::quoteIdentifier($column);
        $dir = strtoupper(trim($direction));
        if (!in_array($dir, ['ASC', 'DESC'], true)) {
            throw new InvalidArgumentException("Invalid ORDER BY direction [{$direction}].");
        }
        $this->orders[] = ['column' => $column, 'direction' => $dir];
        return $this;
    }

    public function limit(int $limit): self {
        $this->limit = max(0, $limit);
        return $this;
    }

    public function offset(int $offset): self {
        $this->offset = max(0, $offset);
        return $this;
    }

    public function lockForUpdate(): self {
        $this->lockForUpdate = true;
        return $this;
    }

    public function toSql(?string $driver = null): string {
        $driver = $driver ?? Database::driver();
        $q = fn (string $id): string => Database::quoteIdentifier($id, $driver);

        $distinct = $this->distinct ? 'DISTINCT ' : '';
        $cols = implode(', ', array_map($q, $this->columns));
        $sql = "SELECT {$distinct}{$cols} FROM {$q($this->table)}";

        foreach ($this->joins as $j) {
            $sql .= " {$j['type']} JOIN {$q($j['table'])} ON {$q($j['first'])} {$j['operator']} {$q($j['second'])}";
        }

        $sql .= $this->compileWhereClause($this->wheres, $driver);

        if (!empty($this->groups)) {
            $sql .= ' GROUP BY ' . implode(', ', array_map($q, $this->groups));
        }

        if (!empty($this->havings)) {
            $havingParts = array_map(fn ($h) => "{$q($h['column'])} {$h['operator']} ?", $this->havings);
            $sql .= ' HAVING ' . implode(' AND ', $havingParts);
        }

        if (!empty($this->orders)) {
            $orderParts = array_map(fn ($o) => "{$q($o['column'])} {$o['direction']}", $this->orders);
            $sql .= ' ORDER BY ' . implode(', ', $orderParts);
        }

        if ($this->limit !== null) {
            $sql .= " LIMIT {$this->limit}";
        }

        if ($this->offset !== null) {
            $sql .= " OFFSET {$this->offset}";
        }

        if ($this->lockForUpdate && $driver !== 'sqlite') {
            $sql .= ' FOR UPDATE';
        }

        return $sql;
    }

    public function get(): array {
        $sql = $this->toSql();
        $bindings = array_merge($this->bindings, $this->havingBindings);
        $records = Database::executePrepared($sql, $bindings)->fetchAll();

        if ($this->modelClass && class_exists($this->modelClass)) {
            $models = array_map(function (array $row): Model {
                /** @var Model $model */
                $model = new $this->modelClass();
                $model->setRawAttributes($row, true);
                $model->exists = true;
                return $model;
            }, $records);

            if (!empty($models) && !empty($this->eagerLoad)) {
                $this->loadRelations($models);
            }

            return $models;
        }

        return $records;
    }

    public function first(): mixed {
        $clone = clone $this;
        $clone->limit(1);
        $results = $clone->get();
        return $results[0] ?? null;
    }

    public function find(mixed $id, string $primaryKey = 'id'): mixed {
        $clone = clone $this;
        return $clone->where($primaryKey, '=', $id)->first();
    }

    public function value(string $column): mixed {
        $clone = clone $this;
        $clone->select([$column])->limit(1);
        $sql = $clone->toSql();
        $row = Database::executePrepared($sql, array_merge($clone->bindings, $clone->havingBindings))->fetch();
        return is_array($row) ? ($row[$column] ?? null) : null;
    }

    public function pluck(string $column, ?string $key = null): array {
        $clone = clone $this;
        $clone->select($key !== null ? [$key, $column] : [$column]);
        $rows = Database::executePrepared($clone->toSql(), array_merge($clone->bindings, $clone->havingBindings))->fetchAll();
        $result = [];
        foreach ($rows as $row) {
            if ($key !== null) {
                $result[$row[$key]] = $row[$column] ?? null;
            } else {
                $result[] = $row[$column] ?? null;
            }
        }
        return $result;
    }

    public function count(): int {
        return (int)$this->aggregate('COUNT', '*');
    }

    public function exists(): bool {
        return $this->count() > 0;
    }

    public function sum(string $column): float {
        return (float)($this->aggregate('SUM', $column) ?? 0);
    }

    public function avg(string $column): float {
        return (float)($this->aggregate('AVG', $column) ?? 0);
    }

    public function min(string $column): mixed {
        return $this->aggregate('MIN', $column);
    }

    public function max(string $column): mixed {
        return $this->aggregate('MAX', $column);
    }

    public function insert(array $data): string|int {
        if (empty($data)) {
            throw new InvalidArgumentException('Cannot insert empty payload.');
        }

        $driver = Database::driver();
        $q = fn (string $id): string => Database::quoteIdentifier($id, $driver);

        $columns = implode(', ', array_map($q, array_keys($data)));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));

        $sql = "INSERT INTO {$q($this->table)} ({$columns}) VALUES ({$placeholders})";
        Database::executePrepared($sql, array_values($data));

        $id = Database::lastInsertId();
        return is_numeric($id) ? (int)$id : $id;
    }

    public function insertBatch(array $rows): int {
        if (empty($rows)) {
            return 0;
        }
        $driver = Database::driver();
        $q = fn (string $id): string => Database::quoteIdentifier($id, $driver);

        $first = reset($rows);
        $keys = array_keys($first);
        $columns = implode(', ', array_map($q, $keys));
        $rowPlaceholder = '(' . implode(', ', array_fill(0, count($keys), '?')) . ')';
        $allPlaceholders = implode(', ', array_fill(0, count($rows), $rowPlaceholder));

        $bindings = [];
        foreach ($rows as $row) {
            foreach ($keys as $k) {
                $bindings[] = $row[$k] ?? null;
            }
        }

        $sql = "INSERT INTO {$q($this->table)} ({$columns}) VALUES {$allPlaceholders}";
        return Database::executePrepared($sql, $bindings)->rowCount();
    }

    public function upsert(array $rows, array $uniqueBy, array $updateColumns): int {
        if (empty($rows)) {
            return 0;
        }

        $driver = Database::driver();
        $q = fn (string $id): string => Database::quoteIdentifier($id, $driver);

        $first = reset($rows);
        $keys = array_keys($first);
        $columns = implode(', ', array_map($q, $keys));
        $rowPlaceholder = '(' . implode(', ', array_fill(0, count($keys), '?')) . ')';
        $allPlaceholders = implode(', ', array_fill(0, count($rows), $rowPlaceholder));

        $bindings = [];
        foreach ($rows as $row) {
            foreach ($keys as $k) {
                $bindings[] = $row[$k] ?? null;
            }
        }

        $sql = "INSERT INTO {$q($this->table)} ({$columns}) VALUES {$allPlaceholders}";
        if ($driver === 'mysql') {
            $updates = array_map(fn ($c) => "{$q($c)} = VALUES({$q($c)})", $updateColumns);
            $sql .= ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);
        } else {
            $conflictCols = implode(', ', array_map($q, $uniqueBy));
            $updates = array_map(fn ($c) => "{$q($c)} = EXCLUDED.{$q($c)}", $updateColumns);
            $sql .= " ON CONFLICT ({$conflictCols}) DO UPDATE SET " . implode(', ', $updates);
        }

        return Database::executePrepared($sql, $bindings)->rowCount();
    }

    public function update(array $data): int {
        if (empty($data)) {
            return 0;
        }
        $driver = Database::driver();
        $q = fn (string $id): string => Database::quoteIdentifier($id, $driver);

        $setParts = [];
        $values = [];
        foreach ($data as $col => $val) {
            $setParts[] = "{$q((string)$col)} = ?";
            $values[] = $val;
        }

        $sql = "UPDATE {$q($this->table)} SET " . implode(', ', $setParts);
        $sql .= $this->compileWhereClause($this->wheres, $driver);
        $values = array_merge($values, $this->bindings);

        return Database::executePrepared($sql, $values)->rowCount();
    }

    public function increment(string $column, int|float $amount = 1): int {
        $driver = Database::driver();
        $q = fn (string $id): string => Database::quoteIdentifier($id, $driver);
        $col = $q($column);
        $sql = "UPDATE {$q($this->table)} SET {$col} = {$col} + ?" . $this->compileWhereClause($this->wheres, $driver);
        return Database::executePrepared($sql, array_merge([$amount], $this->bindings))->rowCount();
    }

    public function decrement(string $column, int|float $amount = 1): int {
        return $this->increment($column, -$amount);
    }

    public function delete(): int {
        $driver = Database::driver();
        $q = fn (string $id): string => Database::quoteIdentifier($id, $driver);
        $sql = "DELETE FROM {$q($this->table)}" . $this->compileWhereClause($this->wheres, $driver);
        return Database::executePrepared($sql, $this->bindings)->rowCount();
    }

    public function paginate(int $perPage = 15, int $page = 1): array {
        $perPage = max(1, $perPage);
        $page = max(1, $page);
        $total = $this->count();
        $offset = ($page - 1) * $perPage;

        $pageQuery = clone $this;
        $items = $pageQuery->limit($perPage)->offset($offset)->get();

        return [
            'data' => $items,
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $page,
            'last_page' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    public function chunk(int $size, callable $callback): bool {
        $size = max(1, $size);
        $page = 1;
        do {
            $chunkQuery = clone $this;
            $results = $chunkQuery->limit($size)->offset(($page - 1) * $size)->get();
            if (empty($results)) {
                break;
            }
            if ($callback($results, $page) === false) {
                return false;
            }
            $page++;
        } while (count($results) === $size);

        return true;
    }

    private function aggregate(string $fn, string $column): mixed {
        $driver = Database::driver();
        $q = fn (string $id): string => Database::quoteIdentifier($id, $driver);
        $target = $column === '*' ? '*' : $q($column);

        $sql = "SELECT {$fn}({$target}) AS agg FROM {$q($this->table)}";
        foreach ($this->joins as $j) {
            $sql .= " {$j['type']} JOIN {$q($j['table'])} ON {$q($j['first'])} {$j['operator']} {$q($j['second'])}";
        }
        $sql .= $this->compileWhereClause($this->wheres, $driver);

        $row = Database::executePrepared($sql, $this->bindings)->fetch();
        return $row['agg'] ?? null;
    }

    private function compileWhereClause(array $wheres, string $driver): string {
        if (empty($wheres)) {
            return '';
        }
        return ' WHERE ' . $this->compileWhereParts($wheres, $driver);
    }

    private function compileWhereParts(array $wheres, string $driver): string {
        $q = fn (string $id): string => Database::quoteIdentifier($id, $driver);
        $sql = '';

        foreach ($wheres as $index => $w) {
            $prefix = $index > 0 ? " {$w['boolean']} " : '';
            $fragment = match ($w['kind']) {
                'basic' => "{$q($w['column'])} {$w['operator']} ?",
                'in' => "{$q($w['column'])} " . ($w['not'] ? 'NOT IN' : 'IN') . ' (' . implode(', ', array_fill(0, $w['count'], '?')) . ')',
                'null' => "{$q($w['column'])} " . ($w['not'] ? 'IS NOT NULL' : 'IS NULL'),
                'between' => "{$q($w['column'])} BETWEEN ? AND ?",
                'nested' => '(' . $this->compileWhereParts($w['query']->wheres, $driver) . ')',
                'raw_bool' => $w['truthy'] ? '1 = 1' : '1 = 0',
                default => '1 = 1',
            };
            $sql .= $prefix . $fragment;
        }

        return $sql;
    }

    private function assertOperator(string $operator): void {
        if (!in_array(strtoupper($operator), self::ALLOWED_OPERATORS, true)) {
            throw new InvalidArgumentException("Unsupported SQL operator [{$operator}].");
        }
    }

    /**
     * @param Model[] $models
     */
    private function loadRelations(array $models): void {
        $first = $models[0];
        foreach ($this->eagerLoad as $relationName) {
            if (!method_exists($first, $relationName)) {
                throw new \RuntimeException("Relationship [{$relationName}] is not defined on " . get_class($first));
            }
            $relation = $first->$relationName();
            if ($relation instanceof Relation) {
                $relation->eagerLoad($models, $relationName);
            }
        }
    }
}
