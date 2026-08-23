<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Tests\Integration;

use OpenYam\HyperfMongoDB\Connection;
use OpenYam\HyperfMongoDB\Driver\NativeDriver;
use OpenYam\HyperfMongoDB\GridFSBucket;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class NativeDriverTest extends TestCase
{
    private NativeDriver $driver;
    private string $database = 'hyperf_mongodb_test';
    private string $collection;
    private ?string $bucket = null;

    protected function setUp(): void
    {
        $uri = getenv('MONGODB_URI');
        if (! is_string($uri) || $uri === '') {
            self::markTestSkipped('MONGODB_URI is not configured.');
        }
        $this->driver = new NativeDriver($uri);
        $this->collection = 'records_' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        if (isset($this->driver, $this->collection)) {
            try {
                $this->driver->command($this->database, ['drop' => $this->collection]);
            } catch (\Throwable) {
            }
            if ($this->bucket !== null) {
                foreach ([$this->bucket . '.files', $this->bucket . '.chunks'] as $collection) {
                    try {
                        $this->driver->command($this->database, ['drop' => $collection]);
                    } catch (\Throwable) {
                    }
                }
            }
        }
    }

    public function testCrudAggregateAndIndexes(): void
    {
        $insert = $this->driver->insertOne($this->database, $this->collection, ['name' => 'Ada', 'age' => 42]);
        self::assertNotNull($insert->getInsertedId());
        self::assertSame(1, $this->driver->countDocuments($this->database, $this->collection, ['age' => ['$gte' => 40]]));

        $update = $this->driver->updateOne($this->database, $this->collection, ['name' => 'Ada'], ['$set' => ['active' => true]]);
        self::assertSame(1, $update->getModifiedCount());
        self::assertTrue($this->driver->findOne($this->database, $this->collection, ['name' => 'Ada'])['active']);

        self::assertSame('name_1', $this->driver->createIndex($this->database, $this->collection, ['name' => 1]));
        self::assertNotEmpty($this->driver->listIndexes($this->database, $this->collection));
        self::assertSame(['Ada'], $this->driver->distinct($this->database, $this->collection, 'name'));
        self::assertSame([['_id' => true, 'count' => 1]], $this->driver->aggregate($this->database, $this->collection, [
            ['$group' => ['_id' => '$active', 'count' => ['$sum' => 1]]],
        ]));
        $this->driver->dropIndex($this->database, $this->collection, 'name_1');
        self::assertSame(1, $this->driver->deleteMany($this->database, $this->collection, ['active' => true])->getDeletedCount());
    }

    public function testBulkWriteAndResultCounts(): void
    {
        $result = $this->driver->bulkWrite($this->database, $this->collection, [
            ['insertOne' => [['name' => 'Ada']]],
            ['insertOne' => [['name' => 'Grace']]],
            ['updateOne' => [['name' => 'Ada'], ['$set' => ['active' => true]]]],
            ['deleteOne' => [['name' => 'Grace']]],
        ]);

        self::assertTrue($result->isAcknowledged());
        self::assertSame(2, $result->getInsertedCount());
        self::assertSame(1, $result->getMatchedCount());
        self::assertSame(1, $result->getModifiedCount());
        self::assertSame(1, $result->getDeletedCount());
    }

    public function testFindAndModifyOperations(): void
    {
        $this->driver->insertOne($this->database, $this->collection, ['name' => 'Ada', 'score' => 1]);
        $updated = $this->driver->findOneAndUpdate($this->database, $this->collection, ['name' => 'Ada'], ['$inc' => ['score' => 1]], ['returnDocument' => 'after']);
        self::assertSame(2, $updated['score']);
        $replaced = $this->driver->findOneAndReplace($this->database, $this->collection, ['name' => 'Ada'], ['name' => 'Grace'], ['returnDocument' => 'after']);
        self::assertSame('Grace', $replaced['name']);
        self::assertSame('Grace', $this->driver->findOneAndDelete($this->database, $this->collection, ['name' => 'Grace'])['name']);
        self::assertNull($this->driver->findOne($this->database, $this->collection));
    }

    #[Group('transactions')]
    public function testTransactionCommitAndRollback(): void
    {
        if (version_compare(phpversion('mongodb') ?: '1.0.0', '2.0.0', '<')) {
            self::markTestSkipped('Transactions require ext-mongodb 2.0 or later.');
        }
        $uri = getenv('MONGODB_REPLICA_SET_URI');
        if (! is_string($uri) || $uri === '') {
            self::markTestSkipped('MONGODB_REPLICA_SET_URI is not configured.');
        }
        $driver = new NativeDriver($uri);
        $driver->transaction(fn () => $driver->transaction(fn () => $driver->insertOne($this->database, $this->collection, ['state' => 'committed'])));
        self::assertSame(1, $driver->countDocuments($this->database, $this->collection, ['state' => 'committed']));

        try {
            $driver->transaction(function () use ($driver): void {
                $driver->insertOne($this->database, $this->collection, ['state' => 'rolled-back']);

                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        self::assertSame(0, $driver->countDocuments($this->database, $this->collection, ['state' => 'rolled-back']));
    }

    public function testGridFsRoundTrip(): void
    {
        $this->bucket = 'fs_' . bin2hex(random_bytes(6));
        $bucket = new GridFSBucket(new Connection('native', $this->database, $this->driver), $this->bucket, 4);
        $source = fopen('php://temp', 'w+b');
        fwrite($source, 'hello mongodb');
        rewind($source);
        $id = $bucket->uploadFromStream('greeting.txt', $source, ['metadata' => ['kind' => 'test']]);

        $destination = fopen('php://temp', 'w+b');
        $bucket->downloadToStream($id, $destination);
        rewind($destination);
        self::assertSame('hello mongodb', stream_get_contents($destination));
        $bucket->rename($id, 'renamed.txt');
        self::assertSame('renamed.txt', $bucket->find(['_id' => $id])[0]['filename']);
        $bucket->delete($id);
        self::assertSame([], $bucket->find(['_id' => $id]));
    }
}
