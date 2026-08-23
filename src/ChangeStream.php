<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB;

use IteratorAggregate;
use OpenYam\HyperfMongoDB\Exception\CursorExpiredException;
use stdClass;
use Traversable;

/** @implements IteratorAggregate<int, array<string, mixed>> */
class ChangeStream implements IteratorAggregate
{
    private Cursor $cursor;

    private mixed $resumeToken = null;

    /**
     * @param array<mixed> $pipeline
     * @param array<mixed> $options
     */
    public function __construct(
        private DatabaseManager $manager,
        private string $database,
        private string $collection,
        private array $pipeline = [],
        private array $options = [],
    ) {
        $this->cursor = $this->makeCursor();
    }

    public function getIterator(): Traversable
    {
        $attempts = 0;
        $maximum = max(0, (int)($this->options['resumeAttempts'] ?? 3));

        while (true) {
            try {
                foreach ($this->cursor as $event) {
                    $this->resumeToken = ((array)$event)['_id'] ?? $this->cursor->getResumeToken() ?? $this->resumeToken;
                    yield $event;
                }

                return;
            } catch (CursorExpiredException $exception) {
                $this->resumeToken = $this->cursor->getResumeToken() ?? $this->resumeToken;
                if (! $this->isResumable($exception) || $this->resumeToken === null || $attempts++ >= $maximum) {
                    throw $exception;
                }
                unset($this->options['startAfter'], $this->options['startAtOperationTime']);
                $this->options['resumeAfter'] = $this->resumeToken;
                $this->cursor = $this->makeCursor();
            }
        }
    }

    public function getResumeToken(): mixed
    {
        return $this->cursor->getResumeToken() ?? $this->resumeToken;
    }

    private function makeCursor(): Cursor
    {
        $pipeline = $this->pipeline;
        $options = $this->options;
        $changeStream = array_intersect_key($options, array_flip([
            'fullDocument', 'fullDocumentBeforeChange', 'resumeAfter', 'startAfter', 'startAtOperationTime', 'showExpandedEvents',
        ]));
        array_unshift($pipeline, ['$changeStream' => $changeStream ?: new stdClass()]);
        $command = [
            'aggregate' => $this->collection,
            'pipeline' => $pipeline,
            'cursor' => ['batchSize' => (int)($options['batchSize'] ?? 100)],
            '_batchSize' => (int)($options['batchSize'] ?? 100),
            '_maxAwaitTimeMS' => (int)($options['maxAwaitTimeMS'] ?? 1000),
        ];

        return new Cursor($this->manager, $this->database, $this->collection, $command);
    }

    private function isResumable(CursorExpiredException $exception): bool
    {
        $previous = $exception->getPrevious();
        if (is_object($previous) && method_exists($previous, 'hasErrorLabel') && $previous->hasErrorLabel('ResumableChangeStreamError')) {
            return true;
        }
        $message = strtolower($exception->getMessage());
        foreach (['cursor not found', 'network', 'socket', 'connection', 'interrupted', 'timeout', 'timed out'] as $fragment) {
            if (str_contains($message, $fragment)) {
                return true;
            }
        }

        return false;
    }

    public function close(): void
    {
        $this->cursor->close();
    }
}
