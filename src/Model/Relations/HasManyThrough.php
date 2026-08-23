<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Relations;

use OpenYam\HyperfMongoDB\Model\Collection;
use OpenYam\HyperfMongoDB\Model\Model;

class HasManyThrough extends Relation
{
    public function __construct(
        private Model $related,
        private Model $through,
        Model $parent,
        private ?string $firstKey = null,
        private ?string $secondKey = null,
        private ?string $localKey = null,
        private ?string $secondLocalKey = null,
    ) {
        parent::__construct($related->newQuery(), $parent);
        $this->firstKey ??= $parent->getForeignKey();
        $this->secondKey ??= $through->getForeignKey();
        $this->localKey ??= $parent->getKeyName();
        $this->secondLocalKey ??= $through->getKeyName();
    }

    public function getResults(): mixed
    {
        $throughIds = $this->through->newQuery()
            ->where($this->firstKey, $this->parent->getAttribute($this->localKey))
            ->pluck($this->secondLocalKey)
            ->all();

        return $throughIds === [] ? new Collection() : (clone $this->query)->whereIn($this->secondKey, $throughIds)->get();
    }

    /**
     * @param array<mixed> $models
     */
    public function eagerLoad(array $models, string $relation): void
    {
        $parentKeys = array_values(array_filter(array_map(fn (Model $model) => $model->getAttribute($this->localKey), $models)));
        $through = $this->through->newQuery()->whereIn($this->firstKey, $parentKeys)->get();
        $throughIds = $through->pluck($this->secondLocalKey)->all();
        $related = $throughIds === [] ? new Collection() : (clone $this->query)->whereIn($this->secondKey, $throughIds)->get();
        $relatedByThrough = $related->groupBy(fn (Model $model) => (string)$model->getAttribute($this->secondKey));
        $throughByParent = $through->groupBy(fn (Model $model) => (string)$model->getAttribute($this->firstKey));

        foreach ($models as $model) {
            $items = [];
            foreach ($throughByParent->get((string)$model->getAttribute($this->localKey), new Collection()) as $intermediate) {
                foreach ($relatedByThrough->get((string)$intermediate->getAttribute($this->secondLocalKey), new Collection()) as $item) {
                    $items[] = $item;
                }
            }
            $model->setRelation($relation, new Collection($items));
        }
    }
}
