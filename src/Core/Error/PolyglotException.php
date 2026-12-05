<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Error;

use RuntimeException;
use Throwable;

class PolyglotException extends RuntimeException
{
    /**
     * Create a new operation exception.
     *
     * @param  array<string, string>  $details
     */
    public function __construct(
        public readonly ErrorCode $errorCode,
        public readonly string $reason = '',
        string $message = '',
        public readonly bool $retryable = false,
        public readonly ?string $operation = null,
        public readonly array $details = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message ?: $errorCode->protoName(), $errorCode->value, $previous);
    }

    /**
     * Get the parts of the error that every implementation must agree on.
     *
     * @return array{code: string, reason: string, retryable: bool, details: array<string, string>}
     */
    public function comparable(): array
    {
        $details = $this->details;

        ksort($details);

        return [
            'code' => $this->errorCode->protoName(),
            'reason' => $this->reason,
            'retryable' => $this->retryable,
            'details' => $details,
        ];
    }
}
