<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Tests\Support;

use Closure;
use MongoDB\BSON\ObjectId;
use OpenYam\HyperfMongoDB\Contract\DriverInterface;
use OpenYam\HyperfMongoDB\Result\BulkWriteResult;
use OpenYam\HyperfMongoDB\Result\DeleteResult;
use OpenYam\HyperfMongoDB\Result\InsertManyResult;
use OpenYam\HyperfMongoDB\Result\InsertOneResult;
use OpenYam\HyperfMongoDB\Result\UpdateResult;

class FakeDriver implements DriverInterface
{
    /** @var array<mixed> */
    public array $documents = [];
    /** @var array<mixed> */
    public array $documentsByCollection = [];
    /** @var array<mixed> */
    public array $lastFilter = [];
    /** @var array<mixed> */
    public array $lastUpdate = [];
    public ?string $lastOperation = null;
    public ?string $lastCollection = null;
    /** @var array<mixed> */
    public array $indexes = [];
    /** @var array<mixed> */
    public array $commands = [];
    public ?Closure $commandHandler = null;

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function find(string $database, string $collection, array $filter = [], array $options = []): array
    {
        $this->lastOperation = 'find';
        $this->lastCollection = $collection;
        $this->lastFilter = $filter;

        return $this->documentsByCollection[$collection] ?? $this->documents;
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOne(string $database, string $collection, array $filter = [], array $options = []): ?array
    {
        $this->lastOperation = 'findOne';
        $this->lastCollection = $collection;
        $this->lastFilter = $filter;

        return ($this->documentsByCollection[$collection] ?? $this->documents)[0] ?? null;
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndDelete(string $database, string $collection, array $filter, array $options = []): ?array
    {
        return array_shift($this->documents);
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndUpdate(string $database, string $collection, array $filter, array $update, array $options = []): ?array
    {
        return $this->findOne($database, $collection, $filter, $options);
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $replacement
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndReplace(string $database, string $collection, array $filter, array $replacement, array $options = []): ?array
    {
        return $this->findOne($database, $collection, $filter, $options);
    }
    /**
     * @param array<mixed> $document
     * @param array<mixed> $options
     */
    public function insertOne(string $database, string $collection, array $document, array $options = []): InsertOneResult
    {
        $this->lastOperation = 'insertOne';
        $this->lastCollection = $collection;
        $document['_id'] ??= new ObjectId();
        $this->documents[] = $document;

        return new InsertOneResult($document['_id']);
    }
    /**
     * @param array<mixed> $documents
     * @param array<mixed> $options
     */
    public function insertMany(string $database, string $collection, array $documents, array $options = []): InsertManyResult
    {
        $ids = [];
        foreach ($documents as $i => $document) {
            $document['_id'] ??= new ObjectId();
            $ids[$i] = $document['_id'];
            $this->documents[] = $document;
        }

        return new InsertManyResult($ids);
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     */
    public function updateMany(string $database, string $collection, array $filter, array $update, array $options = []): UpdateResult
    {
        $this->lastOperation = 'updateMany';
        $this->lastCollection = $collection;
        $this->lastFilter = $filter;
        $this->lastUpdate = $update;

        return new UpdateResult(1, 1);
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     */
    public function updateOne(string $database, string $collection, array $filter, array $update, array $options = []): UpdateResult
    {
        return $this->updateMany($database, $collection, $filter, $update, $options);
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $replacement
     * @param array<mixed> $options
     */
    public function replaceOne(string $database, string $collection, array $filter, array $replacement, array $options = []): UpdateResult
    {
        return $this->updateMany($database, $collection, $filter, $replacement, $options);
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function deleteMany(string $database, string $collection, array $filter, array $options = []): DeleteResult
    {
        $this->lastOperation = 'deleteMany';
        $this->lastCollection = $collection;
        $this->lastFilter = $filter;

        return new DeleteResult(1);
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function deleteOne(string $database, string $collection, array $filter, array $options = []): DeleteResult
    {
        return $this->deleteMany($database, $collection, $filter, $options);
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function countDocuments(string $database, string $collection, array $filter = [], array $options = []): int
    {
        return count($this->documents);
    }
    /**
     * @param array<mixed> $pipeline
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function aggregate(string $database, string $collection, array $pipeline, array $options = []): array
    {
        return $this->documents;
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function distinct(string $database, string $collection, string $field, array $filter = [], array $options = []): array
    {
        return array_values(array_unique(array_column($this->documents, $field)));
    }
    /**
     * @param array<mixed> $operations
     * @param array<mixed> $options
     */
    public function bulkWrite(string $database, string $collection, array $operations, array $options = []): BulkWriteResult
    {
        return new BulkWriteResult();
    }
    /**
     * @param array<mixed> $keys
     * @param array<mixed> $options
     */
    public function createIndex(string $database, string $collection, array $keys, array $options = []): string
    {
        return (string)($options['name'] ?? 'index');
    }
    /**
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function listIndexes(string $database, string $collection, array $options = []): array
    {
        return $this->indexes;
    }
    /**
     * @param array<mixed> $options
     */
    public function dropIndex(string $database, string $collection, string $name, array $options = []): void
    {
    }
    /**
     * @param array<mixed> $command
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function command(string $database, array $command, array $options = []): array
    {
        $this->commands[] = ['database' => $database, 'command' => $command, 'options' => $options];
        if ($this->commandHandler !== null) {
            return ($this->commandHandler)($database, $command, $options);
        }

        return ['ok' => 1.0];
    }
}
