<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Relations;

use OpenYam\HyperfMongoDB\Model\Builder;
use OpenYam\HyperfMongoDB\Model\Model;

abstract class Relation
{
    public function __construct(protected Builder $query, protected Model $parent)
    {
    }

    /**
     * @param array<mixed> $parameters
     */
    public function __call(string $method, array $parameters): mixed
    {
        return $this->query->{$method}(...$parameters);
    }

    abstract public function getResults(): mixed;

    /**
     * @param array<mixed> $models
     */
    abstract public function eagerLoad(array $models, string $relation): void;

    public function getQuery(): Builder
    {
        return $this->query;
    }

    /**
     * @param array<mixed> $models
     * @return ?array<mixed>
     */
    public function eagerAggregate(array $models, string $field, string $function): ?array
    {
        return null;
    }
}
