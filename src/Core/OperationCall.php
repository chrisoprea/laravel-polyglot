<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core;

use Google\Protobuf\Internal\Message;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Operation\OperationId;

class OperationCall
{
    /**
     * Create a new operation call instance.
     */
    public function __construct(
        protected Bridge $bridge,
        public readonly OperationId $operation,
    ) {
    }

    /**
     * Call the synchronous operation.
     */
    public function __invoke(Message $input, ?ExecutionContext $context = null): Message
    {
        return $this->bridge->call($this->operation, $input, $context);
    }

    /**
     * Dispatch the asynchronous operation and return its request id.
     */
    public function dispatch(Message $input, ?ExecutionContext $context = null): string
    {
        return $this->bridge->dispatch($this->operation, $input, $context);
    }
}
