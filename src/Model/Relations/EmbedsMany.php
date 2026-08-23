<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Relations;

use OpenYam\HyperfMongoDB\Model\Collection;
use OpenYam\HyperfMongoDB\Model\Model;

class EmbedsMany extends Relation
{
    public function __construct(private Model $embedded, Model $parent, private string $field)
    {
        parent::__construct($embedded->newQuery(), $parent);
    }

    public function getResults(): Collection
    {
        return $this->hydrate((array)$this->parent->getAttribute($this->field));
    }

    /**
     * @param array<mixed> $model
     */
    public function push(array|Model $model): Model
    {
        $values = (array)$this->parent->getAttribute($this->field);
        $values[] = $model instanceof Model ? $model->getAttributes() : $model;

        return $this->parent->setAttribute($this->field, $values);
    }

    /**
     * @param array<mixed> $models
     */
    public function eagerLoad(array $models, string $relation): void
    {
        foreach ($models as $model) {
            $model->setRelation($relation, $this->hydrate((array)$model->getAttribute($this->field)));
        }
    }

    /**
     * @param array<mixed> $documents
     */
    private function hydrate(array $documents): Collection
    {
        return new Collection(array_map(fn ($document) => $this->embedded->newFromBuilder((array)$document), $documents));
    }
}
