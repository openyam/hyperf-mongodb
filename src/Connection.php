<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB;

use OpenYam\HyperfMongoDB\Contract\DriverInterface;
use OpenYam\HyperfMongoDB\Contract\TransactionalDriverInterface;
use OpenYam\HyperfMongoDB\Events\CommandExecuted;
use OpenYam\HyperfMongoDB\Events\CommandExecuting;
use OpenYam\HyperfMongoDB\Events\CommandFailed;
use OpenYam\HyperfMongoDB\Events\SlowCommandExecuted;
use OpenYam\HyperfMongoDB\Exception\TransactionsNotSupportedException;
use OpenYam\HyperfMongoDB\Support\CommandSanitizer;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

final class Connection
{
    public function __construct(
        private string $name,
        private string $database,
        private DriverInterface $driver,
        private ?EventDispatcherInterface $dispatcher = null,
        private float $slowQueryThreshold = 0,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }
    public function getDatabaseName(): string
    {
        return $this->database;
    }
    public function getDriver(): DriverInterface
    {
        return $this->driver;
    }
    public function collection(string $name): Collection
    {
        return new Collection($this->driver, $this->database, $name, $this->name, $this->dispatcher, $this->slowQueryThreshold);
    }
    /**
     * @param array<mixed> $command
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function command(array $command, array $options = []): array
    {
        $payload = CommandSanitizer::sanitize(['command' => $command, 'options' => $options]);
        $this->dispatcher?->dispatch(new CommandExecuting($this->name, $this->database, null, 'command', $payload));
        $started = hrtime(true);

        try {
            $result = $this->driver->command($this->database, $command, $options);
            $time = (hrtime(true) - $started) / 1_000_000;
            $this->dispatcher?->dispatch(new CommandExecuted($this->name, $this->database, null, 'command', $payload, $time));
            if ($this->slowQueryThreshold > 0 && $time >= $this->slowQueryThreshold) {
                $this->dispatcher?->dispatch(new SlowCommandExecuted($this->name, $this->database, null, 'command', $payload, $time));
            }

            return $result;
        } catch (Throwable $throwable) {
            $this->dispatcher?->dispatch(new CommandFailed($this->name, $this->database, null, 'command', $payload, (hrtime(true) - $started) / 1_000_000, $throwable));

            throw $throwable;
        }
    }

    /**
     * @param array<mixed> $options
     */
    public function transaction(callable $callback, array $options = []): mixed
    {
        if (! $this->driver instanceof TransactionalDriverInterface) {
            throw new TransactionsNotSupportedException(sprintf('MongoDB connection [%s] does not support transactions.', $this->name));
        }

        return $this->driver->transaction(fn () => $callback($this), $options);
    }
}
