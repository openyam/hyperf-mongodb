<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Result;

final class BulkWriteResult
{
    /**
     * @param array<mixed> $upsertedIds
     */
    public function __construct(
        private int $insertedCount = 0,
        private int $matchedCount = 0,
        private int $modifiedCount = 0,
        private int $deletedCount = 0,
        private int $upsertedCount = 0,
        private array $upsertedIds = [],
        private bool $acknowledged = true,
    ) {
    }

    public function getInsertedCount(): int
    {
        return $this->insertedCount;
    }
    public function getMatchedCount(): int
    {
        return $this->matchedCount;
    }
    public function getModifiedCount(): int
    {
        return $this->modifiedCount;
    }
    public function getDeletedCount(): int
    {
        return $this->deletedCount;
    }
    public function getUpsertedCount(): int
    {
        return $this->upsertedCount;
    }
    /**
     * @return array<mixed>
     */
    public function getUpsertedIds(): array
    {
        return $this->upsertedIds;
    }
    public function isAcknowledged(): bool
    {
        return $this->acknowledged;
    }
}
