<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB;

final class IndexInfo
{
    /**
     * @param array<mixed> $document
     */
    public function __construct(private array $document)
    {
    }

    public function getName(): string
    {
        return (string)($this->document['name'] ?? '');
    }

    /**
     * @return array<mixed>
     */
    public function getKey(): array
    {
        return (array)($this->document['key'] ?? []);
    }

    /**
     * @return array<mixed>
     */
    public function toArray(): array
    {
        return $this->document;
    }
}
