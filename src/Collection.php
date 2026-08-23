<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB;

use OpenYam\HyperfMongoDB\Contract\DriverInterface;
use OpenYam\HyperfMongoDB\Events\CommandExecuted;
use OpenYam\HyperfMongoDB\Events\CommandExecuting;
use OpenYam\HyperfMongoDB\Events\CommandFailed;
use OpenYam\HyperfMongoDB\Events\SlowCommandExecuted;
use OpenYam\HyperfMongoDB\Result\BulkWriteResult;
use OpenYam\HyperfMongoDB\Result\DeleteResult;
use OpenYam\HyperfMongoDB\Result\InsertManyResult;
use OpenYam\HyperfMongoDB\Result\InsertOneResult;
use OpenYam\HyperfMongoDB\Result\UpdateResult;
use OpenYam\HyperfMongoDB\Support\CommandSanitizer;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

final class Collection
{
    public function __construct(
        private DriverInterface $driver,
        private string $database,
        private string $name,
        private string $connection = 'default',
        private ?EventDispatcherInterface $dispatcher = null,
        private float $slowQueryThreshold = 0,
    ) {
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function find(array $filter = [], array $options = []): array
    {
        return $this->execute('find', ['filter' => $filter, 'options' => $options], fn () => $this->driver->find($this->database, $this->name, $filter, $options));
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOne(array $filter = [], array $options = []): ?array
    {
        return $this->execute('findOne', ['filter' => $filter, 'options' => $options], fn () => $this->driver->findOne($this->database, $this->name, $filter, $options));
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndDelete(array $filter, array $options = []): ?array
    {
        return $this->execute('findOneAndDelete', ['filter' => $filter, 'options' => $options], fn () => $this->driver->findOneAndDelete($this->database, $this->name, $filter, $options));
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndUpdate(array $filter, array $update, array $options = []): ?array
    {
        return $this->execute('findOneAndUpdate', ['filter' => $filter, 'update' => $update, 'options' => $options], fn () => $this->driver->findOneAndUpdate($this->database, $this->name, $filter, $update, $options));
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $replacement
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndReplace(array $filter, array $replacement, array $options = []): ?array
    {
        return $this->execute('findOneAndReplace', ['filter' => $filter, 'replacement' => $replacement, 'options' => $options], fn () => $this->driver->findOneAndReplace($this->database, $this->name, $filter, $replacement, $options));
    }
    /**
     * @param array<mixed> $document
     * @param array<mixed> $options
     */
    public function insertOne(array $document, array $options = []): InsertOneResult
    {
        return $this->execute('insertOne', ['document' => $document, 'options' => $options], fn () => $this->driver->insertOne($this->database, $this->name, $document, $options));
    }
    /**
     * @param array<mixed> $documents
     * @param array<mixed> $options
     */
    public function insertMany(array $documents, array $options = []): InsertManyResult
    {
        return $this->execute('insertMany', ['documents' => $documents, 'options' => $options], fn () => $this->driver->insertMany($this->database, $this->name, $documents, $options));
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     */
    public function updateMany(array $filter, array $update, array $options = []): UpdateResult
    {
        return $this->execute('updateMany', ['filter' => $filter, 'update' => $update, 'options' => $options], fn () => $this->driver->updateMany($this->database, $this->name, $filter, $update, $options));
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     */
    public function updateOne(array $filter, array $update, array $options = []): UpdateResult
    {
        return $this->execute('updateOne', ['filter' => $filter, 'update' => $update, 'options' => $options], fn () => $this->driver->updateOne($this->database, $this->name, $filter, $update, $options));
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $replacement
     * @param array<mixed> $options
     */
    public function replaceOne(array $filter, array $replacement, array $options = []): UpdateResult
    {
        return $this->execute('replaceOne', ['filter' => $filter, 'replacement' => $replacement, 'options' => $options], fn () => $this->driver->replaceOne($this->database, $this->name, $filter, $replacement, $options));
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function deleteMany(array $filter, array $options = []): DeleteResult
    {
        return $this->execute('deleteMany', ['filter' => $filter, 'options' => $options], fn () => $this->driver->deleteMany($this->database, $this->name, $filter, $options));
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function deleteOne(array $filter, array $options = []): DeleteResult
    {
        return $this->execute('deleteOne', ['filter' => $filter, 'options' => $options], fn () => $this->driver->deleteOne($this->database, $this->name, $filter, $options));
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function countDocuments(array $filter = [], array $options = []): int
    {
        return $this->execute('countDocuments', ['filter' => $filter, 'options' => $options], fn () => $this->driver->countDocuments($this->database, $this->name, $filter, $options));
    }
    /**
     * @param array<mixed> $pipeline
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function aggregate(array $pipeline, array $options = []): array
    {
        return $this->execute('aggregate', ['pipeline' => $pipeline, 'options' => $options], fn () => $this->driver->aggregate($this->database, $this->name, $pipeline, $options));
    }
    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function distinct(string $field, array $filter = [], array $options = []): array
    {
        return $this->execute('distinct', ['field' => $field, 'filter' => $filter, 'options' => $options], fn () => $this->driver->distinct($this->database, $this->name, $field, $filter, $options));
    }
    /**
     * @param array<mixed> $operations
     * @param array<mixed> $options
     */
    public function bulkWrite(array $operations, array $options = []): BulkWriteResult
    {
        return $this->execute('bulkWrite', ['operations' => $operations, 'options' => $options], fn () => $this->driver->bulkWrite($this->database, $this->name, $operations, $options));
    }
    /**
     * @param array<mixed> $keys
     * @param array<mixed> $options
     */
    public function createIndex(array $keys, array $options = []): string
    {
        return $this->execute('createIndex', ['keys' => $keys, 'options' => $options], fn () => $this->driver->createIndex($this->database, $this->name, $keys, $options));
    }
    /**
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function listIndexes(array $options = []): array
    {
        return $this->execute('listIndexes', ['options' => $options], fn () => $this->driver->listIndexes($this->database, $this->name, $options));
    }
    /**
     * @param array<mixed> $options
     */
    public function dropIndex(string $name, array $options = []): void
    {
        $this->execute('dropIndex', ['name' => $name, 'options' => $options], fn () => $this->driver->dropIndex($this->database, $this->name, $name, $options));
    }

    /**
     * @param array<mixed> $payload
     */
    private function execute(string $operation, array $payload, callable $callback): mixed
    {
        $payload = CommandSanitizer::sanitize($payload);
        $this->dispatcher?->dispatch(new CommandExecuting($this->connection, $this->database, $this->name, $operation, $payload));
        $started = hrtime(true);

        try {
            $result = $callback();
            $time = (hrtime(true) - $started) / 1_000_000;
            $this->dispatcher?->dispatch(new CommandExecuted($this->connection, $this->database, $this->name, $operation, $payload, $time));
            if ($this->slowQueryThreshold > 0 && $time >= $this->slowQueryThreshold) {
                $this->dispatcher?->dispatch(new SlowCommandExecuted($this->connection, $this->database, $this->name, $operation, $payload, $time));
            }

            return $result;
        } catch (Throwable $throwable) {
            $this->dispatcher?->dispatch(new CommandFailed($this->connection, $this->database, $this->name, $operation, $payload, (hrtime(true) - $started) / 1_000_000, $throwable));

            throw $throwable;
        }
    }
}
