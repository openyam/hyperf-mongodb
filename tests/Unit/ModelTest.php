<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Tests\Unit;

use MongoDB\BSON\ObjectId;
use OpenYam\HyperfMongoDB\Exception\MissingAttributeException;
use OpenYam\HyperfMongoDB\Model\Model;
use OpenYam\HyperfMongoDB\Tests\Support\TestModel;
use PHPUnit\Framework\TestCase;

final class ModelTest extends TestCase
{
    public function testUsesHyperfStyleTableConvention(): void
    {
        self::assertSame('records', (new TestModel())->getTable());
        $anonymous = new class () extends Model {};
        self::assertNotSame('', $anonymous->getTable());
    }

    public function testQualifiesObjectIdAndSerializesIt(): void
    {
        $model = new TestModel(['name' => 'Ada']);
        $id = $model->qualifyKey('64b64c7f0000000000000001');
        self::assertInstanceOf(ObjectId::class, $id);
        $model->setAttribute('_id', $id);
        self::assertSame('64b64c7f0000000000000001', $model->toArray()['_id']);
    }

    public function testCastsAttributes(): void
    {
        $model = new TestModel(['age' => '18', 'active' => 1]);
        self::assertSame(18, $model->getAttribute('age'));
        self::assertTrue($model->getAttribute('active'));
    }

    public function testNewInstanceKeepsDynamicConnectionAndTable(): void
    {
        $prototype = (new TestModel())->setConnection('archive')->setTable('archived_records');
        $instance = $prototype->newInstance(['name' => 'Ada']);
        self::assertSame('archive', $instance->getConnectionName());
        self::assertSame('archived_records', $instance->getTable());
    }

    public function testDirtyStateAndRuntimeCasts(): void
    {
        $model = (new TestModel())->newFromBuilder(['name' => 'Ada', 'score' => '12']);
        self::assertTrue($model->isClean());
        $model->mergeCasts(['score' => 'int'])->setAttribute('name', 'Grace');
        self::assertSame(12, $model->getAttribute('score'));
        self::assertTrue($model->isDirty('name'));
        self::assertFalse($model->isDirty('score'));
    }

    public function testFactoryCountAndSequence(): void
    {
        $models = TestModel::factory(fn () => ['name' => 'base'])
            ->count(3)
            ->sequence(['name' => 'Ada'], ['name' => 'Grace'])
            ->make();
        self::assertSame(['Ada', 'Grace', 'Ada'], $models->pluck('name')->all());
    }

    public function testStrictAttributeModesCanBeConfigured(): void
    {
        Model::preventSilentlyDiscardingAttributes(false);
        $guarded = new class (['unknown' => 'discarded']) extends Model {};
        self::assertSame([], $guarded->getAttributes());
        Model::preventSilentlyDiscardingAttributes(true);

        Model::preventAccessingMissingAttributes(true);
        $caught = false;

        try {
            $guarded->getAttribute('missing');
        } catch (MissingAttributeException) {
            $caught = true;
        } finally {
            Model::preventAccessingMissingAttributes(false);
        }
        self::assertTrue($caught, 'Expected a missing attribute exception.');
    }

    public function testModelEventCallbacksCanBeRegistered(): void
    {
        $retrieved = false;
        TestModel::retrieved(static function () use (&$retrieved): void {
            $retrieved = true;
        });
        (new TestModel())->newFromBuilder(['name' => 'Ada']);
        self::assertTrue($retrieved);
        TestModel::flushEventListeners();
    }
}
