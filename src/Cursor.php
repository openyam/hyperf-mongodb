<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB;

use Generator;
use Hyperf\Collection\LazyCollection;
use IteratorAggregate;
use MongoDB\BSON\Int64;
use OpenYam\HyperfMongoDB\Exception\CursorExpiredException;
use Throwable;
use Traversable;

/** @implements IteratorAggregate<int, mixed> */
class Cursor implements IteratorAggregate
{
    private mixed $cursorId = 0;

    private bool $closed = false;

    /** @var array<int, mixed> */
    private array $firstBatch = [];

    private mixed $resumeToken = null;

    /**
     * @param array<mixed> $command
     * @param array<mixed> $options
     * @param (callable(array<string, mixed>): mixed)|null $hydrate
     */
    public function __construct(
        private DatabaseManager $manager,
        private string $database,
        private string $collection,
        private array $command,
        private array $options = [],
        private $hydrate = null,
    ) {
    }

    public function __destruct()
    {
        $this->close();
    }

    public function getIterator(): Traversable
    {
        return $this->iterate();
    }

    /** @return LazyCollection<int, mixed> */
    public function lazy(): LazyCollection
    {
        return new LazyCollection(fn () => $this->iterate());
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;
        if ($this->hasCursor()) {
            try {
                $this->manager->command([
                    'killCursors' => $this->collection,
                    'cursors' => [$this->cursorId],
                ], $this->database);
            } catch (Throwable) {
            }
        }
        $this->cursorId = 0;
    }

    public function getResumeToken(): mixed
    {
        return $this->resumeToken;
    }

    private function iterate(): Generator
    {
        try {
            $this->open();

            foreach ($this->firstBatch as $document) {
                $this->captureResumeToken($document);
                yield $this->transform($document);
            }
            $this->firstBatch = [];

            while ($this->hasCursor() && ! $this->closed) {
                $cursor = $this->extractCursor($this->runCommand([
                    'getMore' => $this->cursorId,
                    'collection' => $this->collection,
                    'batchSize' => (int)($this->command['_batchSize'] ?? $this->command['batchSize'] ?? $this->command['cursor']['batchSize'] ?? 1000),
                    ...isset($this->command['_maxAwaitTimeMS']) ? ['maxTimeMS' => $this->command['_maxAwaitTimeMS']] : [],
                ]));
                $this->cursorId = $this->normalizeCursorId($cursor['id'] ?? 0);
                $this->resumeToken = $cursor['postBatchResumeToken'] ?? $this->resumeToken;

                foreach ((array)($cursor['nextBatch'] ?? []) as $document) {
                    $this->captureResumeToken($document);
                    yield $this->transform($document);
                }
            }
        } finally {
            $this->close();
        }
    }

    private function open(): void
    {
        if ($this->closed || $this->hasCursor() || $this->firstBatch !== []) {
            return;
        }

        $command = array_filter($this->command, fn ($key) => ! str_starts_with((string)$key, '_'), ARRAY_FILTER_USE_KEY);
        $cursor = $this->extractCursor($this->runCommand($command));
        $this->cursorId = $this->normalizeCursorId($cursor['id'] ?? 0);
        $this->firstBatch = (array)($cursor['firstBatch'] ?? []);
        $this->resumeToken = $cursor['postBatchResumeToken'] ?? $this->resumeToken;
    }

    /**
     * @param array<mixed> $result
     * @return array<mixed>
     */
    private function extractCursor(array $result): array
    {
        return (array)($result['cursor'] ?? []);
    }

    private function normalizeCursorId(mixed $id): mixed
    {
        if ($id instanceof Int64) {
            return $id;
        }

        return is_int($id) || is_string($id) ? $id : 0;
    }

    private function hasCursor(): bool
    {
        return (string)$this->cursorId !== '0';
    }

    private function transform(mixed $document): mixed
    {
        $document = (array)$document;

        return $this->hydrate ? ($this->hydrate)($document) : $document;
    }

    private function captureResumeToken(mixed $document): void
    {
        $document = (array)$document;
        $this->resumeToken = $document['_id'] ?? $this->resumeToken;
    }

    /**
     * @param array<mixed> $command
     * @return array<mixed>
     */
    private function runCommand(array $command): array
    {
        try {
            return $this->manager->command($command, $this->database, $this->options);
        } catch (Throwable $throwable) {
            throw new CursorExpiredException('MongoDB cursor could not be consumed: ' . $throwable->getMessage(), 0, $throwable);
        }
    }
}
