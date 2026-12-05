<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Shadow;

use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Error\PolyglotException;

class Comparison
{
    /**
     * Create a new comparison instance.
     *
     * @param  array<string, array{expected: mixed, actual: mixed}>  $differences
     */
    public function __construct(
        public readonly OperationDefinition $operation,
        public readonly string $implementation,
        public readonly array $differences = [],
        public readonly ?PolyglotException $error = null,
    ) {
    }

    /**
     * Determine if the shadow implementation answered like the primary one.
     */
    public function matches(): bool
    {
        return $this->error === null && $this->differences === [];
    }

    /**
     * Get the comparison for logs, without any field values.
     *
     * @return array<string, mixed>
     */
    public function toLogArray(): array
    {
        return [
            'operation' => $this->operation->id->value,
            'implementation' => $this->implementation,
            'matches' => $this->matches(),
            'fields' => array_keys($this->differences),
            'error' => $this->error?->errorCode->protoName(),
            'error_reason' => $this->error?->reason,
        ];
    }
}
