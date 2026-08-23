<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Events;

use Throwable;

final class CommandFailed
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
        public Throwable $exception,
    ) {
    }
}
