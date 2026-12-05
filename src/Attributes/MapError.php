<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Attributes;

use Attribute;
use Polyglot\Bridge\Core\Error\ErrorCode;

#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class MapError
{
    /**
     * Create a new attribute instance.
     *
     * Exceptions that are not mapped are rethrown unchanged.
     *
     * @param  class-string<\Throwable>  $exception
     */
    public function __construct(
        public string $exception,
        public ErrorCode $code,
        public string $reason = '',
        public bool $retryable = false,
    ) {
    }
}
