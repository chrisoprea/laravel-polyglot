<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class OnCompletion
{
    /**
     * Create a new attribute instance.
     *
     * The first parameter of the annotated method selects the outcome: the
     * operation's output message for success, or a PolyglotException for
     * failure. An ExecutionContext and a "string $requestId" may follow.
     */
    public function __construct(
        public string $operation,
    ) {
    }
}
