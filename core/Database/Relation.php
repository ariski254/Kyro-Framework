<?php

declare(strict_types=1);

namespace Core\Database;

use Core\Model;
use Core\QueryBuilder;

/**
 * Lightweight relationship descriptor supporting lazy resolution and N+1-free eager loading.
 */
class Relation {
    public function __construct(
        private string $type,
        private Model $parent,
        private string $relatedClass,
        private string $foreignKey,
        private string $localKey,
        private ?string $pivotTable = null,
        private ?string $relatedPivotKey = null
    ) {
    }

    public function getResults(): mixed {
        $localVal = $this->parent->{$this->localKey};
        if ($localVal === null) {
            return in_array($this->type, ['hasMany', 'belongsToMany'], true) ? [] : null;
        }

        /** @var class-string<Model> $related */
        $related = $this->relatedClass;

        return match ($this->type) {
            'hasOne' => $related::where($this->foreignKey, '=', $localVal)->first(),
            'hasMany' => $related::where($this->foreignKey, '=', $localVal)->get(),
            'belongsTo' => $related::where($this->localKey, '=', $this->parent->{$this->foreignKey})->first(),
            'belongsToMany' => $this->resolveManyLazy($localVal),
            default => null,
        };
    }

    /**
     * Batch-loads a relation across a collection of models in a single query.
     *
     * @param Model[] $models
     */
    public function eagerLoad(array $models, string $relationName): void {
        if (empty($models)) {
            return;
        }

        /** @var class-string<Model> $related */
        $related = $this->relatedClass;

        if ($this->type === 'belongsTo') {
            $keys = array_values(array_unique(array_filter(
                array_map(fn (Model $m) => $m->{$this->foreignKey}, $models),
                fn ($v) => $v !== null
            )));
            if (empty($keys)) {
                foreach ($models as $m) {
                    $m->setRelation($relationName, null);
                }
                return;
            }
            $results = $related::query()->whereIn($this->localKey, $keys)->get();
            $indexed = [];
            foreach ($results as $r) {
                $indexed[$r->{$this->localKey}] = $r;
            }
            foreach ($models as $m) {
                $fk = $m->{$this->foreignKey};
                $m->setRelation($relationName, $fk !== null ? ($indexed[$fk] ?? null) : null);
            }
            return;
        }

        $keys = array_values(array_unique(array_filter(
            array_map(fn (Model $m) => $m->{$this->localKey}, $models),
            fn ($v) => $v !== null
        )));

        if (empty($keys)) {
            foreach ($models as $m) {
                $m->setRelation($relationName, $this->type === 'hasOne' ? null : []);
            }
            return;
        }

        if ($this->type === 'hasOne' || $this->type === 'hasMany') {
            $results = $related::query()->whereIn($this->foreignKey, $keys)->get();
            $grouped = [];
            foreach ($results as $r) {
                $grouped[$r->{$this->foreignKey}][] = $r;
            }
            foreach ($models as $m) {
                $lk = $m->{$this->localKey};
                $items = $grouped[$lk] ?? [];
                $m->setRelation($relationName, $this->type === 'hasOne' ? ($items[0] ?? null) : $items);
            }
            return;
        }

        if ($this->type === 'belongsToMany' && $this->pivotTable !== null && $this->relatedPivotKey !== null) {
            $pivots = QueryBuilder::table($this->pivotTable)
                ->whereIn($this->foreignKey, $keys)
                ->get();
            $relatedIds = array_values(array_unique(array_column($pivots, $this->relatedPivotKey)));
            $relatedMap = [];
            if (!empty($relatedIds)) {
                $relModel = new $related();
                foreach ($related::query()->whereIn($relModel->getPrimaryKey(), $relatedIds)->get() as $item) {
                    $relatedMap[$item->{$relModel->getPrimaryKey()}] = $item;
                }
            }
            $grouped = [];
            foreach ($pivots as $p) {
                $rid = $p[$this->relatedPivotKey];
                if (isset($relatedMap[$rid])) {
                    $grouped[$p[$this->foreignKey]][] = $relatedMap[$rid];
                }
            }
            foreach ($models as $m) {
                $m->setRelation($relationName, $grouped[$m->{$this->localKey}] ?? []);
            }
        }
    }

    private function resolveManyLazy(mixed $localVal): array {
        if ($this->pivotTable === null || $this->relatedPivotKey === null) {
            return [];
        }
        $pivots = QueryBuilder::table($this->pivotTable)
            ->where($this->foreignKey, '=', $localVal)
            ->pluck($this->relatedPivotKey);
        if (empty($pivots)) {
            return [];
        }
        /** @var class-string<Model> $related */
        $related = $this->relatedClass;
        $relModel = new $related();
        return $related::query()->whereIn($relModel->getPrimaryKey(), $pivots)->get();
    }
}
