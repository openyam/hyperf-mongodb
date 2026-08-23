<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Tests\Unit;

use Closure;
use Hyperf\Config\Config;
use OpenYam\HyperfMongoDB\Config\GoTaskDomainConfig;
use OpenYam\HyperfMongoDB\DatabaseManager;
use OpenYam\HyperfMongoDB\Events\CommandExecuted;
use OpenYam\HyperfMongoDB\Events\CommandExecuting;
use OpenYam\HyperfMongoDB\Exception\TransactionsNotSupportedException;
use OpenYam\HyperfMongoDB\IndexInfo;
use OpenYam\HyperfMongoDB\IndexManager;
use OpenYam\HyperfMongoDB\Sidecar\BinaryResolver;
use OpenYam\HyperfMongoDB\Tests\Support\FakeDriver;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

final class InfrastructureTest extends TestCase
{
    public function testNamedGoTaskConnectionEnablesSidecar(): void
    {
        $config = new Config(['mongodb' => ['default' => 'native', 'connections' => [
            'native' => ['driver' => 'native'],
            'async' => ['driver' => 'gotask'],
        ]]]);
        self::assertTrue((new GoTaskDomainConfig($config, new BinaryResolver()))->isEnabled());
    }

    public function testUnsupportedTransactionsFailExplicitly(): void
    {
        $manager = $this->manager(new FakeDriver());
        $this->expectException(TransactionsNotSupportedException::class);
        $manager->transaction(static fn () => null);
    }

    public function testCommandEventsAreDispatchedAndSensitiveValuesAreRedacted(): void
    {
        $events = [];
        $listener = static function (object $event) use (&$events): void {
            $events[] = $event;
        };
        $dispatcher = new class ($listener) implements EventDispatcherInterface {
            public function __construct(private Closure $listener)
            {
            }
            public function dispatch(object $event): object
            {
                ($this->listener)($event);

                return $event;
            }
        };
        $manager = $this->manager(new FakeDriver(), $dispatcher);
        $manager->collection('records')->find(['password' => 'secret']);
        self::assertInstanceOf(CommandExecuting::class, $events[0]);
        self::assertInstanceOf(CommandExecuted::class, $events[1]);
        self::assertSame('[REDACTED]', $events[0]->payload['filter']['password']);
    }

    public function testIndexSyncPlansChangesAndCanDropStaleIndexes(): void
    {
        $driver = new FakeDriver();
        $driver->indexes = [
            new IndexInfo(['name' => '_id_', 'key' => ['_id' => 1]]),
            new IndexInfo(['name' => 'stale_1', 'key' => ['stale' => 1]]),
        ];
        $result = (new IndexManager($this->manager($driver)))->sync('records', [
            ['keys' => ['name' => 1], 'options' => []],
        ], dropStale: true, dryRun: true);
        self::assertSame(['name_1'], $result['created']);
        self::assertSame(['stale_1'], $result['dropped']);
        self::assertTrue($result['dry_run']);
    }

    private function manager(FakeDriver $driver, ?EventDispatcherInterface $dispatcher = null): DatabaseManager
    {
        $container = new class ($dispatcher) implements ContainerInterface {
            public function __construct(private ?EventDispatcherInterface $dispatcher)
            {
            }
            public function get(string $id): mixed
            {
                return $this->dispatcher;
            }
            public function has(string $id): bool
            {
                return $id === EventDispatcherInterface::class && $this->dispatcher !== null;
            }
        };
        $manager = new DatabaseManager($container, new Config(['mongodb' => ['default' => 'default', 'connections' => []]]));
        $manager->extend('default', $driver, 'testing');

        return $manager;
    }
}
