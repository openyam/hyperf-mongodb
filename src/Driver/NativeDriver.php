<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Driver;

use Hyperf\Context\Context;
use InvalidArgumentException;
use MongoDB\BSON\ObjectId;
use MongoDB\Driver\BulkWrite;
use MongoDB\Driver\Command;
use MongoDB\Driver\Manager;
use MongoDB\Driver\Query;
use MongoDB\Driver\WriteResult;
use OpenYam\HyperfMongoDB\Contract\DriverInterface;
use OpenYam\HyperfMongoDB\Contract\TransactionalDriverInterface;
use OpenYam\HyperfMongoDB\Exception\TransactionsNotSupportedException;
use OpenYam\HyperfMongoDB\IndexInfo;
use OpenYam\HyperfMongoDB\Result\BulkWriteResult;
use OpenYam\HyperfMongoDB\Result\DeleteResult;
use OpenYam\HyperfMongoDB\Result\InsertManyResult;
use OpenYam\HyperfMongoDB\Result\InsertOneResult;
use OpenYam\HyperfMongoDB\Result\UpdateResult;

final class NativeDriver implements DriverInterface, TransactionalDriverInterface
{
    private Manager $manager;

    /**
     * @param array<mixed> $options
     */
    public function __construct(string $uri, array $options = [])
    {
        $this->manager = new Manager($uri, $options);
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function find(string $database, string $collection, array $filter = [], array $options = []): array
    {
        $cursor = $this->executeQuery($database . '.' . $collection, new Query($filter, $options));
        $cursor->setTypeMap(['root' => 'array', 'document' => 'array', 'array' => 'array']);

        return array_map(static fn (mixed $document): array => (array)$document, $cursor->toArray());
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOne(string $database, string $collection, array $filter = [], array $options = []): ?array
    {
        $documents = $this->find($database, $collection, $filter, array_merge($options, ['limit' => 1]));

        return $documents[0] ?? null;
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndDelete(string $database, string $collection, array $filter, array $options = []): ?array
    {
        return $this->findAndModify($database, $collection, $filter, ['remove' => true], $options);
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndUpdate(string $database, string $collection, array $filter, array $update, array $options = []): ?array
    {
        return $this->findAndModify($database, $collection, $filter, ['update' => $update], $options);
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $replacement
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    public function findOneAndReplace(string $database, string $collection, array $filter, array $replacement, array $options = []): ?array
    {
        return $this->findAndModify($database, $collection, $filter, ['update' => $replacement], $options);
    }

    /**
     * @param array<mixed> $document
     * @param array<mixed> $options
     */
    public function insertOne(string $database, string $collection, array $document, array $options = []): InsertOneResult
    {
        $id = $document['_id'] ?? new ObjectId();
        $document['_id'] = $id;
        $bulk = new BulkWrite($this->bulkOptions($options));
        $bulk->insert($document);
        $result = $this->executeBulkWrite($database . '.' . $collection, $bulk);

        return new InsertOneResult($id, $result->isAcknowledged());
    }

    /**
     * @param array<mixed> $documents
     * @param array<mixed> $options
     */
    public function insertMany(string $database, string $collection, array $documents, array $options = []): InsertManyResult
    {
        $bulk = new BulkWrite($this->bulkOptions($options));
        $ids = [];
        foreach ($documents as $index => $document) {
            $document['_id'] ??= new ObjectId();
            $ids[$index] = $document['_id'];
            $bulk->insert($document);
        }
        $result = $this->executeBulkWrite($database . '.' . $collection, $bulk);

        return new InsertManyResult($ids, $result->isAcknowledged());
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     */
    public function updateMany(string $database, string $collection, array $filter, array $update, array $options = []): UpdateResult
    {
        $bulk = new BulkWrite($this->bulkOptions($options));
        $bulk->update($filter, $update, array_merge($this->updateOptions($options), ['multi' => true]));

        return $this->updateResult($this->executeBulkWrite($database . '.' . $collection, $bulk));
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $update
     * @param array<mixed> $options
     */
    public function updateOne(string $database, string $collection, array $filter, array $update, array $options = []): UpdateResult
    {
        $bulk = new BulkWrite($this->bulkOptions($options));
        $bulk->update($filter, $update, array_merge($this->updateOptions($options), ['multi' => false]));

        return $this->updateResult($this->executeBulkWrite($database . '.' . $collection, $bulk));
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $replacement
     * @param array<mixed> $options
     */
    public function replaceOne(string $database, string $collection, array $filter, array $replacement, array $options = []): UpdateResult
    {
        $bulk = new BulkWrite($this->bulkOptions($options));
        $bulk->update($filter, $replacement, array_merge($this->updateOptions($options), ['multi' => false]));

        return $this->updateResult($this->executeBulkWrite($database . '.' . $collection, $bulk));
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function deleteMany(string $database, string $collection, array $filter, array $options = []): DeleteResult
    {
        $bulk = new BulkWrite($this->bulkOptions($options));
        $bulk->delete($filter, array_merge($this->deleteOptions($options), ['limit' => false]));
        $result = $this->executeBulkWrite($database . '.' . $collection, $bulk);

        return $result->isAcknowledged() ? new DeleteResult((int)$result->getDeletedCount()) : new DeleteResult(0, false);
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function deleteOne(string $database, string $collection, array $filter, array $options = []): DeleteResult
    {
        $bulk = new BulkWrite($this->bulkOptions($options));
        $bulk->delete($filter, array_merge($this->deleteOptions($options), ['limit' => true]));
        $result = $this->executeBulkWrite($database . '.' . $collection, $bulk);

        return $result->isAcknowledged() ? new DeleteResult((int)$result->getDeletedCount()) : new DeleteResult(0, false);
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     */
    public function countDocuments(string $database, string $collection, array $filter = [], array $options = []): int
    {
        $pipeline = [['$match' => $filter]];
        if (isset($options['skip'])) {
            $pipeline[] = ['$skip' => (int)$options['skip']];
        }
        if (isset($options['limit'])) {
            $pipeline[] = ['$limit' => (int)$options['limit']];
        }
        $pipeline[] = ['$count' => 'count'];
        $aggregateOptions = array_intersect_key($options, ['allowDiskUse' => true, 'bypassDocumentValidation' => true, 'collation' => true, 'comment' => true, 'hint' => true, 'maxTimeMS' => true]);
        $result = $this->aggregate($database, $collection, $pipeline, $aggregateOptions);

        return (int)($result[0]['count'] ?? 0);
    }

    /**
     * @param array<mixed> $pipeline
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function aggregate(string $database, string $collection, array $pipeline, array $options = []): array
    {
        $command = array_merge(['aggregate' => $collection, 'pipeline' => $pipeline, 'cursor' => (object)[]], $options);
        $result = $this->command($database, $command);

        return $this->drainCommandCursor($database, $collection, $result);
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function distinct(string $database, string $collection, string $field, array $filter = [], array $options = []): array
    {
        $result = $this->command($database, array_merge(['distinct' => $collection, 'key' => $field, 'query' => $filter], $options));

        return (array)($result['values'] ?? []);
    }

    /**
     * @param array<mixed> $operations
     * @param array<mixed> $options
     */
    public function bulkWrite(string $database, string $collection, array $operations, array $options = []): BulkWriteResult
    {
        $bulk = new BulkWrite($this->bulkOptions($options));
        foreach ($operations as $operation) {
            foreach ($operation as $type => $arguments) {
                $arguments = array_values($arguments);
                match ($type) {
                    'insertOne' => $bulk->insert($arguments[0]),
                    'updateOne' => $bulk->update($arguments[0], $arguments[1], array_merge($this->updateOptions($arguments[2] ?? []), ['multi' => false])),
                    'updateMany' => $bulk->update($arguments[0], $arguments[1], array_merge($this->updateOptions($arguments[2] ?? []), ['multi' => true])),
                    'replaceOne' => $bulk->update($arguments[0], $arguments[1], array_merge($this->updateOptions($arguments[2] ?? []), ['multi' => false])),
                    'deleteOne' => $bulk->delete($arguments[0], array_merge($this->deleteOptions($arguments[1] ?? []), ['limit' => true])),
                    'deleteMany' => $bulk->delete($arguments[0], array_merge($this->deleteOptions($arguments[1] ?? []), ['limit' => false])),
                    default => throw new InvalidArgumentException(sprintf('Unsupported bulk operation [%s].', $type)),
                };
            }
        }

        return $this->bulkResult($this->executeBulkWrite($database . '.' . $collection, $bulk));
    }

    /**
     * @param array<mixed> $keys
     * @param array<mixed> $options
     */
    public function createIndex(string $database, string $collection, array $keys, array $options = []): string
    {
        $name = (string)($options['name'] ?? implode('_', array_map(static fn ($key, $direction): string => $key . '_' . $direction, array_keys($keys), $keys)));
        $index = array_merge(['key' => $keys, 'name' => $name], $options);
        $this->command($database, ['createIndexes' => $collection, 'indexes' => [$index]]);

        return $name;
    }

    /**
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function listIndexes(string $database, string $collection, array $options = []): array
    {
        $result = $this->command($database, array_merge(['listIndexes' => $collection, 'cursor' => (object)[]], $options));

        return array_map(static fn (array $index): IndexInfo => new IndexInfo($index), $this->drainCommandCursor($database, $collection, $result));
    }

    /**
     * @param array<mixed> $options
     */
    public function dropIndex(string $database, string $collection, string $name, array $options = []): void
    {
        $this->command($database, array_merge(['dropIndexes' => $collection, 'index' => $name], $options));
    }

    /**
     * @param array<mixed> $command
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function command(string $database, array $command, array $options = []): array
    {
        $driverVersion = phpversion('mongodb') ?: '1.0.0';
        $options = array_merge($options, $this->executionOptions());
        if ($options === []) {
            $cursor = $this->manager->executeCommand($database, new Command($command));
        } elseif (version_compare($driverVersion, '2.0.0', '>=')) {
            $cursor = $this->manager->executeCommand($database, new Command($command), $options);
        } else {
            $cursor = $this->manager->executeCommand($database, new Command($command), $options['readPreference'] ?? null);
        }
        $cursor->setTypeMap(['root' => 'array', 'document' => 'array', 'array' => 'array']);

        return (array)($cursor->toArray()[0] ?? []);
    }

    /**
     * @param array<mixed> $options
     */
    public function transaction(callable $callback, array $options = []): mixed
    {
        if (version_compare(phpversion('mongodb') ?: '1.0.0', '2.0.0', '<')) {
            throw new TransactionsNotSupportedException('Native transactions require ext-mongodb 2.0 or later.');
        }

        $key = $this->sessionContextKey();
        if (Context::has($key)) {
            return $callback();
        }

        $session = $this->manager->startSession();
        Context::set($key, $session);
        $session->startTransaction($options);

        try {
            $result = $callback();
            $session->commitTransaction();

            return $result;
        } catch (\Throwable $throwable) {
            if ($session->isInTransaction()) {
                $session->abortTransaction();
            }

            throw $throwable;
        } finally {
            Context::destroy($key);
            $session->endSession();
        }
    }

    private function updateResult(WriteResult $result): UpdateResult
    {
        return $result->isAcknowledged()
            ? new UpdateResult((int)$result->getMatchedCount(), (int)$result->getModifiedCount(), $result->getUpsertedIds()[0] ?? null)
            : new UpdateResult(0, 0, null, false);
    }

    private function executeQuery(string $namespace, Query $query): mixed
    {
        return $this->isModernExtension()
            ? $this->manager->executeQuery($namespace, $query, $this->executionOptions())
            : $this->manager->executeQuery($namespace, $query);
    }

    private function executeBulkWrite(string $namespace, BulkWrite $bulk): WriteResult
    {
        return $this->isModernExtension()
            ? $this->manager->executeBulkWrite($namespace, $bulk, $this->executionOptions())
            : $this->manager->executeBulkWrite($namespace, $bulk);
    }

    private function isModernExtension(): bool
    {
        return version_compare(phpversion('mongodb') ?: '1.0.0', '2.0.0', '>=');
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $operation
     * @param array<mixed> $options
     * @return ?array<mixed>
     */
    private function findAndModify(string $database, string $collection, array $filter, array $operation, array $options): ?array
    {
        $mapped = array_intersect_key($options, array_flip(['sort', 'projection', 'upsert', 'arrayFilters', 'collation', 'hint', 'let', 'bypassDocumentValidation', 'maxTimeMS']));
        if (isset($mapped['projection'])) {
            $mapped['fields'] = $mapped['projection'];
            unset($mapped['projection']);
        }
        if (in_array($options['returnDocument'] ?? null, ['after', 1], true)) {
            $mapped['new'] = true;
        }
        $result = $this->command($database, array_merge(['findAndModify' => $collection, 'query' => $filter], $operation, $mapped));
        $value = $result['value'] ?? null;

        return $value === null ? null : (array)$value;
    }

    private function bulkResult(WriteResult $result): BulkWriteResult
    {
        return $result->isAcknowledged()
            ? new BulkWriteResult((int)$result->getInsertedCount(), (int)$result->getMatchedCount(), (int)$result->getModifiedCount(), (int)$result->getDeletedCount(), (int)$result->getUpsertedCount(), $result->getUpsertedIds())
            : new BulkWriteResult(acknowledged: false);
    }

    /**
     * @param array<mixed> $options
     * @return array<mixed>
     */
    private function bulkOptions(array $options): array
    {
        return array_intersect_key($options, ['ordered' => true, 'bypassDocumentValidation' => true, 'comment' => true, 'let' => true]);
    }

    /**
     * @param array<mixed> $options
     * @return array<mixed>
     */
    private function updateOptions(array $options): array
    {
        return array_intersect_key($options, ['upsert' => true, 'arrayFilters' => true, 'collation' => true, 'hint' => true, 'sort' => true]);
    }

    /**
     * @param array<mixed> $options
     * @return array<mixed>
     */
    private function deleteOptions(array $options): array
    {
        return array_intersect_key($options, ['collation' => true, 'hint' => true]);
    }

    /**
     * @return array<mixed>
     */
    private function executionOptions(): array
    {
        $session = Context::get($this->sessionContextKey());

        return $session === null ? [] : ['session' => $session];
    }

    private function sessionContextKey(): string
    {
        return 'mongodb.native.session.' . spl_object_id($this);
    }

    /**
     * @param array<mixed> $result
     * @return array<mixed>
     */
    private function drainCommandCursor(string $database, string $collection, array $result): array
    {
        $cursor = (array)($result['cursor'] ?? []);
        $documents = array_map(static fn (mixed $document): array => (array)$document, (array)($cursor['firstBatch'] ?? []));
        $cursorId = $cursor['id'] ?? 0;
        while ((string)$cursorId !== '0') {
            $next = $this->command($database, ['getMore' => $cursorId, 'collection' => $collection]);
            $cursor = (array)($next['cursor'] ?? []);
            foreach ((array)($cursor['nextBatch'] ?? []) as $document) {
                $documents[] = (array)$document;
            }
            $cursorId = $cursor['id'] ?? 0;
        }

        return $documents;
    }
}
