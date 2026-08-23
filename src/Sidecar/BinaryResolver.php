<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Sidecar;

use OpenYam\HyperfMongoDB\Exception\ConfigurationException;
use OpenYam\HyperfMongoDB\Exception\UnsupportedPlatformException;

final class BinaryResolver
{
    public function resolve(): string
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            throw new UnsupportedPlatformException(sprintf('The GoTask MongoDB sidecar supports Linux only; detected [%s]. Configure the native driver explicitly for development.', PHP_OS_FAMILY));
        }
        $architecture = strtolower(php_uname('m'));
        $architecture = match ($architecture) {
            'x86_64', 'amd64' => 'amd64',
            'aarch64', 'arm64' => 'arm64',
            default => throw new UnsupportedPlatformException(sprintf('Unsupported Linux architecture [%s].', $architecture)),
        };
        $binary = dirname(__DIR__, 2) . '/bin/mongo-sidecar-linux-' . $architecture;
        if (! is_file($binary) || ! is_executable($binary)) {
            throw new ConfigurationException(sprintf('MongoDB sidecar [%s] is missing or not executable.', $binary));
        }
        $checksums = $this->checksums();
        $name = basename($binary);
        if (! isset($checksums[$name]) || ! hash_equals($checksums[$name], hash_file('sha256', $binary))) {
            throw new ConfigurationException(sprintf('MongoDB sidecar checksum validation failed for [%s].', $name));
        }

        return $binary;
    }

    /**
     * @return array<mixed>
     */
    private function checksums(): array
    {
        $manifest = dirname(__DIR__, 2) . '/bin/checksums.sha256';
        if (! is_file($manifest)) {
            throw new ConfigurationException('MongoDB sidecar checksum manifest is missing.');
        }
        $checksums = [];
        foreach (file($manifest, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            [$checksum, $name] = preg_split('/\s+/', trim($line), 2);
            $checksums[trim($name, ' *')] = $checksum;
        }

        return $checksums;
    }
}
