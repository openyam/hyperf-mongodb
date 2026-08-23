<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model;

use Hyperf\Collection\Collection as BaseCollection;

/** @extends BaseCollection<array-key, Model> */
final class Collection extends BaseCollection
{
    /**
     * @return array<mixed>
     */
    public function modelKeys(): array
    {
        return $this->map(fn (Model $model) => $model->getKey())->all();
    }

    public function find(mixed $key, mixed $default = null): mixed
    {
        if ($key instanceof Model) {
            $key = $key->getKey();
        }

        return $this->first(fn (Model $model) => $model->getKey() == $key, $default);
    }

    /**
     * @param array<mixed> $with
     */
    public function fresh(array|string $with = []): static
    {
        if ($this->isEmpty()) {
            return new self();
        }
        $model = $this->first();
        $query = $model->newQuery()->whereKey($this->modelKeys());
        if ($with !== []) {
            $query->with($with);
        }
        $fresh = $query->get()->keyBy(fn (Model $item) => (string)$item->getKey());

        return new self($this->map(fn (Model $item) => $fresh[(string)$item->getKey()] ?? null)->filter()->values());
    }

    /**
     * @param array<mixed> $relations
     */
    public function load(array|string $relations): static
    {
        if ($this->isEmpty()) {
            return $this;
        }

        $relations = is_array($relations) ? $relations : func_get_args();
        $this->first()->newQuery()->with($relations)->eagerLoadRelations($this->all());

        return $this;
    }

    /**
     * @param array<mixed> $relations
     */
    public function loadMissing(array|string $relations): static
    {
        $relations = is_array($relations) ? $relations : func_get_args();

        foreach ($relations as $relation) {
            if ($this->contains(fn (Model $model) => ! $model->relationLoaded($relation))) {
                $this->load($relation);
            }
        }

        return $this;
    }

    /**
     * @param array<mixed> $attributes
     */
    public function makeHidden(array|string $attributes): static
    {
        return $this->each(fn (Model $model) => $model->makeHidden($attributes));
    }

    /**
     * @param array<mixed> $attributes
     */
    public function makeVisible(array|string $attributes): static
    {
        return $this->each(fn (Model $model) => $model->makeVisible($attributes));
    }

    /**
     * @param array<mixed> $attributes
     */
    public function append(array|string $attributes): static
    {
        return $this->each(fn (Model $model) => $model->append($attributes));
    }
}
