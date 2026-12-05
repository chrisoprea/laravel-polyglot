<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Events;

use Polyglot\Bridge\Core\Telemetry\Execution;
use Throwable;

class OperationExecuted
{
    /**
     * Create a new event instance.
     */
    public function __construct(
        public Execution $execution,
        public float $duration,
        public ?Throwable $exception = null,
    ) {
    }

    /**
     * Determine if the execution succeeded.
     */
    public function successful(): bool
    {
        return $this->exception === null;
    }
}
