<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB;

class IndexManager
{
    public function __construct(private DatabaseManager $manager)
    {
    }

    /**
     * @param array<mixed> $keys
     * @param array<mixed> $options
     */
    public function create(string $collection, array $keys, array $options = [], ?string $database = null): string
    {
        return $this->manager->collection($collection, $database)->createIndex($keys, $options);
    }

    /** @return array<int, IndexInfo> */
    public function all(string $collection, ?string $database = null): array
    {
        return (array)$this->manager->collection($collection, $database)->listIndexes();
    }

    public function drop(string $collection, string $name, ?string $database = null): void
    {
        $this->manager->collection($collection, $database)->dropIndex($name);
    }

    /**
     * @param array<mixed> $definitions
     * @return array<mixed>
     */
    public function sync(string $collection, array $definitions, ?string $database = null, bool $dropStale = false, bool $dryRun = false): array
    {
        $existing = [];

        foreach ($this->all($collection, $database) as $index) {
            $existing[$index->getName()] = $index;
        }
        $desired = [];
        foreach ($definitions as $definition) {
            $keys = (array)($definition['keys'] ?? []);
            $options = (array)($definition['options'] ?? []);
            $name = (string)($options['name'] ?? $this->indexName($keys));
            $desired[$name] = ['keys' => $keys, 'options' => array_merge($options, ['name' => $name])];
        }

        $created = [];
        $dropped = [];
        $unchanged = [];

        foreach ($desired as $name => $definition) {
            if (isset($existing[$name]) && $this->sameDefinition($existing[$name], $definition)) {
                $unchanged[] = $name;
                continue;
            }
            if (isset($existing[$name])) {
                $dropped[] = $name;
                if (! $dryRun) {
                    $this->drop($collection, $name, $database);
                }
            }
            $created[] = $name;
            if (! $dryRun) {
                $this->create($collection, $definition['keys'], $definition['options'], $database);
            }
        }

        if ($dropStale) {
            foreach (array_diff(array_keys($existing), array_keys($desired), ['_id_']) as $name) {
                $dropped[] = $name;
                if (! $dryRun) {
                    $this->drop($collection, $name, $database);
                }
            }
        }

        return ['created' => $created, 'dropped' => array_values(array_unique($dropped)), 'unchanged' => $unchanged, 'dry_run' => $dryRun];
    }

    /**
     * @param array<mixed> $keys
     */
    private function indexName(array $keys): string
    {
        return implode('_', array_map(static fn ($key, $direction): string => $key . '_' . $direction, array_keys($keys), $keys));
    }

    /**
     * @param array<mixed> $desired
     */
    private function sameDefinition(IndexInfo $existing, array $desired): bool
    {
        if ($existing->getKey() !== $desired['keys']) {
            return false;
        }

        $actual = $existing->toArray();
        foreach ($desired['options'] as $key => $value) {
            if ($key !== 'name' && ($actual[$key] ?? null) !== $value) {
                return false;
            }
        }

        return true;
    }
}
