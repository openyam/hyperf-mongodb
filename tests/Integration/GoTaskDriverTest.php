<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Tests\Integration;

use Hyperf\Config\Config;
use Hyperf\GoTask\IPC\SocketIPCSender;
use Hyperf\GoTask\MongoClient\MongoClient;
use Hyperf\GoTask\MongoClient\MongoProxy;
use OpenYam\HyperfMongoDB\Driver\GoTaskDriver;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

use function Swoole\Coroutine\run;

final class GoTaskDriverTest extends TestCase
{
    #[Group('gotask')]
    public function testCrudAcrossSidecarProtocol(): void
    {
        $address = getenv('GOTASK_MONGODB_ADDRESS');
        if (! is_string($address) || $address === '') {
            self::markTestSkipped('GOTASK_MONGODB_ADDRESS is not configured.');
        }

        $collection = 'sidecar_' . bin2hex(random_bytes(6));
        $assertions = [];
        run(function () use ($address, $collection, &$assertions): void {
            $client = new MongoClient(
                new MongoProxy(new SocketIPCSender($address)),
                new Config(['mongodb' => ['type_map' => ['root' => 'array', 'document' => 'array', 'array' => 'array']]]),
            );
            $driver = new GoTaskDriver($client);
            $insert = $driver->insertOne('hyperf_mongodb_test', $collection, ['name' => 'Grace']);
            $assertions[] = $insert->getInsertedId() !== null;
            $assertions[] = $driver->findOne('hyperf_mongodb_test', $collection, ['name' => 'Grace'])['name'] === 'Grace';
            $assertions[] = $driver->findOneAndUpdate('hyperf_mongodb_test', $collection, ['name' => 'Grace'], ['$set' => ['active' => true]], ['returnDocument' => 'after'])['active'] === true;
            $assertions[] = $driver->findOneAndReplace('hyperf_mongodb_test', $collection, ['name' => 'Grace'], ['name' => 'Ada'], ['returnDocument' => 'after'])['name'] === 'Ada';
            $assertions[] = $driver->distinct('hyperf_mongodb_test', $collection, 'name') === ['Ada'];
            $bulk = $driver->bulkWrite('hyperf_mongodb_test', $collection, [
                ['insertOne' => [['name' => 'bulk']]],
                ['updateOne' => [['name' => 'bulk'], ['$set' => ['active' => true]]]],
            ]);
            $assertions[] = $bulk->getInsertedCount() === 1 && $bulk->getModifiedCount() === 1;
            $assertions[] = $driver->findOneAndDelete('hyperf_mongodb_test', $collection, ['name' => 'Ada'])['name'] === 'Ada';
            $driver->insertOne('hyperf_mongodb_test', $collection, ['name' => 'delete-me']);
            $assertions[] = $driver->deleteMany('hyperf_mongodb_test', $collection, [])->getDeletedCount() === 2;
            $driver->command('hyperf_mongodb_test', ['drop' => $collection]);
        });

        self::assertSame([true, true, true, true, true, true, true, true], $assertions);
    }
}
