<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Error;

enum ErrorCode: int
{
    case Cancelled = 1;
    case Unknown = 2;
    case InvalidArgument = 3;
    case DeadlineExceeded = 4;
    case NotFound = 5;
    case AlreadyExists = 6;
    case PermissionDenied = 7;
    case ResourceExhausted = 8;
    case FailedPrecondition = 9;
    case Aborted = 10;
    case OutOfRange = 11;
    case Unimplemented = 12;
    case Internal = 13;
    case Unavailable = 14;
    case DataLoss = 15;
    case Unauthenticated = 16;

    /**
     * Determine if the operation certainly did not run, so it may be retried elsewhere.
     *
     * A deadline is never such a guarantee: the operation may have completed.
     */
    public function allowsFallback(): bool
    {
        return match ($this) {
            self::Unavailable, self::Unimplemented => true,
            default => false,
        };
    }

    /**
     * Determine if the error means the implementation is unhealthy, rather than the request invalid.
     */
    public function tripsCircuit(): bool
    {
        return match ($this) {
            self::Unknown, self::DeadlineExceeded, self::ResourceExhausted, self::Internal, self::Unavailable => true,
            default => false,
        };
    }

    /**
     * Get the name of the code in the protobuf enum, e.g. "CODE_NOT_FOUND".
     */
    public function protoName(): string
    {
        return 'CODE_'.strtoupper($this->connectName());
    }

    /**
     * Get the name of the code in the Connect protocol, e.g. "not_found".
     */
    public function connectName(): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $this->name));
    }

    /**
     * Get the code for a Connect protocol name.
     */
    public static function fromConnectName(string $name): self
    {
        foreach (self::cases() as $case) {
            if ($case->connectName() === $name) {
                return $case;
            }
        }

        return self::Unknown;
    }

    /**
     * Get the code for an HTTP error that carries no Connect error body.
     */
    public static function fromHttpStatus(int $status): self
    {
        return match ($status) {
            400 => self::Internal,
            401 => self::Unauthenticated,
            403 => self::PermissionDenied,
            404 => self::Unimplemented,
            429, 502, 503, 504 => self::Unavailable,
            default => self::Unknown,
        };
    }
}
