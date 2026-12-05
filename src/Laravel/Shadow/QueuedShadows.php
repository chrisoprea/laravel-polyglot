<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Shadow;

use Google\Protobuf\Internal\Message;
use Illuminate\Contracts\Bus\Dispatcher;
use Polyglot\Bridge\Core\Async\EnvelopeCodec;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Shadow\ShadowQueue;

class QueuedShadows implements ShadowQueue
{
    /**
     * Create a new queued shadows instance.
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
    public function push(OperationDefinition $operation, string $implementation, Message $input, Message $output, ExecutionContext $context): void
    {
        $context = EnvelopeCodec::contextMessage($context);

        $context->clearDeadline();

        $job = new CompareShadow(
            $operation->id->value,
            $implementation,
            base64_encode($input->serializeToString()),
            base64_encode($output->serializeToString()),
            base64_encode($context->serializeToString()),
        );

        $this->bus->dispatch($job
            ->onConnection($this->config['connection'] ?? null)
            ->onQueue($this->config['queue'] ?? null));
    }
}
