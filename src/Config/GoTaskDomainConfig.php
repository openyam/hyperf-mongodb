<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Config;

use Hyperf\Contract\ConfigInterface;
use Hyperf\GoTask\Config\DomainConfig;
use OpenYam\HyperfMongoDB\Sidecar\BinaryResolver;

final class GoTaskDomainConfig extends DomainConfig
{
    public function __construct(private ConfigInterface $mongoConfig, private BinaryResolver $binaryResolver)
    {
        parent::__construct($mongoConfig);
    }

    public function getProcessName(): string
    {
        return 'mongo-sidecar';
    }

    public function getExecutable(): string
    {
        return $this->binaryResolver->resolve();
    }

    public function isEnabled(): bool
    {
        foreach ((array)$this->mongoConfig->get('mongodb.connections', []) as $connection) {
            if (is_array($connection) && ($connection['driver'] ?? 'gotask') === 'gotask') {
                return true;
            }
        }

        return false;
    }

    public function getAddress(): string
    {
        return (string)$this->mongoConfig->get('mongodb.sidecar.address', parent::getAddress());
    }

    /**
     * @return array<mixed>
     */
    public function getArgs(): array
    {
        $default = (string)$this->mongoConfig->get('mongodb.default', 'default');
        $prefix = 'mongodb.connections.' . $default;

        return [
            '-address', $this->getAddress(),
            '-mongodb-uri', (string)$this->mongoConfig->get($prefix . '.uri', 'mongodb://127.0.0.1:27017'),
            '-mongodb-connect-timeout', (string)$this->mongoConfig->get($prefix . '.connect_timeout', '3s'),
            '-mongodb-read-write-timeout', (string)$this->mongoConfig->get($prefix . '.read_write_timeout', '60s'),
        ];
    }
}
