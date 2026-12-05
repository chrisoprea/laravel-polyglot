<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Contract;

enum SideEffects: string
{
    case Unspecified = 'unspecified';
    case None = 'none';
    case Idempotent = 'idempotent';
    case NonIdempotent = 'non_idempotent';

    /**
     * Get the case for a protobuf enum name, e.g. "SIDE_EFFECTS_NONE".
     */
    public static function fromProto(?string $name): self
    {
        return self::tryFrom(strtolower(substr((string) $name, strlen('SIDE_EFFECTS_')))) ?? self::Unspecified;
    }
}
