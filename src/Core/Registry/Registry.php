<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Registry;

use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Operation\OperationId;

/**
 * @phpstan-type ErrorMap array{exception: class-string<\Throwable>, code: int, reason: string, retryable: bool}
 * @phpstan-type Handler array{class: class-string, method: string, errors: list<ErrorMap>}
 * @phpstan-type Listener array{class: class-string, method: string, on: 'success'|'failure', parameter: string}
 */
class Registry
{
    /**
     * Create a new registry instance.
     *
     * @param  array<string, OperationDefinition>  $operations
     * @param  array<string, Handler>  $handlers
     * @param  array<string, list<Listener>>  $listeners
     */
    public function __construct(
        protected array $operations,
        protected array $handlers = [],
        protected array $listeners = [],
    ) {
    }

    /**
     * Get the definition of an operation.
     *
     * @throws \Polyglot\Bridge\Core\Error\PolyglotException
     */
    public function definition(string|OperationId $id): OperationDefinition
    {
        return $this->operations[(string) $id] ?? throw new PolyglotException(
            ErrorCode::Unimplemented, 'polyglot.unknown_operation', "Operation [{$id}] is not declared in any contract.", operation: (string) $id,
        );
    }

    /**
     * Get the PHP handler of an operation.
     *
     * @return Handler|null
     */
    public function handler(string|OperationId $id): ?array
    {
        return $this->handlers[(string) $id] ?? null;
    }

    /**
     * Get the completion listeners of an operation.
     *
     * @return list<Listener>
     */
    public function listeners(string|OperationId $id): array
    {
        return $this->listeners[(string) $id] ?? [];
    }

    /**
     * Get all operation definitions.
     *
     * @return array<string, OperationDefinition>
     */
    public function operations(): array
    {
        return $this->operations;
    }

    /**
     * Get the registry as an array that can be cached.
     *
     * @return array{operations: array<string, array<string, mixed>>, handlers: array<string, Handler>, listeners: array<string, list<Listener>>}
     */
    public function toArray(): array
    {
        return [
            'operations' => array_map(fn (OperationDefinition $operation) => $operation->toArray(), $this->operations),
            'handlers' => $this->handlers,
            'listeners' => $this->listeners,
        ];
    }

    /**
     * Create a registry from its cached array form.
     *
     * @param  array{operations: array<string, array<string, mixed>>, handlers: array<string, Handler>, listeners?: array<string, list<Listener>>}  $registry
     */
    public static function fromArray(array $registry): static
    {
        return new static(
            array_map(OperationDefinition::fromArray(...), $registry['operations']),
            $registry['handlers'],
            $registry['listeners'] ?? [],
        );
    }
}
