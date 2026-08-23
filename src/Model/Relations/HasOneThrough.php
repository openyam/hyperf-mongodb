<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Relations;

use OpenYam\HyperfMongoDB\Model\Model;

class HasOneThrough extends HasManyThrough
{
    public function getResults(): ?Model
    {
        return parent::getResults()->first();
    }

    /**
     * @param array<mixed> $models
     */
    public function eagerLoad(array $models, string $relation): void
    {
        parent::eagerLoad($models, $relation);

        foreach ($models as $model) {
            $model->setRelation($relation, $model->getRelation($relation)?->first());
        }
    }
}
