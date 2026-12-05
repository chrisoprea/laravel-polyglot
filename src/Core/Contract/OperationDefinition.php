<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Contract;

use Polyglot\Bridge\Core\Operation\OperationId;

class OperationDefinition
{
    /**
     * Create a new operation definition instance.
     *
     * @param  class-string<\Google\Protobuf\Internal\Message>  $inputClass
     * @param  class-string<\Google\Protobuf\Internal\Message>  $outputClass
     * @param  list<string>  $requiredScopes
     * @param  list<array<string, mixed>>  $compare
     */
    public function __construct(
        public readonly OperationId $id,
        public readonly string $procedure,
        public readonly string $inputClass,
        public readonly string $outputClass,
        public readonly string $contractVersion,
        public readonly bool $async = false,
        public readonly SideEffects $sideEffects = SideEffects::Unspecified,
        public readonly bool $shadowSafe = false,
        public readonly int $defaultTimeoutMs = 0,
        public readonly bool $requiresIdempotencyKey = false,
        public readonly array $requiredScopes = [],
        public readonly int $maxRequestBytes = 0,
        public readonly array $compare = [],
    ) {
    }

    /**
     * Get the definition as an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            ...get_object_vars($this),
            'id' => $this->id->value,
            'sideEffects' => $this->sideEffects->value,
        ];
    }

    /**
     * Create a definition from its array form.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function fromArray(array $attributes): static
    {
        return new static(...[
            ...$attributes,
            'id' => OperationId::of($attributes['id']),
            'sideEffects' => SideEffects::from($attributes['sideEffects']),
        ]);
    }
}
