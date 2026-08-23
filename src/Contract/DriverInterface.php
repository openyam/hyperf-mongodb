<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Contract;

use OpenYam\HyperfMongoDB\Result\BulkWriteResult;
use OpenYam\HyperfMongoDB\Result\DeleteResult;
use OpenYam\HyperfMongoDB\Result\InsertManyResult;
use OpenYam\HyperfMongoDB\Result\InsertOneResult;
use OpenYam\HyperfMongoDB\Result\UpdateResult;

interface DriverInterface
{
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function find(string $database, string $collection, array $filter = [], array $options = []): array;

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOne(string $database, string $collection, array $filter = [], array $options = []): ?array;

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndDelete(string $database, string $collection, array $filter, array $options = []): ?array;

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndUpdate(string $database, string $collection, array $filter, array $update, array $options = []): ?array;

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $replacement
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndReplace(string $database, string $collection, array $filter, array $replacement, array $options = []): ?array;

    /**
     * @param array<mixed> $document
     * @param array<mixed> $options
     */
    public function insertOne(string $database, string $collection, array $document, array $options = []): InsertOneResult;

    /**
     * @param array<mixed> $documents
     * @param array<mixed> $options
     */
    public function insertMany(string $database, string $collection, array $documents, array $options = []): InsertManyResult;

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     */
    public function updateMany(string $database, string $collection, array $filter, array $update, array $options = []): UpdateResult;

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     */
    public function updateOne(string $database, string $collection, array $filter, array $update, array $options = []): UpdateResult;

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $replacement
     * @param array<mixed> $options
     */
    public function replaceOne(string $database, string $collection, array $filter, array $replacement, array $options = []): UpdateResult;

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function deleteMany(string $database, string $collection, array $filter, array $options = []): DeleteResult;

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function deleteOne(string $database, string $collection, array $filter, array $options = []): DeleteResult;

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function countDocuments(string $database, string $collection, array $filter = [], array $options = []): int;

    /**
     * @param array<mixed> $pipeline
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function aggregate(string $database, string $collection, array $pipeline, array $options = []): array;

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function distinct(string $database, string $collection, string $field, array $filter = [], array $options = []): array;

    /**
     * @param array<mixed> $operations
     * @param array<mixed> $options
     */
    public function bulkWrite(string $database, string $collection, array $operations, array $options = []): BulkWriteResult;

    /**
     * @param array<mixed> $keys
     * @param array<mixed> $options
     */
    public function createIndex(string $database, string $collection, array $keys, array $options = []): string;

    /**
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function listIndexes(string $database, string $collection, array $options = []): array;

    /**
     * @param array<mixed> $options
     */
    public function dropIndex(string $database, string $collection, string $name, array $options = []): void;

    /**
     * @param array<mixed> $command
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function command(string $database, array $command, array $options = []): array;
}
