<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Driver;

use Google\Protobuf\Internal\Message;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Contract\OperationDefinition;

interface Driver
{
    /**
     * Execute the operation and return its output message.
     *
     * @param  array<string, mixed>  $endpoint
     *
     * @throws \Polyglot\Bridge\Core\Error\PolyglotException
     */
    public function execute(OperationDefinition $operation, Message $input, ExecutionContext $context, array $endpoint): Message;
}
