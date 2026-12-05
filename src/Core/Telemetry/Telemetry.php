<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Telemetry;

use Closure;
use Polyglot\Bridge\Core\Shadow\Comparison;

interface Telemetry
{
    /**
     * Run the execution of an operation, measuring it.
     *
     * The callback receives the context to propagate, which may carry a new
     * trace context, and its result is returned unchanged.
     *
     * @template TResult
     *
     * @param  \Closure(\Polyglot\Bridge\Core\Context\ExecutionContext): TResult  $callback
     * @return TResult
     */
    public function measure(Execution $execution, Closure $callback): mixed;

    /**
     * Record the outcome of a shadow comparison.
     */
    public function compared(Comparison $comparison): void;
}
