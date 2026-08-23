<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Tests\Unit;

use Hyperf\Config\Config;
use MongoDB\BSON\UTCDateTime;
use OpenYam\HyperfMongoDB\DatabaseManager;
use OpenYam\HyperfMongoDB\Exception\UnsafeWriteException;
use OpenYam\HyperfMongoDB\Model\Builder;
use OpenYam\HyperfMongoDB\Tests\Support\FakeDriver;
use OpenYam\HyperfMongoDB\Tests\Support\TestModel;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class BuilderTest extends TestCase
{
    public function testCompilesNestedMongoFilter(): void
    {
        $builder = new Builder(new TestModel(), $this->manager(new FakeDriver()));
        $filter = $builder->where('age', '>=', 18)->orWhere(fn (Builder $query) => $query->where('active', true)->whereIn('name', ['a', 'b']))->compileFilter();
        self::assertSame(['$or' => [['age' => ['$gte' => 18]], ['$and' => [['active' => true], ['name' => ['$in' => ['a', 'b']]]]]]], $filter);
    }

    public function testRejectsUnfilteredWrites(): void
    {
        $this->expectException(UnsafeWriteException::class);
        (new Builder(new TestModel(), $this->manager(new FakeDriver())))->delete();
    }

    public function testHydratesModelsThroughDriverBoundary(): void
    {
        $driver = new FakeDriver();
        $driver->documents = [['_id' => '64b64c7f0000000000000001', 'name' => 'Ada', 'age' => '42']];
        $model = (new Builder(new TestModel(), $this->manager($driver)))->first();
        self::assertInstanceOf(TestModel::class, $model);
        self::assertSame(42, $model->getAttribute('age'));
    }

    public function testFirstReturnsNullForMissingDocument(): void
    {
        $model = (new Builder(new TestModel(), $this->manager(new FakeDriver())))->first();
        self::assertNull($model);
    }

    public function testSoftDeleteUsesUpdateAndForceDeleteUsesDelete(): void
    {
        $driver = new FakeDriver();
        (new Builder(new TestModel(), $this->manager($driver)))->where('active', true)->delete();
        self::assertSame('updateMany', $driver->lastOperation);
        self::assertInstanceOf(UTCDateTime::class, $driver->lastUpdate['$set']['deleted_at']);
        self::assertInstanceOf(UTCDateTime::class, $driver->lastUpdate['$set']['updated_at']);

        (new Builder(new TestModel(), $this->manager($driver)))->where('active', true)->forceDelete();
        self::assertSame('deleteMany', $driver->lastOperation);
    }

    public function testBuilderUpdateAddsUpdatedAt(): void
    {
        $driver = new FakeDriver();
        (new Builder(new TestModel(), $this->manager($driver)))->where('active', true)->update(['name' => 'Grace']);
        self::assertSame('Grace', $driver->lastUpdate['$set']['name']);
        self::assertInstanceOf(UTCDateTime::class, $driver->lastUpdate['$set']['updated_at']);
    }

    public function testCommonCompatibilityHelpers(): void
    {
        $driver = new FakeDriver();
        $driver->documents = [['_id' => '64b64c7f0000000000000001', 'name' => 'Ada']];
        $builder = new Builder(new TestModel(), $this->manager($driver));
        self::assertSame('Ada', $builder->clone()->latest()->valueOrFail('name'));
        self::assertInstanceOf(TestModel::class, $builder->findOrNew('missing'));
        self::assertEquals(['_id' => ['$ne' => new \MongoDB\BSON\ObjectId('64b64c7f0000000000000001')]], $builder->clone()->whereKeyNot('64b64c7f0000000000000001')->compileFilter());
    }

    private function manager(FakeDriver $driver): DatabaseManager
    {
        $container = new class () implements ContainerInterface {
            public function get(string $id): mixed
            {
                throw new \RuntimeException('Unexpected container lookup: ' . $id);
            }
            public function has(string $id): bool
            {
                return false;
            }
        };
        $manager = new DatabaseManager($container, new Config(['mongodb' => ['default' => 'default', 'connections' => ['default' => ['driver' => 'native', 'database' => 'testing']]]]));
        $manager->extend('default', $driver, 'testing');

        return $manager;
    }
}
