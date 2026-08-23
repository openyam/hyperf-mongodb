<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Tests\Unit;

use Hyperf\Config\Config;
use Hyperf\Context\ApplicationContext;
use OpenYam\HyperfMongoDB\DatabaseManager;
use OpenYam\HyperfMongoDB\Model\Builder;
use OpenYam\HyperfMongoDB\Model\Collection;
use OpenYam\HyperfMongoDB\Model\Relations\BelongsTo;
use OpenYam\HyperfMongoDB\Model\Relations\EmbedsMany;
use OpenYam\HyperfMongoDB\Model\Relations\EmbedsOne;
use OpenYam\HyperfMongoDB\Model\Relations\HasMany;
use OpenYam\HyperfMongoDB\Model\Relations\HasManyThrough;
use OpenYam\HyperfMongoDB\Model\Relations\HasOne;
use OpenYam\HyperfMongoDB\Model\Relations\MorphMany;
use OpenYam\HyperfMongoDB\Model\Relations\MorphTo;
use OpenYam\HyperfMongoDB\Tests\Support\FakeDriver;
use OpenYam\HyperfMongoDB\Tests\Support\TestModel;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

final class RelationTest extends TestCase
{
    private FakeDriver $driver;
    private DatabaseManager $manager;

    protected function setUp(): void
    {
        $this->driver = new FakeDriver();
        $container = new class () implements ContainerInterface {
            public ?DatabaseManager $manager = null;

            public function get(string $id): mixed
            {
                if ($id === DatabaseManager::class && $this->manager !== null) {
                    return $this->manager;
                }

                throw new RuntimeException('Unexpected container lookup: ' . $id);
            }

            public function has(string $id): bool
            {
                return $id === DatabaseManager::class && $this->manager !== null;
            }
        };
        $this->manager = new DatabaseManager($container, new Config(['mongodb' => ['default' => 'default', 'connections' => []]]));
        $this->manager->extend('default', $this->driver, 'testing');
        $container->manager = $this->manager;
        ApplicationContext::setContainer($container);
    }

    public function testHasOneAndHasManyResolveAndEagerLoadResults(): void
    {
        $parent = (new TestModel())->newFromBuilder(['_id' => 'parent-1']);
        $this->driver->documents = [
            ['_id' => 'child-1', 'parent_id' => 'parent-1', 'name' => 'one'],
            ['_id' => 'child-2', 'parent_id' => 'parent-1', 'name' => 'two'],
        ];
        $builder = new Builder(new TestModel(), $this->manager);
        $one = new HasOne($builder, $parent, 'parent_id', '_id');
        $many = new HasMany($builder, $parent, 'parent_id', '_id');

        self::assertSame('one', $one->getResults()->getAttribute('name'));
        self::assertCount(2, $many->getResults());

        $one->eagerLoad([$parent], 'featured');
        $many->eagerLoad([$parent], 'children');
        self::assertSame('one', $parent->getRelation('featured')->getAttribute('name'));
        self::assertCount(2, $parent->getRelation('children'));
    }

    public function testBelongsToCanAssociateDissociateAndEagerLoad(): void
    {
        $parent = (new TestModel())->newFromBuilder(['_id' => 'child', 'owner_id' => 'owner-1']);
        $owner = (new TestModel())->newFromBuilder(['_id' => 'owner-1', 'name' => 'Ada']);
        $this->driver->documents = [$owner->getAttributes()];
        $relation = new BelongsTo(new Builder(new TestModel(), $this->manager), $parent, 'owner_id', '_id');

        self::assertSame('Ada', $relation->getResults()?->getAttribute('name'));
        $relation->eagerLoad([$parent], 'owner');
        self::assertSame('Ada', $parent->getRelation('owner')->getAttribute('name'));
        self::assertSame($parent, $relation->dissociate());
        self::assertNull($parent->getAttribute('owner_id'));
        self::assertSame($parent, $relation->associate($owner));
        self::assertSame('owner-1', $parent->getAttribute('owner_id'));
    }

    public function testEmbeddedRelationsHydrateMutateAndEagerLoad(): void
    {
        $parent = (new TestModel())->newFromBuilder([
            '_id' => 'parent-1',
            'profile' => ['name' => 'Ada', 'age' => '42'],
            'items' => [['name' => 'first'], ['name' => 'second']],
        ]);
        $one = new EmbedsOne(new TestModel(), $parent, 'profile');
        $many = new EmbedsMany(new TestModel(), $parent, 'items');

        self::assertSame(42, $one->getResults()?->getAttribute('age'));
        self::assertCount(2, $many->getResults());
        self::assertSame($parent, $one->associate(['name' => 'Grace']));
        self::assertSame($parent, $many->push(['name' => 'third']));
        self::assertCount(3, $parent->getAttribute('items'));

        $one->eagerLoad([$parent], 'profileModel');
        $many->eagerLoad([$parent], 'itemModels');
        self::assertSame('Grace', $parent->getRelation('profileModel')->getAttribute('name'));
        self::assertInstanceOf(Collection::class, $parent->getRelation('itemModels'));
        self::assertCount(3, $parent->getRelation('itemModels'));
    }

    public function testPolymorphicRelationsResolveAndEagerLoad(): void
    {
        $parent = (new TestModel())->newFromBuilder(['_id' => 'parent-1']);
        $this->driver->documents = [['_id' => 'child-1', 'subject_id' => 'parent-1', 'subject_type' => TestModel::class]];
        $many = new MorphMany(
            new Builder(new TestModel(), $this->manager),
            $parent,
            'subject_id',
            '_id',
            'subject_type',
            TestModel::class,
        );

        self::assertCount(1, $many->getResults());
        $many->eagerLoad([$parent], 'activities');
        self::assertCount(1, $parent->getRelation('activities'));

        $activity = (new TestModel())->newFromBuilder([
            '_id' => 'child-1',
            'subject_id' => 'parent-1',
            'subject_type' => TestModel::class,
        ]);
        $this->driver->documents = [['_id' => 'parent-1', 'name' => 'parent']];
        $morphTo = new MorphTo($activity, 'subject_type', 'subject_id');
        self::assertSame('parent', $morphTo->getResults()?->getAttribute('name'));
        $morphTo->eagerLoad([$activity], 'subject');
        self::assertSame('parent', $activity->getRelation('subject')->getAttribute('name'));
    }

    public function testThroughRelationGroupsResultsByParent(): void
    {
        $parent = (new TestModel())->newFromBuilder(['_id' => 'parent-1']);
        $through = (new TestModel())->setTable('through_records');
        $related = (new TestModel())->setTable('related_records');
        $this->driver->documentsByCollection = [
            'through_records' => [['_id' => 'through-1', 'parent_id' => 'parent-1']],
            'related_records' => [['_id' => 'related-1', 'through_id' => 'through-1', 'name' => 'result']],
        ];
        $relation = new HasManyThrough(
            $related,
            $through,
            $parent,
            'parent_id',
            'through_id',
            '_id',
            '_id',
        );

        self::assertSame('result', $relation->getResults()->first()->getAttribute('name'));
        $relation->eagerLoad([$parent], 'throughResults');
        self::assertSame('result', $parent->getRelation('throughResults')->first()->getAttribute('name'));
    }
}
