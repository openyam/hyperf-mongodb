<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Result;

final class InsertOneResult
{
    public function __construct(private mixed $insertedId, private bool $acknowledged = true)
    {
    }

    public function getInsertedId(): mixed
    {
        return $this->insertedId;
    }

    public function isAcknowledged(): bool
    {
        return $this->acknowledged;
    }
}
