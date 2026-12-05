<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Driver;

use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Envelope\V1\Envelope;

interface AsyncDriver
{
    /**
     * Hand the envelope to the implementation that will run it.
     *
     * A refused envelope must be reported as "Unavailable", which guarantees
     * that nothing was enqueued.
     *
     * @param  array<string, mixed>  $endpoint
     *
     * @throws \Polyglot\Bridge\Core\Error\PolyglotException
     */
    public function dispatch(OperationDefinition $operation, Envelope $envelope, array $endpoint): void;
}
