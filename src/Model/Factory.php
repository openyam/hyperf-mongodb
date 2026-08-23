<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model;

class Factory
{
    /** @var array<mixed> */
    private array $states = [];

    /** @var array<mixed> */
    private array $afterMaking = [];

    /** @var array<mixed> */
    private array $afterCreating = [];

    private int $count = 1;

    /** @var array<mixed> */
    private array $sequence = [];

    /** @param callable():array<string, mixed> $definition */
    public function __construct(private string $model, private $definition)
    {
    }

    /**
     * @param array<mixed> $state
     */
    public function state(array|callable $state): static
    {
        $clone = clone $this;
        $clone->states[] = $state;

        return $clone;
    }

    public function count(int $count): static
    {
        $clone = clone $this;
        $clone->count = max(0, $count);

        return $clone;
    }

    /**
     * @param array<mixed> $sequence
     */
    public function sequence(array ...$sequence): static
    {
        $clone = clone $this;
        $clone->sequence = count($sequence) === 1 && array_is_list($sequence[0]) ? $sequence[0] : $sequence;

        return $clone;
    }

    public function afterMaking(callable $callback): static
    {
        $clone = clone $this;
        $clone->afterMaking[] = $callback;

        return $clone;
    }

    public function afterCreating(callable $callback): static
    {
        $clone = clone $this;
        $clone->afterCreating[] = $callback;

        return $clone;
    }

    /**
     * @param array<mixed> $attributes
     */
    public function make(array $attributes = [], ?int $count = null): Model|Collection
    {
        $count ??= $this->count;
        $models = [];

        for ($i = 0; $i < $count; ++$i) {
            $values = ($this->definition)();

            foreach ($this->states as $state) {
                $values = array_merge($values, is_callable($state) ? $state($values) : $state);
            }
            if ($this->sequence !== []) {
                $values = array_merge($values, $this->sequence[$i % count($this->sequence)]);
            }
            /** @var Model $model */
            $model = new $this->model(array_merge($values, $attributes));

            foreach ($this->afterMaking as $callback) {
                $callback($model);
            }
            $models[] = $model;
        }

        return $count === 1 ? $models[0] : new Collection($models);
    }

    /**
     * @param array<mixed> $attributes
     */
    public function create(array $attributes = [], ?int $count = null): Model|Collection
    {
        $models = $this->make($attributes, $count);

        foreach ($models instanceof Collection ? $models : [$models] as $model) {
            $model->save();

            foreach ($this->afterCreating as $callback) {
                $callback($model);
            }
        }

        return $models;
    }
}
