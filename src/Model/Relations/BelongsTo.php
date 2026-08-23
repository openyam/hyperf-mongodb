<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Relations;

use Closure;
use OpenYam\HyperfMongoDB\Model\Builder;
use OpenYam\HyperfMongoDB\Model\Model;

class BelongsTo extends Relation
{
    public function __construct(Builder $query, Model $parent, private string $foreignKey, private string $ownerKey)
    {
        parent::__construct($query, $parent);
    }

    public function getResults(): mixed
    {
        return $this->parent->getAttribute($this->foreignKey) === null
            ? null
            : (clone $this->query)->where($this->ownerKey, $this->parent->getAttribute($this->foreignKey))->first();
    }

    public function associate(Model $model): Model
    {
        return $this->parent->setAttribute($this->foreignKey, $model->getAttribute($this->ownerKey));
    }

    public function dissociate(): Model
    {
        return $this->parent->setAttribute($this->foreignKey, null);
    }

    /**
     * @param array<mixed> $models
     */
    public function eagerLoad(array $models, string $relation): void
    {
        $keys = array_values(array_unique(array_filter(array_map(fn (Model $model) => $model->getAttribute($this->foreignKey), $models))));
        $results = (clone $this->query)->whereIn($this->ownerKey, $keys)->get();
        $dictionary = [];

        foreach ($results as $result) {
            $dictionary[(string)$result->getAttribute($this->ownerKey)] = $result;
        }

        foreach ($models as $model) {
            $model->setRelation($relation, $dictionary[(string)$model->getAttribute($this->foreignKey)] ?? null);
        }
    }

    /**
     * @return array<mixed>
     */
    public function getExistenceParentKeys(?Closure $callback = null): array
    {
        $query = clone $this->query;
        if ($callback !== null) {
            $callback($query);
        }

        return [$this->foreignKey, $query->pluck($this->ownerKey)->all()];
    }
}
