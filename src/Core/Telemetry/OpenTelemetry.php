<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Telemetry;

use Closure;
use OpenTelemetry\API\Metrics\CounterInterface;
use OpenTelemetry\API\Metrics\HistogramInterface;
use OpenTelemetry\API\Metrics\MeterProviderInterface;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\API\Trace\TracerInterface;
use OpenTelemetry\API\Trace\TracerProviderInterface;
use Polyglot\Bridge\Core\Shadow\Comparison;
use Throwable;

class OpenTelemetry implements Telemetry
{
    /**
     * The instrumentation scope name.
     */
    public const SCOPE = 'chrisoprea/laravel-polyglot';

    /**
     * The tracer the spans are created with.
     */
    protected TracerInterface $tracer;

    /**
     * The duration of operation executions, in milliseconds.
     */
    protected HistogramInterface $duration;

    /**
     * The number of shadow comparisons, by result.
     */
    protected CounterInterface $comparisons;

    /**
     * The number of fields a shadow implementation disagreed on.
     */
    protected CounterInterface $mismatches;

    /**
     * Create a new OpenTelemetry instance.
     */
    public function __construct(TracerProviderInterface $tracers, MeterProviderInterface $meters)
    {
        $this->tracer = $tracers->getTracer(static::SCOPE);

        $meter = $meters->getMeter(static::SCOPE);

        $this->duration = $meter->createHistogram('polyglot.operation.duration', 'ms', 'Duration of operation executions.');
        $this->comparisons = $meter->createCounter('polyglot.shadow.comparisons', '{comparison}', 'Shadow comparisons by result.');
        $this->mismatches = $meter->createCounter('polyglot.shadow.mismatches', '{field}', 'Fields a shadow implementation disagreed on.');
    }

    /**
     * {@inheritdoc}
     */
    public function measure(Execution $execution, Closure $callback): mixed
    {
        $propagator = TraceContextPropagator::getInstance();

        $parent = $propagator->extract(array_filter(['traceparent' => $execution->context->traceparent]));

        $span = $this->tracer->spanBuilder("polyglot {$execution->operation->id}")
            ->setParent($parent)
            ->setSpanKind($execution->async ? SpanKind::KIND_PRODUCER : SpanKind::KIND_CLIENT)
            ->setAttributes($this->spanAttributes($execution))
            ->startSpan();

        $carrier = [];

        $propagator->inject($carrier, null, $span->storeInContext($parent));

        $startedAt = hrtime(true);
        $error = null;

        try {
            return $callback($execution->context->withTraceparent($carrier['traceparent'] ?? $execution->context->traceparent));
        } catch (Throwable $e) {
            $error = $e;

            $span->setStatus(StatusCode::STATUS_ERROR, Execution::outcome($e));

            throw $e;
        } finally {
            $span->setAttribute('polyglot.outcome', Execution::outcome($error));
            $span->end();

            $this->duration->record((hrtime(true) - $startedAt) / 1e6, [
                ...$execution->attributes(),
                'outcome' => Execution::outcome($error),
            ]);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function compared(Comparison $comparison): void
    {
        $attributes = [
            'operation' => $comparison->operation->id->value,
            'implementation' => $comparison->implementation,
        ];

        $this->comparisons->add(1, [
            ...$attributes,
            'result' => match (true) {
                $comparison->error !== null => 'error',
                $comparison->matches() => 'match',
                default => 'mismatch',
            },
        ]);

        foreach (array_keys($comparison->differences) as $field) {
            $this->mismatches->add(1, [...$attributes, 'field' => (string) preg_replace('/\[\d+\]/', '[]', $field)]);
        }
    }

    /**
     * Get the attributes of the span of an execution.
     *
     * @return array<string, string|bool>
     */
    protected function spanAttributes(Execution $execution): array
    {
        return [
            'rpc.system' => 'polyglot',
            'rpc.method' => $execution->operation->id->value,
            'polyglot.implementation' => $execution->implementation,
            'polyglot.contract' => $execution->operation->contractVersion,
            'polyglot.route' => $execution->route->reason,
            'polyglot.canary' => $execution->route->canary,
            'polyglot.fallback' => $execution->isFallback(),
            'polyglot.correlation_id' => $execution->context->correlationId,
        ];
    }
}
