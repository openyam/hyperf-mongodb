<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Result;

final class InsertManyResult
{
    /**
     * @param array<mixed> $insertedIds
     */
    public function __construct(private array $insertedIds, private bool $acknowledged = true)
    {
    }

    /**
     * @return array<mixed>
     */
    public function getInsertedIds(): array
    {
        return $this->insertedIds;
    }

    public function getInsertedCount(): int
    {
        return count($this->insertedIds);
    }

    public function isAcknowledged(): bool
    {
        return $this->acknowledged;
    }
}
