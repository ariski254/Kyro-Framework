<?php

declare(strict_types=1);

namespace Core;

use Core\Database\Relation;
use Core\Exceptions\HttpException;
use JsonSerializable;
use ReflectionClass;

/**
 * Active Record ORM base model supporting dirty tracking, casts, hidden fields, soft deletes, timestamps, and relations.
 */
abstract class Model implements JsonSerializable {
    protected ?string $table = null;
    protected string $primaryKey = 'id';
    protected array $attributes = [];
    protected array $original = [];
    protected array $relations = [];
    protected array $fillable = [];
    protected array $guarded = ['id'];
    protected array $hidden = [];
    protected array $visible = [];
    protected array $casts = [];
    protected bool $timestamps = true;
    protected bool $softDeletes = false;
    public bool $exists = false;

    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = 'updated_at';
    public const DELETED_AT = 'deleted_at';

    public function __construct(array $attributes = []) {
        $this->fill($attributes);
    }

    public function getTable(): string {
        if ($this->table !== null) {
            return $this->table;
        }
        $className = (new ReflectionClass($this))->getShortName();
        return strtolower((string)preg_replace('/(?<!^)[A-Z]/', '_$0', $className)) . 's';
    }

    public function getPrimaryKey(): string {
        return $this->primaryKey;
    }

    public static function query(): QueryBuilder {
        $instance = new static();
        $qb = new QueryBuilder($instance->getTable(), static::class);
        if ($instance->softDeletes) {
            $qb->whereNull(static::DELETED_AT);
        }
        return $qb;
    }

    public static function withTrashed(): QueryBuilder {
        $instance = new static();
        return new QueryBuilder($instance->getTable(), static::class);
    }

    public static function onlyTrashed(): QueryBuilder {
        $instance = new static();
        return (new QueryBuilder($instance->getTable(), static::class))->whereNotNull(static::DELETED_AT);
    }

    public static function with(string|array $relations): QueryBuilder {
        return static::query()->with($relations);
    }

    public function fill(array $attributes): self {
        foreach ($attributes as $key => $value) {
            if ($this->isFillable((string)$key)) {
                $this->__set((string)$key, $value);
            }
        }
        return $this;
    }

    public function setRawAttributes(array $attributes, bool $syncOriginal = false): void {
        $this->attributes = $attributes;
        if ($syncOriginal) {
            $this->syncOriginal();
        }
    }

    public function syncOriginal(): self {
        $this->original = $this->attributes;
        return $this;
    }

    public function isDirty(?string $attribute = null): bool {
        $dirty = $this->getDirty();
        if ($attribute !== null) {
            return array_key_exists($attribute, $dirty);
        }
        return !empty($dirty);
    }

    public function getDirty(): array {
        $dirty = [];
        foreach ($this->attributes as $key => $value) {
            if (!array_key_exists($key, $this->original) || $this->original[$key] !== $value) {
                $dirty[$key] = $value;
            }
        }
        return $dirty;
    }

    public function getOriginal(?string $key = null, mixed $default = null): mixed {
        if ($key === null) {
            return $this->original;
        }
        return $this->original[$key] ?? $default;
    }

    public function setRelation(string $name, mixed $value): self {
        $this->relations[$name] = $value;
        return $this;
    }

    protected function isFillable(string $key): bool {
        if (in_array($key, $this->guarded, true)) {
            return false;
        }
        return empty($this->fillable) || in_array($key, $this->fillable, true);
    }

    public static function all(): array {
        return static::query()->get();
    }

    public static function find(mixed $id): ?static {
        $instance = new static();
        return static::query()->find($id, $instance->primaryKey);
    }

    public static function findOrFail(mixed $id): static {
        $found = static::find($id);
        if ($found === null) {
            throw new HttpException(404, 'Resource not found.');
        }
        return $found;
    }

    public static function where(string|\Closure $column, mixed $operator = null, mixed $value = null): QueryBuilder {
        return static::query()->where($column, $operator, $value);
    }

    public static function create(array $attributes): static {
        $model = new static($attributes);
        $model->save();
        return $model;
    }

    public static function firstOrCreate(array $match, array $extra = []): static {
        $qb = static::query();
        foreach ($match as $col => $val) {
            $qb->where($col, '=', $val);
        }
        $existing = $qb->first();
        if ($existing instanceof static) {
            return $existing;
        }
        return static::create(array_merge($match, $extra));
    }

    public static function updateOrCreate(array $match, array $values = []): static {
        $qb = static::query();
        foreach ($match as $col => $val) {
            $qb->where($col, '=', $val);
        }
        $existing = $qb->first();
        if ($existing instanceof static) {
            $existing->fill($values);
            $existing->save();
            return $existing;
        }
        return static::create(array_merge($match, $values));
    }

    public function fresh(): ?static {
        if (!$this->exists) {
            return null;
        }
        return static::withTrashed()->find($this->attributes[$this->primaryKey] ?? null, $this->primaryKey);
    }

    public function save(): bool {
        $table = $this->getTable();
        $now = date('Y-m-d H:i:s');

        if ($this->exists) {
            $pk = $this->primaryKey;
            $id = $this->attributes[$pk] ?? null;
            if (!$id) {
                return false;
            }

            $dirty = $this->getDirty();
            unset($dirty[$pk]);
            if (empty($dirty)) {
                return true;
            }

            if ($this->timestamps) {
                $this->attributes[static::UPDATED_AT] = $now;
                $dirty[static::UPDATED_AT] = $now;
            }

            (new QueryBuilder($table))->where($pk, '=', $id)->update($dirty);
            $this->syncOriginal();
            return true;
        }

        if ($this->timestamps) {
            $this->attributes[static::CREATED_AT] ??= $now;
            $this->attributes[static::UPDATED_AT] ??= $now;
        }

        $id = (new QueryBuilder($table))->insert($this->attributes);
        if (!isset($this->attributes[$this->primaryKey])) {
            $this->attributes[$this->primaryKey] = $id;
        }
        $this->exists = true;
        $this->syncOriginal();

        return true;
    }

