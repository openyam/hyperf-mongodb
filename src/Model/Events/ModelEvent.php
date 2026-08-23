<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB\Model\Events;

use OpenYam\HyperfMongoDB\Model\Model;
use Psr\EventDispatcher\StoppableEventInterface;

class ModelEvent implements StoppableEventInterface
{
    private bool $stopped = false;

    public function __construct(public Model $model, public string $name)
    {
    }

    public function stopPropagation(): void
    {
        $this->stopped = true;
    }

    public function isPropagationStopped(): bool
    {
        return $this->stopped;
    }
}
