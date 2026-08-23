<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Result;

final class UpdateResult
{
    public function __construct(
        private int $matchedCount,
        private int $modifiedCount,
        private mixed $upsertedId = null,
        private bool $acknowledged = true,
    ) {
    }

    public function getMatchedCount(): int
    {
        return $this->matchedCount;
    }

    public function getModifiedCount(): int
    {
        return $this->modifiedCount;
    }

    public function getUpsertedId(): mixed
    {
        return $this->upsertedId;
    }

    public function getUpsertedCount(): int
    {
        return $this->upsertedId === null ? 0 : 1;
    }

    public function isAcknowledged(): bool
    {
        return $this->acknowledged;
    }
}
