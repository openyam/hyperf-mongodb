<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Result;

final class DeleteResult
{
    public function __construct(private int $deletedCount, private bool $acknowledged = true)
    {
    }

    public function getDeletedCount(): int
    {
        return $this->deletedCount;
    }

    public function isAcknowledged(): bool
    {
        return $this->acknowledged;
    }
}
