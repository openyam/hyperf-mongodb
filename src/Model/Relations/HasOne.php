<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Relations;

class HasOne extends HasOneOrMany
{
    public function getResults(): mixed
    {
        return (clone $this->query)->where($this->foreignKey, $this->parent->getAttribute($this->localKey))->first();
    }

    /**
     * @param array<mixed> $models
     */
    public function eagerLoad(array $models, string $relation): void
    {
        $dictionary = $this->eagerDictionary($models);

        foreach ($models as $model) {
            $model->setRelation($relation, $dictionary[(string)$model->getAttribute($this->localKey)][0] ?? null);
        }
    }
}
