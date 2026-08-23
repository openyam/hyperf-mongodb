<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Relations;

use OpenYam\HyperfMongoDB\Model\Builder;
use OpenYam\HyperfMongoDB\Model\Model;

class MorphMany extends HasMany
{
    public function __construct(Builder $query, Model $parent, string $foreignKey, string $localKey, private string $morphType, private string $morphClass)
    {
        parent::__construct($query, $parent, $foreignKey, $localKey);
        $this->query->where($this->morphType, $this->morphClass);
    }

    /**
     * @param array<mixed> $attributes
     */
    public function create(array $attributes): Model
    {
        return parent::create(array_merge($attributes, [$this->morphType => $this->morphClass]));
    }
}
