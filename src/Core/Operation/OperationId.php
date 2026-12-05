<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Operation;

use InvalidArgumentException;
use Stringable;

class OperationId implements Stringable
{
    /**
     * The longest allowed operation id.
     */
    protected const MAX_LENGTH = 255;

    /**
     * Segments that would tie the id to a runtime or transport.
     *
     * @var list<string>
     */
    protected const RESERVED_SEGMENTS = ['php', 'laravel', 'go', 'golang', 'rust', 'http', 'grpc', 'queue', 'redis', 'sqs'];

    /**
     * Create a new operation id instance.
     */
    protected function __construct(
        public readonly string $value,
    ) {
    }

    /**
     * Create an operation id from its "<domain>.<service>.<action>" form.
     *
     * @throws \InvalidArgumentException
     */
    public static function of(string $value): static
    {
        if (strlen($value) > static::MAX_LENGTH || ! preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*){2,}$/', $value)) {
            throw new InvalidArgumentException("Operation id [{$value}] must look like [domain.service.action].");
        }

        foreach (explode('.', $value) as $segment) {
            if (in_array($segment, static::RESERVED_SEGMENTS, true)) {
                throw new InvalidArgumentException("Operation id [{$value}] may not name a runtime or transport [{$segment}].");
            }
        }

        return new static($value);
    }

    /**
     * Get the domain of the operation, e.g. "identity".
     */
    public function domain(): string
    {
        return explode('.', $this->value, 2)[0];
    }

    /**
     * Get the service of the operation, e.g. "identity.user".
     */
    public function service(): string
    {
        [$domain, $service] = explode('.', $this->value);

        return "{$domain}.{$service}";
    }

    /**
     * Determine if the given id is the same operation.
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * Get the string representation of the id.
     */
    public function __toString(): string
    {
        return $this->value;
    }
}
