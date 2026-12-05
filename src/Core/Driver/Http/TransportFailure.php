<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Driver\Http;

use RuntimeException;
use Throwable;

class TransportFailure extends RuntimeException
{
    /**
     * The request never reached the server.
     */
    public const NOT_SENT = 'not_sent';

    /**
     * The server did not answer in time.
     */
    public const TIMEOUT = 'timeout';

    /**
     * The request may or may not have been processed.
     */
    public const UNKNOWN = 'unknown';

    /**
     * Create a new transport failure instance.
     */
    public function __construct(
        public readonly string $kind,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
