<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Async;

use Closure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Polyglot\Bridge\Core\Async\EnvelopeCodec;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Driver\LocalDriver;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Registry\Registry;
use Polyglot\Envelope\V1\Completion;
use Polyglot\Envelope\V1\Envelope;
use Throwable;

class RunOperation implements ShouldQueue
{
    use InteractsWithQueue, Queueable;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public string $envelope,
    ) {
        $this->tries = max(1, $this->envelope()->getMaxAttempts());
    }

    /**
     * Execute the job.
     */
    public function handle(Registry $registry, LocalDriver $driver, Completions $completions, Container $container): void
    {
        $envelope = $this->envelope();

        $context = EnvelopeCodec::context($envelope->getContext())->causedBy($envelope->getId());

        $this->withContext($container, $context, fn () => $completions->receive($this->run($registry, $driver, $envelope, $context)));
    }

    /**
     * Run the operation and create its completion.
     */
    protected function run(Registry $registry, LocalDriver $driver, Envelope $envelope, ExecutionContext $context): Completion
    {
        $operation = $registry->definition($envelope->getOperation());

        try {
            if ($context->isExpired()) {
                throw new PolyglotException(ErrorCode::DeadlineExceeded, 'polyglot.deadline', "The deadline passed before [{$operation->id}] started.", operation: $operation->id->value);
            }

            $output = $driver->execute($operation, EnvelopeCodec::input($operation, $envelope), $context, []);

            $completion = EnvelopeCodec::succeeded($envelope, $output);
        } catch (PolyglotException $e) {
            if ($e->retryable && $this->attempts() < $this->tries) {
                throw $e;
            }

            $completion = EnvelopeCodec::failed($envelope, $e);
        }

        return $completion;
    }

    /**
     * Run the callback with the given context as the current one, then restore the previous one.
     */
    protected function withContext(Container $container, ExecutionContext $context, Closure $callback): void
    {
        $previous = $container->resolved(ExecutionContext::class) ? $container->make(ExecutionContext::class) : null;

        $container->instance(ExecutionContext::class, $context);

        try {
            $callback();
        } finally {
            $previous
                ? $container->instance(ExecutionContext::class, $previous)
                : $container->forgetInstance(ExecutionContext::class);
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(Throwable $e): void
    {
        app(Completions::class)->receive($this->failure($e));
    }

    /**
     * Get the display name for the queued job.
     */
    public function displayName(): string
    {
        return 'polyglot:'.$this->envelope()->getOperation();
    }

    /**
     * Create the completion reporting the failure.
     */
    protected function failure(Throwable $e): Completion
    {
        if (! $e instanceof PolyglotException) {
            $e = new PolyglotException(ErrorCode::Internal, 'polyglot.worker_failed', 'The operation failed.', previous: $e);
        }

        return EnvelopeCodec::failed($this->envelope(), $e);
    }

    /**
     * Decode the envelope carried by the job.
     */
    protected function envelope(): Envelope
    {
        $envelope = new Envelope;

        $envelope->mergeFromString((string) base64_decode($this->envelope, true));

        return $envelope;
    }
}
