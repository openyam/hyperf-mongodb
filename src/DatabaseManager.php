<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB;

use Hyperf\Contract\ConfigInterface;
use OpenYam\HyperfMongoDB\Contract\DriverInterface;
use OpenYam\HyperfMongoDB\Driver\GoTaskDriver;
use OpenYam\HyperfMongoDB\Driver\NativeDriver;
use OpenYam\HyperfMongoDB\Exception\ConfigurationException;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

final class DatabaseManager
{
    /** @var array<string, Connection> */
    private array $connections = [];

    public function __construct(private ContainerInterface $container, private ConfigInterface $config)
    {
    }

    public function connection(?string $name = null): Connection
    {
        $name ??= (string)$this->config->get('mongodb.default', 'default');
        if (isset($this->connections[$name])) {
            return $this->connections[$name];
        }
        $settings = $this->config->get('mongodb.connections.' . $name);
        if (! is_array($settings)) {
            throw new ConfigurationException(sprintf('MongoDB connection [%s] is not configured.', $name));
        }
        $driverName = (string)($settings['driver'] ?? 'gotask');
        if ($driverName === 'gotask') {
            $defaultName = (string)$this->config->get('mongodb.default', 'default');
            $defaultUri = (string)$this->config->get('mongodb.connections.' . $defaultName . '.uri', '');
            $uri = (string)($settings['uri'] ?? $defaultUri);
            if ($uri !== $defaultUri) {
                throw new ConfigurationException('All GoTask MongoDB connections must share the default connection URI. Use the native driver for an independent URI.');
            }
        }
        $driver = match ($driverName) {
            'gotask' => $this->container->get(GoTaskDriver::class),
            'native' => new NativeDriver((string)($settings['uri'] ?? 'mongodb://127.0.0.1:27017'), (array)($settings['options'] ?? [])),
            default => throw new ConfigurationException(sprintf('Unsupported MongoDB driver [%s].', $driverName)),
        };

        return $this->connections[$name] = new Connection(
            $name,
            (string)($settings['database'] ?? 'hyperf'),
            $driver,
            $this->dispatcher(),
            (float)$this->config->get('mongodb.slow_query_threshold_ms', 0),
        );
    }

    public function collection(string $collection, ?string $connection = null): Collection
    {
        return $this->connection($connection)->collection($collection);
    }

    public function gridFS(?string $connection = null, string $bucket = 'fs', int $chunkSizeBytes = 261120): GridFSBucket
    {
        return new GridFSBucket($this->connection($connection), $bucket, $chunkSizeBytes);
    }

    public function ping(?string $connection = null): bool
    {
        $result = $this->connection($connection)->command(['ping' => 1]);

        return (float)($result['ok'] ?? 0) === 1.0;
    }

    /**
     * @param array<mixed> $command
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function command(array $command, ?string $connection = null, array $options = []): array
    {
        return $this->connection($connection)->command($command, $options);
    }

    /**
     * @param array<mixed> $options
     */
    public function transaction(callable $callback, ?string $connection = null, array $options = []): mixed
    {
        return $this->connection($connection)->transaction($callback, $options);
    }

    public function disconnect(?string $name = null): void
    {
        $name ??= (string)$this->config->get('mongodb.default', 'default');
        unset($this->connections[$name]);
    }

    public function purge(?string $name = null): void
    {
        $this->disconnect($name);
    }

    public function reconnect(?string $name = null): Connection
    {
        $this->disconnect($name);

        return $this->connection($name);
    }

    /**
     * @return array<mixed>
     */
    public function capabilities(?string $connection = null): array
    {
        $hello = $this->command(['hello' => 1], $connection);

        return [
            'replica_set' => isset($hello['setName']),
            'sharded' => ($hello['msg'] ?? null) === 'isdbgrid',
            'change_streams' => isset($hello['setName']) || ($hello['msg'] ?? null) === 'isdbgrid',
            'sessions' => isset($hello['logicalSessionTimeoutMinutes']),
        ];
    }

    /**
     * @param array<mixed> $validator
     * @return array<mixed>
     */
    public function setValidator(string $collection, array $validator, ?string $connection = null, string $validationLevel = 'strict'): array
    {
        return $this->command(['collMod' => $collection, 'validator' => $validator, 'validationLevel' => $validationLevel], $connection);
    }

    public function extend(string $name, DriverInterface $driver, string $database): void
    {
        $this->connections[$name] = new Connection(
            $name,
            $database,
            $driver,
            $this->dispatcher(),
            (float)$this->config->get('mongodb.slow_query_threshold_ms', 0),
        );
    }

    private function dispatcher(): ?EventDispatcherInterface
    {
        return $this->container->has(EventDispatcherInterface::class) ? $this->container->get(EventDispatcherInterface::class) : null;
    }
}
