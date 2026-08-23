<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Relations;

use Closure;
use OpenYam\HyperfMongoDB\Model\Builder;
use OpenYam\HyperfMongoDB\Model\Collection;
use OpenYam\HyperfMongoDB\Model\Model;

abstract class HasOneOrMany extends Relation
{
    protected Model $related;

    public function __construct(Builder $query, Model $parent, protected string $foreignKey, protected string $localKey)
    {
        parent::__construct($query, $parent);
        $this->related = $query->getModel();
    }

    public function save(Model $model): Model
    {
        $model->setAttribute($this->foreignKey, $this->parent->getAttribute($this->localKey));
        $model->save();

        return $model;
    }

    /**
     * @param array<mixed> $attributes
     */
    public function create(array $attributes): Model
    {
        $model = $this->related->newInstance();
        $model->forceFill(array_merge($attributes, [$this->foreignKey => $this->parent->getAttribute($this->localKey)]));
        $model->save();

        return $model;
    }

    /** @param iterable<Model> $models */
    public function saveMany(iterable $models): Collection
    {
        $saved = [];
        foreach ($models as $model) {
            $saved[] = $this->save($model);
        }

        return new Collection($saved);
    }

    /** @param iterable<array<string, mixed>> $records */
    public function createMany(iterable $records): Collection
    {
        $created = [];
        foreach ($records as $attributes) {
            $created[] = $this->create((array)$attributes);
        }

        return new Collection($created);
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

        return [$this->localKey, $query->pluck($this->foreignKey)->all()];
    }

    /**
     * @param array<mixed> $models
     * @return ?array<mixed>
     */
    public function eagerAggregate(array $models, string $field, string $function): ?array
    {
        $keys = array_values(array_unique(array_filter(array_map(fn (Model $model) => $model->getAttribute($this->localKey), $models))));
        if ($keys === []) {
            return [];
        }
        $operator = match ($function) {
            'min' => '$min',
            'max' => '$max',
            'sum' => '$sum',
            'avg' => '$avg',
            'count', 'exists' => '$sum',
            default => null,
        };
        if ($operator === null) {
            return null;
        }
        $expression = in_array($function, ['count', 'exists'], true) ? 1 : '$' . $field;
        $rows = (clone $this->query)
            ->whereIn($this->foreignKey, $keys)
            ->aggregate([['$group' => ['_id' => '$' . $this->foreignKey, 'value' => [$operator => $expression]]]]);
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(string)($row['_id'] ?? '')] = $function === 'exists' ? ((int)($row['value'] ?? 0) > 0) : ($row['value'] ?? null);
        }
        $values = [];
        foreach ($models as $model) {
            $values[(string)$model->getRawKey()] = $grouped[(string)$model->getAttribute($this->localKey)] ?? null;
        }

        return $values;
    }

    /**
     * @param array<mixed> $models
     * @return array<mixed>
     */
    protected function eagerDictionary(array $models): array
    {
        $keys = array_values(array_unique(array_filter(array_map(fn (Model $model) => $model->getAttribute($this->localKey), $models))));
        $results = (clone $this->query)->whereIn($this->foreignKey, $keys)->get();
        $dictionary = [];

        foreach ($results as $result) {
            $dictionary[(string)$result->getAttribute($this->foreignKey)][] = $result;
        }

        return $dictionary;
    }
}