    public function delete(): bool {
        if (!$this->exists) {
            return false;
        }

        $pk = $this->primaryKey;
        $id = $this->attributes[$pk] ?? null;
        if (!$id) {
            return false;
        }

        if ($this->softDeletes) {
            $now = date('Y-m-d H:i:s');
            $this->attributes[static::DELETED_AT] = $now;
            (new QueryBuilder($this->getTable()))->where($pk, '=', $id)->update([static::DELETED_AT => $now]);
            $this->syncOriginal();
            return true;
        }

        return $this->forceDelete();
    }

    public function restore(): bool {
        if (!$this->softDeletes) {
            return false;
        }
        $pk = $this->primaryKey;
        $id = $this->attributes[$pk] ?? null;
        if (!$id) {
            return false;
        }

        $this->attributes[static::DELETED_AT] = null;
        (new QueryBuilder($this->getTable()))->where($pk, '=', $id)->update([static::DELETED_AT => null]);
        $this->syncOriginal();
        return true;
    }

    public function forceDelete(): bool {
        $pk = $this->primaryKey;
        $id = $this->attributes[$pk] ?? null;
        if (!$id) {
            return false;
        }
        (new QueryBuilder($this->getTable()))->where($pk, '=', $id)->delete();
        $this->exists = false;
        return true;
    }

    protected function hasOne(string $related, ?string $foreignKey = null, ?string $localKey = null): Relation {
        $fk = $foreignKey ?? $this->guessForeignKey();
        return new Relation('hasOne', $this, $related, $fk, $localKey ?? $this->primaryKey);
    }

    protected function hasMany(string $related, ?string $foreignKey = null, ?string $localKey = null): Relation {
        $fk = $foreignKey ?? $this->guessForeignKey();
        return new Relation('hasMany', $this, $related, $fk, $localKey ?? $this->primaryKey);
    }

    protected function belongsTo(string $related, ?string $foreignKey = null, ?string $ownerKey = null): Relation {
        $rel = new $related();
        $fk = $foreignKey ?? strtolower((new ReflectionClass($rel))->getShortName()) . '_id';
        return new Relation('belongsTo', $this, $related, $fk, $ownerKey ?? $rel->getPrimaryKey());
    }

    protected function belongsToMany(string $related, string $pivotTable, string $foreignPivotKey, string $relatedPivotKey): Relation {
        return new Relation('belongsToMany', $this, $related, $foreignPivotKey, $this->primaryKey, $pivotTable, $relatedPivotKey);
    }

    public function __get(string $name): mixed {
        if (array_key_exists($name, $this->attributes)) {
            return $this->castAttribute($name, $this->attributes[$name]);
        }
        if (array_key_exists($name, $this->relations)) {
            return $this->relations[$name];
        }
        if (method_exists($this, $name)) {
            $rel = $this->$name();
            if ($rel instanceof Relation) {
                $this->relations[$name] = $rel->getResults();
                return $this->relations[$name];
            }
        }
        return null;
    }

    public function __set(string $name, mixed $value): void {
        $this->attributes[$name] = $this->prepareAttributeForStorage($name, $value);
    }

    public function __isset(string $name): bool {
        return isset($this->attributes[$name]) || isset($this->relations[$name]);
    }

    public function toArray(): array {
        $out = [];
        foreach ($this->attributes as $key => $val) {
            if (!empty($this->visible) && !in_array($key, $this->visible, true)) {
                continue;
            }
            if (in_array($key, $this->hidden, true)) {
                continue;
            }
            $out[$key] = $this->castAttribute($key, $val);
        }

        foreach ($this->relations as $relKey => $relVal) {
            if (in_array($relKey, $this->hidden, true)) {
                continue;
            }
            if ($relVal instanceof self) {
                $out[$relKey] = $relVal->toArray();
            } elseif (is_array($relVal)) {
                $out[$relKey] = array_map(fn ($item) => $item instanceof self ? $item->toArray() : $item, $relVal);
            } else {
                $out[$relKey] = $relVal;
            }
        }

        return $out;
    }

    public function jsonSerialize(): mixed {
        return $this->toArray();
    }

    private function guessForeignKey(): string {
        $short = (new ReflectionClass($this))->getShortName();
        return strtolower((string)preg_replace('/(?<!^)[A-Z]/', '_$0', $short)) . '_id';
    }

    private function prepareAttributeForStorage(string $key, mixed $value): mixed {
        if ($value === null || !isset($this->casts[$key])) {
            return $value;
        }
        $cast = $this->casts[$key];
        if (($cast === 'array' || $cast === 'json') && is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if ($cast === 'bool' || $cast === 'boolean') {
            return $value ? 1 : 0;
        }
        return $value;
    }

    private function castAttribute(string $key, mixed $value): mixed {
        if ($value === null || !isset($this->casts[$key])) {
            return $value;
        }
        return match ($this->casts[$key]) {
            'int', 'integer' => (int)$value,
            'float', 'double' => (float)$value,
            'bool', 'boolean' => (bool)$value,
            'string' => (string)$value,
            'array', 'json' => is_array($value) ? $value : (json_decode((string)$value, true) ?? []),
            default => $value,
        };
    }
}
