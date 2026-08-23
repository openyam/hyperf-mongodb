<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Relations;

use OpenYam\HyperfMongoDB\Model\Collection;

class HasMany extends HasOneOrMany
{
    public function getResults(): Collection
    {
        return (clone $this->query)->where($this->foreignKey, $this->parent->getAttribute($this->localKey))->get();
    }

    /**
     * @param array<mixed> $models
     */
    public function eagerLoad(array $models, string $relation): void
    {
        $dictionary = $this->eagerDictionary($models);

        foreach ($models as $model) {
            $model->setRelation($relation, new Collection($dictionary[(string)$model->getAttribute($this->localKey)] ?? []));
        }
    }
}
