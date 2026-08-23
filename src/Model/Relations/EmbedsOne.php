<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Relations;

use OpenYam\HyperfMongoDB\Model\Model;

class EmbedsOne extends Relation
{
    public function __construct(private Model $embedded, Model $parent, private string $field)
    {
        parent::__construct($embedded->newQuery(), $parent);
    }

    public function getResults(): ?Model
    {
        $value = $this->parent->getAttribute($this->field);

        return is_array($value) ? $this->embedded->newFromBuilder($value) : null;
    }

    /**
     * @param array<mixed> $model
     */
    public function associate(array|Model $model): Model
    {
        return $this->parent->setAttribute($this->field, $model instanceof Model ? $model->getAttributes() : $model);
    }

    /**
     * @param array<mixed> $models
     */
    public function eagerLoad(array $models, string $relation): void
    {
        foreach ($models as $model) {
            $value = $model->getAttribute($this->field);
            $model->setRelation($relation, is_array($value) ? $this->embedded->newFromBuilder($value) : null);
        }
    }
}
