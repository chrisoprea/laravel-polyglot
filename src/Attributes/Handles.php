<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
class Handles
{
    /**
     * Create a new attribute instance.
     *
     * The annotated method (or "__invoke" on a class) receives the
     * operation's input message and returns its output message.
     */
    public function __construct(
        public string $operation,
    ) {
    }
}
