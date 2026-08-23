<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Driver;

use Hyperf\GoTask\MongoClient\MongoClient;
use OpenYam\HyperfMongoDB\Contract\DriverInterface;
use OpenYam\HyperfMongoDB\IndexInfo;
use OpenYam\HyperfMongoDB\Result\BulkWriteResult;
use OpenYam\HyperfMongoDB\Result\DeleteResult;
use OpenYam\HyperfMongoDB\Result\InsertManyResult;
use OpenYam\HyperfMongoDB\Result\InsertOneResult;
use OpenYam\HyperfMongoDB\Result\UpdateResult;
use Throwable;

final class GoTaskDriver implements DriverInterface
{
    public function __construct(private MongoClient $client)
    {
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function find(string $database, string $collection, array $filter = [], array $options = []): array
    {
        return array_map(static fn (mixed $document): array => (array)$document, (array)$this->collection($database, $collection)->find($filter, $options));
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOne(string $database, string $collection, array $filter = [], array $options = []): ?array
    {
        try {
            $document = (array)$this->collection($database, $collection)->findOne($filter, $options);
        } catch (Throwable $throwable) {
            if (str_contains(strtolower($throwable->getMessage()), 'no documents')) {
                return null;
            }

            throw $throwable;
        }

        return $document === [] ? null : $document;
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndDelete(string $database, string $collection, array $filter, array $options = []): ?array
    {
        return $this->nullableDocument(fn () => $this->collection($database, $collection)->findOneAndDelete($filter, $options));
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndUpdate(string $database, string $collection, array $filter, array $update, array $options = []): ?array
    {
        $options = $this->normalizeFindAndModifyOptions($options);

        return $this->nullableDocument(fn () => $this->collection($database, $collection)->findOneAndUpdate($filter, $update, $options));
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $replacement
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndReplace(string $database, string $collection, array $filter, array $replacement, array $options = []): ?array
    {
        $options = $this->normalizeFindAndModifyOptions($options);

        return $this->nullableDocument(fn () => $this->collection($database, $collection)->findOneAndReplace($filter, $replacement, $options));
    }

    /**
     * @param array<mixed> $document
     * @param array<mixed> $options
     */
    public function insertOne(string $database, string $collection, array $document, array $options = []): InsertOneResult
    {
        return new InsertOneResult($this->collection($database, $collection)->insertOne($document, $options)->getInsertedId());
    }

    /**
     * @param array<mixed> $documents
     * @param array<mixed> $options
     */
    public function insertMany(string $database, string $collection, array $documents, array $options = []): InsertManyResult
    {
        return new InsertManyResult($this->collection($database, $collection)->insertMany($documents, $options)->getInsertedIDs());
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     */
    public function updateMany(string $database, string $collection, array $filter, array $update, array $options = []): UpdateResult
    {
        $result = $this->collection($database, $collection)->updateMany($filter, $update, $options);

        return new UpdateResult($result->getMatchedCount(), $result->getModifiedCount(), $result->getUpsertedId());
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     */
    public function updateOne(string $database, string $collection, array $filter, array $update, array $options = []): UpdateResult
    {
        $result = $this->collection($database, $collection)->updateOne($filter, $update, $options);

        return new UpdateResult($result->getMatchedCount(), $result->getModifiedCount(), $result->getUpsertedId());
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $replacement
     * @param array<mixed> $options
     */
    public function replaceOne(string $database, string $collection, array $filter, array $replacement, array $options = []): UpdateResult
    {
        $result = $this->collection($database, $collection)->replaceOne($filter, $replacement, $options);

        return new UpdateResult($result->getMatchedCount(), $result->getModifiedCount(), $result->getUpsertedId());
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function deleteMany(string $database, string $collection, array $filter, array $options = []): DeleteResult
    {
        return new DeleteResult($this->collection($database, $collection)->deleteMany($filter, $options)->getDeletedCount());
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function deleteOne(string $database, string $collection, array $filter, array $options = []): DeleteResult
    {
        return new DeleteResult($this->collection($database, $collection)->deleteOne($filter, $options)->getDeletedCount());
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function countDocuments(string $database, string $collection, array $filter = [], array $options = []): int
    {
        return $this->collection($database, $collection)->countDocuments($filter, $options);
    }

    /**
     * @param array<mixed> $pipeline
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function aggregate(string $database, string $collection, array $pipeline, array $options = []): array
    {
        return array_map(static fn (mixed $document): array => (array)$document, (array)$this->collection($database, $collection)->aggregate($pipeline, $options));
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function distinct(string $database, string $collection, string $field, array $filter = [], array $options = []): array
    {
        return (array)$this->collection($database, $collection)->distinct($field, $filter, $options);
    }

    /**
     * @param array<mixed> $operations
     * @param array<mixed> $options
     */
    public function bulkWrite(string $database, string $collection, array $operations, array $options = []): BulkWriteResult
    {
        $result = $this->collection($database, $collection)->bulkWrite($operations, $options);

        return new BulkWriteResult($result->getInsertedCount(), $result->getMatchedCount(), $result->getModifiedCount(), $result->getDeletedCount(), $result->getUpsertedCount(), $result->getUpsertedIds());
    }

    /**
     * @param array<mixed> $keys
     * @param array<mixed> $options
     */
    public function createIndex(string $database, string $collection, array $keys, array $options = []): string
    {
        return $this->collection($database, $collection)->createIndex($keys, $options);
    }

    /**
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function listIndexes(string $database, string $collection, array $options = []): array
    {
        return array_map(static fn (object $index): IndexInfo => new IndexInfo([
            'name' => $index->getName(),
            'key' => $index->getKey(),
            'sparse' => $index->isSparse(),
            'unique' => $index->isUnique(),
        ]), (array)$this->collection($database, $collection)->listIndexes([], $options));
    }

    /**
     * @param array<mixed> $options
     */
    public function dropIndex(string $database, string $collection, string $name, array $options = []): void
    {
        $this->collection($database, $collection)->dropIndex($name, $options);
    }

    /**
     * @param array<mixed> $command
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function command(string $database, array $command, array $options = []): array
    {
        return (array)$this->client->database($database)->runCommand($command, $options);
    }

    private function collection(string $database, string $collection): \Hyperf\GoTask\MongoClient\Collection
    {
        return $this->client->database($database)->collection($collection);
    }

    /**
     * @return ?array<mixed>
     */
    private function nullableDocument(callable $callback): ?array
    {
        try {
            $document = (array)$callback();
        } catch (Throwable $throwable) {
            if (str_contains(strtolower($throwable->getMessage()), 'no documents')) {
                return null;
            }

            throw $throwable;
        }

        return $document === [] ? null : $document;
    }

    /**
     * @param array<mixed> $options
     * @return array<mixed>
     */
    private function normalizeFindAndModifyOptions(array $options): array
    {
        if (isset($options['returnDocument']) && is_string($options['returnDocument'])) {
            $options['returnDocument'] = strtolower($options['returnDocument']) === 'after' ? 1 : 0;
        }

        return $options;
    }
}
