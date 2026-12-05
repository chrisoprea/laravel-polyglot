<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Polyglot\Bridge\Core\Bridge;

/**
 * @method static \Google\Protobuf\Internal\Message call(string|\Polyglot\Bridge\Core\Operation\OperationId $operation, \Google\Protobuf\Internal\Message $input, \Polyglot\Bridge\Core\Context\ExecutionContext|null $context = null)
 * @method static string dispatch(string|\Polyglot\Bridge\Core\Operation\OperationId $operation, \Google\Protobuf\Internal\Message $input, \Polyglot\Bridge\Core\Context\ExecutionContext|null $context = null)
 * @method static \Polyglot\Bridge\Core\OperationCall operation(string|\Polyglot\Bridge\Core\Operation\OperationId $operation)
 * @method static \Polyglot\Bridge\Core\Routing\Route route(string|\Polyglot\Bridge\Core\Operation\OperationId $operation)
 *
 * @see \Polyglot\Bridge\Core\Bridge
 */
class Polyglot extends Facade
{
    /**
     * Get the registered name of the component.
     */
    protected static function getFacadeAccessor(): string
    {
        return Bridge::class;
    }
}
