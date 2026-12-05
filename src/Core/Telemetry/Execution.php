<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Telemetry;

use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Routing\Route;
use Throwable;

class Execution
{
    /**
     * Create a new execution instance.
     */
    public function __construct(
        public readonly OperationDefinition $operation,
        public readonly Route $route,
        public readonly string $implementation,
        public readonly ExecutionContext $context,
        public readonly bool $async = false,
    ) {
    }

    /**
     * Determine if the execution is a fallback from the routed implementation.
     */
    public function isFallback(): bool
    {
        return $this->implementation !== $this->route->implementation;
    }

    /**
     * Get the outcome of the execution for metrics, e.g. "ok" or "not_found".
     */
    public static function outcome(?Throwable $e): string
    {
        return match (true) {
            $e === null => 'ok',
            $e instanceof PolyglotException => $e->errorCode->connectName(),
            default => 'exception',
        };
    }

    /**
     * Get the attributes that describe the execution.
     *
     * @return array<string, string|bool>
     */
    public function attributes(): array
    {
        return [
            'operation' => $this->operation->id->value,
            'implementation' => $this->implementation,
            'mode' => $this->async ? 'async' : 'sync',
            'canary' => $this->route->canary,
            'fallback' => $this->isFallback(),
        ];
    }
}
