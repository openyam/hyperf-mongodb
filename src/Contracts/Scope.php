<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Contracts;

use OpenYam\HyperfMongoDB\Model\Builder;
use OpenYam\HyperfMongoDB\Model\Model;

interface Scope
{
    public function apply(Builder $builder, Model $model): void;
}
