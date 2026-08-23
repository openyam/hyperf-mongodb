<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Tests\Unit;

use Hyperf\Config\Config;
use OpenYam\HyperfMongoDB\ChangeStream;
use OpenYam\HyperfMongoDB\Cursor;
use OpenYam\HyperfMongoDB\DatabaseManager;
use OpenYam\HyperfMongoDB\Exception\CursorExpiredException;
use OpenYam\HyperfMongoDB\Tests\Support\FakeDriver;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

final class CursorTest extends TestCase
{
    public function testConsumesBatchesAndKillsCursorWhenClosedEarly(): void
    {
        $driver = new FakeDriver();
        $driver->commandHandler = static function (string $database, array $command): array {
            if (isset($command['find'])) {
                return ['cursor' => ['id' => 42, 'firstBatch' => [['_id' => 1], ['_id' => 2]]]];
            }

            return ['ok' => 1.0];
        };
        $cursor = new Cursor($this->manager($driver), 'default', 'records', ['find' => 'records']);
        $first = null;
        foreach ($cursor as $document) {
            $first = $document;
            break;
        }
        self::assertSame(['_id' => 1], $first);

        $cursor->close();
        $cursor->close();

        self::assertCount(2, $driver->commands);
        self::assertSame(['killCursors' => 'records', 'cursors' => [42]], $driver->commands[1]['command']);
    }

    public function testWrapsMongoCommandFailures(): void
    {
        $driver = new FakeDriver();
        $driver->commandHandler = static function (): array {
            throw new RuntimeException('network timeout');
        };

        $this->expectException(CursorExpiredException::class);
        iterator_to_array(new Cursor($this->manager($driver), 'default', 'records', ['find' => 'records']));
    }

    public function testDoesNotWrapHydrationFailures(): void
    {
        $driver = new FakeDriver();
        $driver->commandHandler = static fn (): array => ['cursor' => ['id' => 0, 'firstBatch' => [['_id' => 1]]]];
        $cursor = new Cursor(
            $this->manager($driver),
            'default',
            'records',
            ['find' => 'records'],
            hydrate: static function (): never {
                throw new RuntimeException('application hydration failed');
            },
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('application hydration failed');
        iterator_to_array($cursor);
    }

    public function testChangeStreamResumesWithMutuallyExclusiveOptions(): void
    {
        $driver = new FakeDriver();
        $aggregateCalls = 0;
        $driver->commandHandler = static function (string $database, array $command) use (&$aggregateCalls): array {
            if (isset($command['aggregate'])) {
                ++$aggregateCalls;
                if ($aggregateCalls === 1) {
                    return ['cursor' => ['id' => 7, 'firstBatch' => [['_id' => 'token-1', 'value' => 1]]]];
                }

                return ['cursor' => ['id' => 0, 'firstBatch' => [['_id' => 'token-2', 'value' => 2]]]];
            }
            if (isset($command['getMore'])) {
                throw new RuntimeException('network timeout');
            }

            return ['ok' => 1.0];
        };
        $stream = new ChangeStream($this->manager($driver), 'default', 'records', options: [
            'startAfter' => 'initial-token',
            'startAtOperationTime' => 123,
            'resumeAttempts' => 1,
        ]);

        self::assertSame(['token-1', 'token-2'], array_column(iterator_to_array($stream), '_id'));
        $aggregateCommands = array_values(array_filter($driver->commands, static fn (array $call): bool => isset($call['command']['aggregate'])));
        $resumedOptions = $aggregateCommands[1]['command']['pipeline'][0]['$changeStream'];
        self::assertSame(['resumeAfter' => 'token-1'], $resumedOptions);
    }

    public function testChangeStreamDoesNotRetryWhenDisabled(): void
    {
        $driver = new FakeDriver();
        $driver->commandHandler = static fn (): array => throw new RuntimeException('network timeout');
        $stream = new ChangeStream($this->manager($driver), 'default', 'records', options: ['resumeAttempts' => 0]);

        $this->expectException(CursorExpiredException::class);
        iterator_to_array($stream);
    }

    private function manager(FakeDriver $driver): DatabaseManager
    {
        $container = new class () implements ContainerInterface {
            public function get(string $id): mixed
            {
                throw new RuntimeException('Unexpected container lookup: ' . $id);
            }

            public function has(string $id): bool
            {
                return false;
            }
        };
        $manager = new DatabaseManager($container, new Config(['mongodb' => ['default' => 'default', 'connections' => []]]));
        $manager->extend('default', $driver, 'testing');

        return $manager;
    }
}
