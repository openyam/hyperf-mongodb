<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Relations;

use OpenYam\HyperfMongoDB\Model\Model;

class MorphTo extends Relation
{
    /** @var array<mixed> */
    private static array $morphMap = [];

    public function __construct(Model $parent, private string $morphType, private string $foreignKey)
    {
        parent::__construct($parent->newQuery(), $parent);
    }

    /**
     * @param array<mixed> $map
     */
    public static function morphMap(array $map): void
    {
        self::$morphMap = array_merge(self::$morphMap, $map);
    }

    public function getResults(): ?Model
    {
        $type = $this->parent->getAttribute($this->morphType);
        $class = self::$morphMap[$type] ?? $type;
        if (! is_string($class) || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        return $class::find($this->parent->getAttribute($this->foreignKey));
    }

    /**
     * @param array<mixed> $models
     */
    public function eagerLoad(array $models, string $relation): void
    {
        $groups = [];
        foreach ($models as $model) {
            $type = $model->getAttribute($this->morphType);
            $class = self::$morphMap[$type] ?? $type;
            if (is_string($class) && is_subclass_of($class, Model::class)) {
                $groups[$class][] = $model;
            } else {
                $model->setRelation($relation, null);
            }
        }

        foreach ($groups as $class => $parents) {
            $ids = array_values(array_filter(array_map(fn (Model $model) => $model->getAttribute($this->foreignKey), $parents)));
            $instance = new $class();
            $related = $instance->newQuery()->whereKey($ids)->get()->keyBy(fn (Model $model) => (string)$model->getRawKey());
            foreach ($parents as $parent) {
                $parent->setRelation($relation, $related[(string)$parent->getAttribute($this->foreignKey)] ?? null);
            }
        }
    }
}
