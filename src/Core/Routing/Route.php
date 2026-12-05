<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Routing;

class Route
{
    /**
     * The name of the in-process PHP implementation.
     */
    public const LOCAL = 'php';

    /**
     * Create a new route instance.
     */
    public function __construct(
        public readonly string $implementation,
        public readonly ?string $fallback = null,
        public readonly string $reason = 'default',
        public readonly bool $canary = false,
        public readonly ?string $shadow = null,
    ) {
    }

    /**
     * Determine if the route targets the in-process PHP implementation.
     */
    public function isLocal(): bool
    {
        return $this->implementation === static::LOCAL;
    }
}
