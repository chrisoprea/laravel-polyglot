<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core;

use Closure;
use Google\Protobuf\Internal\Message;
use Polyglot\Bridge\Core\Async\EnvelopeCodec;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Driver\AsyncDriver;
use Polyglot\Bridge\Core\Driver\Driver;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Operation\OperationId;
use Polyglot\Bridge\Core\Registry\Registry;
use Polyglot\Bridge\Core\Resilience\CircuitBreaker;
use Polyglot\Bridge\Core\Routing\Resolver;
use Polyglot\Bridge\Core\Routing\Route;
use Polyglot\Bridge\Core\Shadow\Comparator;
use Polyglot\Bridge\Core\Shadow\Comparison;
use Polyglot\Bridge\Core\Shadow\ShadowQueue;
use Polyglot\Bridge\Core\Telemetry\Execution;
use Polyglot\Bridge\Core\Telemetry\Telemetry;
use Polyglot\Bridge\Core\Telemetry\TelemetryStack;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

class Bridge
{
    /**
     * Create a new bridge instance.
     *
     * @param  array<string, \Polyglot\Bridge\Core\Driver\Driver|\Polyglot\Bridge\Core\Driver\AsyncDriver>  $drivers
     * @param  \Closure(): \Polyglot\Bridge\Core\Context\ExecutionContext  $context
     */
    public function __construct(
        protected Registry $registry,
        protected Resolver $resolver,
        protected array $drivers,
        protected Closure $context,
        protected LoggerInterface $logger = new NullLogger,
        protected ?ShadowQueue $shadows = null,
        protected Telemetry $telemetry = new TelemetryStack,
        protected ?CircuitBreaker $circuits = null,
    ) {
    }

    /**
     * Call a synchronous operation and return its output.
     *
     * @throws \Polyglot\Bridge\Core\Error\PolyglotException
     */
    public function call(string|OperationId $operation, Message $input, ?ExecutionContext $context = null): Message
    {
        $operation = $this->registry->definition($operation);

        $this->ensureMode($operation, async: false);

        $context = $this->prepareContext($operation, $input, $context ?? ($this->context)(), applyTimeout: true);

        $route = $this->resolver->resolve($operation, $context);

        $output = $this->attempt($operation, $route, $context, fn (string $implementation, ExecutionContext $context) => $this->execute($implementation, $operation, $input, $context));

        if ($route->shadow !== null) {
            $this->shadow($operation, $route->shadow, $input, $output, $context);
        }

        return $output;
    }

    /**
     * Dispatch an asynchronous operation and return its request id.
     *
     * The outcome is delivered later to the operation's completion listeners.
     *
     * @throws \Polyglot\Bridge\Core\Error\PolyglotException
     */
    public function dispatch(string|OperationId $operation, Message $input, ?ExecutionContext $context = null): string
    {
        $operation = $this->registry->definition($operation);

        $this->ensureMode($operation, async: true);

        $context = $this->prepareContext($operation, $input, $context ?? ($this->context)(), applyTimeout: false);

        $route = $this->resolver->resolve($operation, $context);

        return $this->attempt($operation, $route, $context, fn (string $implementation, ExecutionContext $context) => $this->enqueue($implementation, $operation, $input, $context));
    }

    /**
     * Call the given implementation directly and compare its output with the expected one.
     *
     * @throws \Polyglot\Bridge\Core\Error\PolyglotException
     */
    public function compare(string|OperationId $operation, string $implementation, Message $input, Message $expected, ExecutionContext $context): Comparison
    {
        $operation = $this->registry->definition($operation);

        $context = $this->prepareContext($operation, $input, $context, applyTimeout: true);

        $execution = new Execution($operation, new Route($implementation, reason: 'shadow'), $implementation, $context);

        try {
            $actual = $this->telemetry->measure($execution, fn (ExecutionContext $context) => $this->execute($implementation, $operation, $input, $context));

            $comparison = new Comparison($operation, $implementation, Comparator::differences($operation, $expected, $actual));
        } catch (PolyglotException $e) {
            $comparison = new Comparison($operation, $implementation, error: $e);
        }

        if (! $comparison->matches()) {
            $this->logger->warning('polyglot.shadow_mismatch', $comparison->toLogArray());
        }

        $this->telemetry->compared($comparison);

        return $comparison;
    }

    /**
     * Get a callable bound to an operation.
     */
    public function operation(string|OperationId $operation): OperationCall
    {
        return new OperationCall($this, $this->registry->definition($operation)->id);
    }

    /**
     * Get the route an operation currently takes.
     */
    public function route(string|OperationId $operation, ?ExecutionContext $context = null): Route
    {
        return $this->resolver->resolve($this->registry->definition($operation), $context ?? ($this->context)());
    }

    /**
     * Run the callback on the routed implementation, falling back when it certainly did not run.
     *
     * @template TResult
     *
     * @param  \Closure(string, \Polyglot\Bridge\Core\Context\ExecutionContext): TResult  $callback
     * @return TResult
     */
    protected function attempt(OperationDefinition $operation, Route $route, ExecutionContext $context, Closure $callback): mixed
    {
        $run = fn (string $implementation) => $this->telemetry->measure(
            new Execution($operation, $route, $implementation, $context, $operation->async),
            fn (ExecutionContext $context) => $callback($implementation, $context),
        );

        $startedAt = hrtime(true);

        try {
            $result = $run($route->implementation);
        } catch (PolyglotException $e) {
            if ($route->fallback === null || ! $e->errorCode->allowsFallback()) {
                $this->log($operation, $route, $route->implementation, $startedAt, $context, $e);

                throw $e;
            }

            $result = $run($route->fallback);

            $this->log($operation, $route, $route->fallback, $startedAt, $context, $e);

            return $result;
        }

        $this->log($operation, $route, $route->implementation, $startedAt, $context);

        return $result;
    }

