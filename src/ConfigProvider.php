<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB;

use Hyperf\GoTask\Config\DomainConfig;
use OpenYam\HyperfMongoDB\Config\GoTaskDomainConfig;

final class ConfigProvider
{
    /**
     * @return array<mixed>
     */
    public function __invoke(): array
    {
        return [
            'dependencies' => [DomainConfig::class => GoTaskDomainConfig::class],
            'annotations' => ['scan' => ['paths' => [__DIR__]]],
            'publish' => [[
                'id' => 'config',
                'description' => 'MongoDB ORM configuration.',
                'source' => __DIR__ . '/../publish/mongodb.php',
                'destination' => BASE_PATH . '/config/autoload/mongodb.php',
            ]],
        ];
    }
}
