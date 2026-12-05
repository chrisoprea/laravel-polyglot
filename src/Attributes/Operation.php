<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Attributes;

use Attribute;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Container\ContextualAttribute;
use Polyglot\Bridge\Core\Bridge;
use Polyglot\Bridge\Core\OperationCall;

#[Attribute(Attribute::TARGET_PARAMETER)]
class Operation implements ContextualAttribute
{
    /**
     * Create a new attribute instance.
     */
    public function __construct(
        public string $id,
    ) {
    }

    /**
     * Resolve the operation call.
     */
    public static function resolve(self $attribute, Container $container): OperationCall
    {
        return $container->make(Bridge::class)->operation($attribute->id);
    }
}
