<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Async;

use Illuminate\Contracts\Bus\Dispatcher;
use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Driver\AsyncDriver;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Envelope\V1\Envelope;
use Throwable;

class LocalQueueDriver implements AsyncDriver
{
    /**
     * Create a new local queue driver instance.
     *
     * @param  array{connection?: string|null, queue?: string|null}  $config
     */
    public function __construct(
        protected Dispatcher $bus,
        protected array $config = [],
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function dispatch(OperationDefinition $operation, Envelope $envelope, array $endpoint): void
    {
        $job = (new RunOperation(base64_encode($envelope->serializeToString())))
            ->onConnection($this->config['connection'] ?? null)
            ->onQueue($this->config['queue'] ?? null);

        try {
            $this->bus->dispatch($job);
        } catch (Throwable $e) {
            throw new PolyglotException(ErrorCode::Unavailable, 'polyglot.queue_unavailable', "Unable to enqueue [{$operation->id}]: {$e->getMessage()}", operation: $operation->id->value, previous: $e);
        }
    }
}
