<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Contracts;

use OpenYam\HyperfMongoDB\Model\Model;

interface CastsAttributes
{
    /**
     * @param array<mixed> $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed;

    /**
     * @param array<mixed> $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): mixed;
}
