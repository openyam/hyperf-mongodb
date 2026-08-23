<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Relations;

use OpenYam\HyperfMongoDB\Model\Builder;
use OpenYam\HyperfMongoDB\Model\Model;

class MorphToMany extends BelongsToMany
{
    public function __construct(
        Builder $query,
        Model $parent,
        string $pivotCollection,
        string $foreignPivotKey,
        string $relatedPivotKey,
        private string $morphType,
        private string $morphClass,
    ) {
        parent::__construct($query, $parent, $pivotCollection, $foreignPivotKey, $relatedPivotKey);
    }

    /**
     * @param array<mixed> $ids
     * @param array<mixed> $attributes
     */
    public function attach(array|Model|string $ids, array $attributes = []): void
    {
        parent::attach($ids, array_merge($attributes, [$this->morphType => $this->morphClass]));
    }

    protected function pivotQuery(): Builder
    {
        return parent::pivotQuery()->where($this->morphType, $this->morphClass);
    }
}
