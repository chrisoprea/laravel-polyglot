<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Async;

use Google\Protobuf\Internal\Message;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Container\Container;
use Polyglot\Bridge\Core\Async\EnvelopeCodec;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Registry\Registry;
use Polyglot\Envelope\V1\Completion;
use Throwable;

class Completions
{
    /**
     * Create a new completions instance.
     */
    public function __construct(
        protected Registry $registry,
        protected Container $container,
        protected Cache $inbox,
        protected int $ttl = 86400,
    ) {
    }

    /**
     * Deliver the completion to its listeners, once per request.
     *
     * Returns false when the request was already completed. When a listener
     * fails, the completion is released so that it can be delivered again.
     *
     * @throws \Polyglot\Bridge\Core\Error\PolyglotException
     */
    public function receive(Completion $completion): bool
    {
        $operation = $this->registry->definition($completion->getOperation());

        if ($completion->getRequestId() === '' || (! $completion->hasResult() && ! $completion->hasError())) {
            throw new PolyglotException(ErrorCode::InvalidArgument, 'polyglot.completion_invalid', 'A completion needs a request id and a result or an error.', operation: $operation->id->value);
        }

        $key = 'polyglot:inbox:'.$completion->getRequestId();

        if (! $this->inbox->add($key, $completion->getId(), $this->ttl)) {
            return false;
        }

        try {
            $this->notify($completion, $completion->hasResult()
                ? EnvelopeCodec::output($operation, $completion)
                : EnvelopeCodec::error($completion));
        } catch (Throwable $e) {
            $this->inbox->forget($key);

            throw $e;
        }

        return true;
    }

    /**
     * Call the listeners interested in the outcome.
     */
    protected function notify(Completion $completion, Message|PolyglotException $outcome): void
    {
        $on = $outcome instanceof PolyglotException ? 'failure' : 'success';

        $context = EnvelopeCodec::context($completion->getContext())->causedBy($completion->getRequestId());

        foreach ($this->registry->listeners($completion->getOperation()) as $listener) {
            if ($listener['on'] !== $on) {
                continue;
            }

            $this->container->call([$this->container->make($listener['class']), $listener['method']], [
                $listener['parameter'] => $outcome,
                ExecutionContext::class => $context,
                'requestId' => $completion->getRequestId(),
            ]);
        }
    }
}
