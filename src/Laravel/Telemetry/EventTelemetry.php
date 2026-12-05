<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Telemetry;

use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use Polyglot\Bridge\Core\Shadow\Comparison;
use Polyglot\Bridge\Core\Telemetry\Execution;
use Polyglot\Bridge\Core\Telemetry\Telemetry;
use Polyglot\Bridge\Laravel\Events\OperationExecuted;
use Polyglot\Bridge\Laravel\Events\ShadowCompared;
use Throwable;

class EventTelemetry implements Telemetry
{
    /**
     * Create a new event telemetry instance.
     */
    public function __construct(
        protected Dispatcher $events,
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function measure(Execution $execution, Closure $callback): mixed
    {
        $startedAt = hrtime(true);

        try {
            $result = $callback($execution->context);
        } catch (Throwable $e) {
            $this->events->dispatch(new OperationExecuted($execution, $this->since($startedAt), $e));

            throw $e;
        }

        $this->events->dispatch(new OperationExecuted($execution, $this->since($startedAt)));

        return $result;
    }

    /**
     * {@inheritdoc}
     */
    public function compared(Comparison $comparison): void
    {
        $this->events->dispatch(new ShadowCompared($comparison));
    }

    /**
     * Get the milliseconds elapsed since the given time.
     */
    protected function since(int $startedAt): float
    {
        return round((hrtime(true) - $startedAt) / 1e6, 2);
    }
}
