<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Events;

class CommandExecuted
{
    /**
     * @param array<mixed> $payload
     */
    public function __construct(
        public string $connection,
        public string $database,
        public ?string $collection,
        public string $operation,
        public array $payload,
        public float $time,
    ) {
    }
}