    /**
     * Execute a synchronous operation on the given implementation.
     */
    protected function execute(string $implementation, OperationDefinition $operation, Message $input, ExecutionContext $context): Message
    {
        if ($implementation === Route::LOCAL) {
            return $this->driver('local', Driver::class)->execute($operation, $input, $context, ['driver' => 'local']);
        }

        $endpoint = $this->resolver->endpoint($implementation);

        $execute = fn () => $this->driver($endpoint['driver'] ?? 'connect', Driver::class)->execute($operation, $input, $context, $endpoint);

        return $this->circuits
            ? $this->circuits->call($implementation, $execute, $endpoint['circuit'] ?? [], $operation->id->value)
            : $execute();
    }

    /**
     * Enqueue an asynchronous operation on the given implementation.
     */
    protected function enqueue(string $implementation, OperationDefinition $operation, Message $input, ExecutionContext $context): string
    {
        $queue = $implementation === Route::LOCAL
            ? ['driver' => 'local-queue']
            : $this->resolver->endpoint($implementation)['queue'] ?? throw new PolyglotException(
                ErrorCode::Unimplemented, 'polyglot.no_queue', "Endpoint [{$implementation}] has no queue configured.", operation: $operation->id->value,
            );

        $envelope = EnvelopeCodec::envelope($operation, $input, $context, (int) ($queue['tries'] ?? 3));

        $this->driver($queue['driver'] ?? 'laravel-native', AsyncDriver::class)->dispatch($operation, $envelope, $queue);

        return $envelope->getId();
    }

    /**
     * Queue the shadow call, without ever failing the primary one.
     */
    protected function shadow(OperationDefinition $operation, string $implementation, Message $input, Message $output, ExecutionContext $context): void
    {
        if ($this->shadows === null) {
            return;
        }

        try {
            $this->shadows->push($operation, $implementation, $input, $output, $context);
        } catch (Throwable $e) {
            $this->logger->warning('polyglot.shadow_failed', [
                'operation' => $operation->id->value,
                'implementation' => $implementation,
                'exception' => $e::class,
            ]);
        }
    }

    /**
     * Get a registered driver of the given type.
     *
     * @template TDriver of object
     *
     * @param  class-string<TDriver>  $type
     * @return TDriver
     */
    protected function driver(string $name, string $type): object
    {
        $driver = $this->drivers[$name] ?? null;

        if (! $driver instanceof $type) {
            throw new PolyglotException(ErrorCode::Unimplemented, 'polyglot.unknown_driver', "Driver [{$name}] is not registered as [{$type}].");
        }

        return $driver;
    }

    /**
     * Ensure the operation is invoked in its declared execution mode.
     */
    protected function ensureMode(OperationDefinition $operation, bool $async): void
    {
        if ($operation->async === $async) {
            return;
        }

        throw new PolyglotException(
            ErrorCode::FailedPrecondition,
            'polyglot.execution_mode',
            $operation->async
                ? "Operation [{$operation->id}] is asynchronous, use dispatch()."
                : "Operation [{$operation->id}] is synchronous, use call().",
            operation: $operation->id->value,
        );
    }

    /**
     * Validate the input and prepare the context of an invocation.
     */
    protected function prepareContext(OperationDefinition $operation, Message $input, ExecutionContext $context, bool $applyTimeout): ExecutionContext
    {
        if (! $input instanceof $operation->inputClass) {
            throw new PolyglotException(ErrorCode::InvalidArgument, 'polyglot.input_type', "Operation [{$operation->id}] expects [{$operation->inputClass}], got [".$input::class.'].', operation: $operation->id->value);
        }

        if ($operation->requiresIdempotencyKey && ! $context->idempotencyKey) {
            throw new PolyglotException(ErrorCode::InvalidArgument, 'polyglot.idempotency_key_required', "Operation [{$operation->id}] requires an idempotency key.", operation: $operation->id->value);
        }

        if ($applyTimeout && $operation->defaultTimeoutMs > 0) {
            $context = $context->withTimeout($operation->defaultTimeoutMs);
        }

        if ($context->isExpired()) {
            throw new PolyglotException(ErrorCode::DeadlineExceeded, 'polyglot.deadline', "The deadline passed before [{$operation->id}] started.", operation: $operation->id->value);
        }

        return $context;
    }

    /**
     * Log the invocation.
     */
    protected function log(OperationDefinition $operation, Route $route, string $implementation, int $startedAt, ExecutionContext $context, ?PolyglotException $error = null): void
    {
        $this->logger->debug('polyglot.call', [
            'operation' => $operation->id->value,
            'contract' => $operation->contractVersion,
            'implementation' => $implementation,
            'route' => $route->reason,
            'fallback' => $implementation !== $route->implementation,
            'canary' => $route->canary,
            'shadow' => $route->shadow,
            'duration_ms' => round((hrtime(true) - $startedAt) / 1e6, 2),
            'error' => $error?->errorCode->protoName(),
            'error_reason' => $error?->reason,
            ...$context->toLogArray(),
        ]);
    }
}
