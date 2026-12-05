<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Telemetry;

use Closure;
use Polyglot\Bridge\Core\Shadow\Comparison;

class TelemetryStack implements Telemetry
{
    /**
     * Create a new telemetry stack instance.
     *
     * @param  list<\Polyglot\Bridge\Core\Telemetry\Telemetry>  $telemetry
     */
    public function __construct(
        protected array $telemetry = [],
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function measure(Execution $execution, Closure $callback): mixed
    {
        $pipeline = array_reduce(
            array_reverse($this->telemetry),
            fn (Closure $next, Telemetry $telemetry) => fn ($context) => $telemetry->measure(
                new Execution($execution->operation, $execution->route, $execution->implementation, $context, $execution->async), $next,
            ),
            $callback,
        );

        return $pipeline($execution->context);
    }

    /**
     * {@inheritdoc}
     */
    public function compared(Comparison $comparison): void
    {
        foreach ($this->telemetry as $telemetry) {
            $telemetry->compared($comparison);
        }
    }
}
