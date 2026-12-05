<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Events;

use Polyglot\Bridge\Core\Shadow\Comparison;

class ShadowCompared
{
    /**
     * Create a new event instance.
     */
    public function __construct(
        public Comparison $comparison,
    ) {
    }
}
