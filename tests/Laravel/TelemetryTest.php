<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use OpenTelemetry\SDK\Metrics\Data\Histogram;
use OpenTelemetry\SDK\Metrics\MeterProvider;
use OpenTelemetry\SDK\Metrics\MetricExporter\InMemoryExporter as MetricExporter;
use OpenTelemetry\SDK\Metrics\MetricReader\ExportingReader;
use OpenTelemetry\SDK\Trace\SpanExporter\InMemoryExporter as SpanExporter;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;
use Polyglot\Bridge\Core\Bridge;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Driver\Http\HttpTransport;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Routing\Resolver;
use Polyglot\Bridge\Core\Telemetry\OpenTelemetry;
use Polyglot\Bridge\Core\Telemetry\Telemetry;
use Polyglot\Bridge\Core\Telemetry\TelemetryStack;
use Polyglot\Bridge\Laravel\Events\OperationExecuted;
use Polyglot\Bridge\Laravel\Facades\Polyglot;
use Polyglot\Bridge\Tests\Fixtures\FakeNativeService;
use Polyglot\Bridge\Tests\Fixtures\RecordingLogger;
use Polyglot\Contracts\Identity\User\V1\FindRequest;

const TRACEPARENT = '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01';

function useNative(FakeNativeService $service = new FakeNativeService): FakeNativeService
{
    config()->set('polyglot.routing.operations', ['identity.user.find' => 'go']);

    app()->instance(HttpTransport::class, $service);
    app()->forgetInstance(Resolver::class);
    app()->forgetInstance(Bridge::class);

    Polyglot::clearResolvedInstances();

    return $service;
}

it('fires an event for every execution', function () {
    Event::fake([OperationExecuted::class]);

    Polyglot::call('identity.user.find', new FindRequest(['user_id' => 'u-1']));

    expect(fn () => Polyglot::call('identity.user.find', new FindRequest(['user_id' => 'missing'])))->toThrow(PolyglotException::class);

    Event::assertDispatchedTimes(OperationExecuted::class, 2);
    Event::assertDispatched(OperationExecuted::class, fn (OperationExecuted $event) => $event->successful()
        && $event->execution->implementation === 'php'
        && $event->execution->operation->id->value === 'identity.user.find');
    Event::assertDispatched(OperationExecuted::class, fn (OperationExecuted $event) => ! $event->successful()
        && $event->exception instanceof PolyglotException);
});

it('traces executions and propagates the trace to the native implementation', function () {
    $spans = new SpanExporter;
    $metrics = new MetricExporter;
    $reader = new ExportingReader($metrics);

    app()->instance(Telemetry::class, new TelemetryStack([new OpenTelemetry(
        new TracerProvider(new SimpleSpanProcessor($spans)),
        MeterProvider::builder()->addReader($reader)->build(),
    )]));

    $service = useNative();

    Polyglot::call('identity.user.find', new FindRequest(['user_id' => 'u-1']), ExecutionContext::create()->withTraceparent(TRACEPARENT));

    [$span] = $spans->getSpans();
    $sent = $service->requests[0]['headers']['traceparent'];

    expect($span->getName())->toBe('polyglot identity.user.find')
        ->and($span->getTraceId())->toBe('4bf92f3577b34da6a3ce929d0e0e4736')
        ->and($span->getParentSpanId())->toBe('00f067aa0ba902b7')
        ->and($span->getAttributes()->get('polyglot.implementation'))->toBe('go')
        ->and($sent)->toBe("00-{$span->getTraceId()}-{$span->getSpanId()}-01");

    $reader->collect();

    $duration = collect($metrics->collect())->firstWhere('name', 'polyglot.operation.duration');

    expect($duration->data)->toBeInstanceOf(Histogram::class)
        ->and([...$duration->data->dataPoints][0]->attributes->toArray())->toMatchArray([
            'operation' => 'identity.user.find',
            'implementation' => 'go',
            'outcome' => 'ok',
        ]);
});

it('sends the actor token to the implementation but never logs it', function () {
    $logger = new RecordingLogger;

    app()->instance('log', $logger);

    $service = useNative();

    Polyglot::call('identity.user.find', new FindRequest(['user_id' => 'u-1']), ExecutionContext::create()->withActorToken('secret-token'));

    expect($service->requests[0]['headers']['X-Actor-Token'])->toBe('secret-token')
        ->and($logger->records)->not->toBeEmpty()
        ->and(json_encode($logger->records))->not->toContain('secret-token')
        ->and(print_r(ExecutionContext::create()->withActorToken('secret-token'), true))->not->toContain('secret-token');
});
