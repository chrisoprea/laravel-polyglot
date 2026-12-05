<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Shadow;

use Google\Protobuf\Internal\Message;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Contract\OperationDefinition;

interface ShadowQueue
{
    /**
     * Queue a call of the shadow implementation, to compare it with the primary output.
     */
    public function push(OperationDefinition $operation, string $implementation, Message $input, Message $output, ExecutionContext $context): void;
}
