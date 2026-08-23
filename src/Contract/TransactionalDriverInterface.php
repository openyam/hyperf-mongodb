<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Contract;

interface TransactionalDriverInterface
{
    /**
     * @param array<mixed> $options
     */
    public function transaction(callable $callback, array $options = []): mixed;
}
