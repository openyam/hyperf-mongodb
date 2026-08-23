<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Relations;

use Closure;
use OpenYam\HyperfMongoDB\Model\Builder;
use OpenYam\HyperfMongoDB\Model\Collection;
use OpenYam\HyperfMongoDB\Model\Model;

class BelongsToMany extends Relation
{
    private Model $related;

    public function __construct(
        Builder $query,
        Model $parent,
        protected string $pivotCollection,
        protected string $foreignPivotKey,
        protected string $relatedPivotKey,
    ) {
        parent::__construct($query, $parent);
        $this->related = $query->getModel();
    }

    public function getResults(): Collection
    {
        $pivots = $this->pivotQuery()->where($this->foreignPivotKey, $this->parent->getRawKey())->get();
        $ids = $pivots->pluck($this->relatedPivotKey)->all();
        if ($ids === []) {
            return new Collection();
        }
        $models = (clone $this->query)->whereKey($ids)->get();
        $pivotById = $pivots->keyBy(fn (Model $pivot) => (string)$pivot->getAttribute($this->relatedPivotKey));

        foreach ($models as $model) {
            $model->setRelation('pivot', $pivotById[(string)$model->getRawKey()] ?? null);
        }

        return $models;
    }

    /**
     * @param array<mixed> $ids
     * @param array<mixed> $attributes
     */
    public function attach(array|Model|string $ids, array $attributes = []): void
    {
        foreach ($this->parseIds($ids) as $id) {
            $this->pivotQuery()->firstOrCreate([
                $this->foreignPivotKey => $this->parent->getRawKey(),
                $this->relatedPivotKey => $this->related->qualifyKey($id),
            ], $attributes);
        }
    }

    /**
     * @param array<mixed> $ids
     */
    public function detach(array|Model|string|null $ids = null): int
    {
        $query = $this->pivotQuery()->where($this->foreignPivotKey, $this->parent->getRawKey());
        if ($ids !== null) {
            $query->whereIn($this->relatedPivotKey, $this->parseIds($ids));
        }

        return $query->delete();
    }

    /**
     * @param array<mixed> $ids
     * @return array<mixed>
     */
    public function sync(array $ids): array
    {
        $current = $this->pivotQuery()->where($this->foreignPivotKey, $this->parent->getRawKey())->pluck($this->relatedPivotKey)->map(fn ($id) => (string)$id)->all();
        $desired = array_map('strval', $this->parseIds($ids));
        $attach = array_values(array_diff($desired, $current));
        $detach = array_values(array_diff($current, $desired));
        $this->attach($attach);
        $this->detach($detach);

        return ['attached' => $attach, 'detached' => $detach, 'updated' => []];
    }

    /**
     * @param array<mixed> $ids
     * @return array<mixed>
     */
    public function syncWithoutDetaching(array $ids): array
    {
        $current = $this->pivotQuery()->where($this->foreignPivotKey, $this->parent->getRawKey())->pluck($this->relatedPivotKey)->map(fn ($id) => (string)$id)->all();
        $attach = array_values(array_diff(array_map('strval', $this->parseIds($ids)), $current));
        $this->attach($attach);

        return ['attached' => $attach, 'detached' => [], 'updated' => []];
    }

    /**
     * @param array<mixed> $ids
     * @return array<mixed>
     */
    public function toggle(array $ids): array
    {
        $current = $this->pivotQuery()->where($this->foreignPivotKey, $this->parent->getRawKey())->pluck($this->relatedPivotKey)->map(fn ($id) => (string)$id)->all();
        $desired = array_map('strval', $this->parseIds($ids));
        $attach = array_values(array_diff($desired, $current));
        $detach = array_values(array_intersect($desired, $current));
        $this->attach($attach);
        $this->detach($detach);

        return ['attached' => $attach, 'detached' => $detach];
    }

    /**
     * @param array<mixed> $attributes
     */
    public function updateExistingPivot(Model|string $id, array $attributes): int
    {
        $id = $id instanceof Model ? $id->getRawKey() : $id;

        return $this->pivotQuery()
            ->where($this->foreignPivotKey, $this->parent->getRawKey())
            ->where($this->relatedPivotKey, $this->related->qualifyKey($id))
            ->update($attributes);
    }

    /**
     * @param array<mixed> $models
     */
    public function eagerLoad(array $models, string $relation): void
    {
        $parentIds = array_values(array_filter(array_map(fn (Model $model) => $model->getRawKey(), $models)));
        $pivots = $this->pivotQuery()->whereIn($this->foreignPivotKey, $parentIds)->get();
        $relatedIds = $pivots->pluck($this->relatedPivotKey)->all();
        $related = $relatedIds === [] ? new Collection() : (clone $this->query)->whereKey($relatedIds)->get();
        $relatedById = $related->keyBy(fn (Model $model) => (string)$model->getRawKey());
        $pivotsByParent = $pivots->groupBy(fn (Pivot $pivot) => (string)$pivot->getAttribute($this->foreignPivotKey));

        foreach ($models as $model) {
            $items = [];
            foreach ($pivotsByParent->get((string)$model->getRawKey(), new Collection()) as $pivot) {
                $source = $relatedById[(string)$pivot->getAttribute($this->relatedPivotKey)] ?? null;
                if ($source instanceof Model) {
                    $copy = $source->newFromBuilder($source->getAttributes());
                    $copy->setRelation('pivot', $pivot);
                    $items[] = $copy;
                }
            }
            $model->setRelation($relation, new Collection($items));
        }
    }

    /**
     * @return array<mixed>
     */
    public function getExistenceParentKeys(?Closure $callback = null): array
    {
        $relatedQuery = clone $this->query;
        if ($callback !== null) {
            $callback($relatedQuery);
        }
        $relatedIds = $relatedQuery->pluck($this->related->getKeyName())->all();
        $parentIds = $this->pivotQuery()->whereIn($this->relatedPivotKey, $relatedIds)->pluck($this->foreignPivotKey)->all();

        return [$this->parent->getKeyName(), $parentIds];
    }

    protected function pivotQuery(): Builder
    {
        return (new Pivot())->setTable($this->pivotCollection)->setConnection($this->parent->getConnectionName())->newQuery();
    }

    /**
     * @param array<mixed> $ids
     * @return array<mixed>
     */
    private function parseIds(array|Model|string $ids): array
    {
        $ids = is_array($ids) ? $ids : [$ids];

        return array_map(fn ($id) => $id instanceof Model ? $id->getRawKey() : $id, $ids);
    }
}
