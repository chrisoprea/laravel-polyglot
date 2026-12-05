<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Async;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Google\Protobuf\Any;
use Google\Protobuf\Internal\DescriptorPool;
use Google\Protobuf\Internal\Message;
use Google\Protobuf\Timestamp;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Support\Uuid7;
use Polyglot\Envelope\V1\Completion;
use Polyglot\Envelope\V1\Envelope;
use Polyglot\Envelope\V1\ExecutionContext as ContextMessage;
use Polyglot\Errors\V1\Error as ErrorMessage;

class EnvelopeCodec
{
    /**
     * Create the envelope that carries an asynchronous invocation.
     */
    public static function envelope(OperationDefinition $operation, Message $input, ExecutionContext $context, int $maxAttempts): Envelope
    {
        return new Envelope([
            'id' => Uuid7::generate(),
            'operation' => $operation->id->value,
            'contract_version' => $operation->contractVersion,
            'context' => static::contextMessage($context),
            'created_at' => static::timestamp(new DateTimeImmutable),
            'max_attempts' => $maxAttempts,
            'payload' => static::pack($input),
        ]);
    }

    /**
     * Get the input message carried by the envelope.
     */
    public static function input(OperationDefinition $operation, Envelope $envelope): Message
    {
        return static::unpack($envelope->getPayload(), $operation->inputClass);
    }

    /**
     * Create the completion of a successful invocation.
     */
    public static function succeeded(Envelope $envelope, Message $output): Completion
    {
        return static::completion($envelope)->setResult(static::pack($output));
    }

    /**
     * Create the completion of a failed invocation.
     */
    public static function failed(Envelope $envelope, PolyglotException $e): Completion
    {
        return static::completion($envelope)->setError(new ErrorMessage([
            'code' => $e->errorCode->value,
            'reason' => $e->reason,
            'message' => $e->getMessage(),
            'retryable' => $e->retryable,
            'operation' => $envelope->getOperation(),
            'details' => $e->details,
        ]));
    }

    /**
     * Get the output message of a successful completion.
     */
    public static function output(OperationDefinition $operation, Completion $completion): Message
    {
        return static::unpack($completion->getResult(), $operation->outputClass);
    }

    /**
     * Get the exception of a failed completion.
     */
    public static function error(Completion $completion): PolyglotException
    {
        $error = $completion->getError();

        return new PolyglotException(
            ErrorCode::tryFrom($error->getCode()) ?? ErrorCode::Unknown,
            $error->getReason(),
            $error->getMessage(),
            $error->getRetryable(),
            $completion->getOperation(),
            iterator_to_array($error->getDetails()),
        );
    }

    /**
     * Create an execution context from its message form.
     */
    public static function context(?ContextMessage $message): ExecutionContext
    {
        $context = ExecutionContext::create($message?->getCorrelationId() ?: null);

        if ($message === null) {
            return $context;
        }

        $context = $context
            ->withTraceparent($message->getTraceparent() ?: null)
            ->withTenant($message->getTenantId() ?: null)
            ->withCallerService($message->getCallerService() ?: null)
            ->withActorToken($message->getActorToken() ?: null)
            ->withIdempotencyKey($message->getIdempotencyKey() ?: null)
            ->withLocale($message->getLocale() ?: null, $message->getTimezone() ?: null);

        if ($message->getCausationId() !== '') {
            $context = $context->causedBy($message->getCausationId());
        }

        if ($message->hasDeadline()) {
            $context = $context->withDeadline($message->getDeadline()->toDateTime());
        }

        return $context;
    }

    /**
     * Create the message form of an execution context.
     */
    public static function contextMessage(ExecutionContext $context): ContextMessage
    {
        return new ContextMessage(array_filter([
            'correlation_id' => $context->correlationId,
            'traceparent' => $context->traceparent,
            'tenant_id' => $context->tenantId,
            'caller_service' => $context->callerService,
            'actor_token' => $context->actorToken(),
            'deadline' => $context->deadline ? static::timestamp($context->deadline) : null,
            'idempotency_key' => $context->idempotencyKey,
            'locale' => $context->locale,
            'timezone' => $context->timezone,
            'causation_id' => $context->causationId,
        ], fn ($value) => $value !== null));
    }

    /**
     * Create a completion that answers the envelope.
     */
    protected static function completion(Envelope $envelope): Completion
    {
        return new Completion([
            'id' => Uuid7::generate(),
            'request_id' => $envelope->getId(),
            'operation' => $envelope->getOperation(),
            'contract_version' => $envelope->getContractVersion(),
            'context' => $envelope->getContext(),
            'completed_at' => static::timestamp(new DateTimeImmutable),
        ]);
    }

    /**
     * Pack a message into an Any.
     */
    protected static function pack(Message $message): Any
    {
        $any = new Any;

        $any->pack($message);

        return $any;
    }

    /**
     * Unpack a message of the given class from an Any.
     *
     * @template TMessage of \Google\Protobuf\Internal\Message
     *
     * @param  class-string<TMessage>  $class
     * @return TMessage
     *
     * @throws \Polyglot\Bridge\Core\Error\PolyglotException
     */
    protected static function unpack(?Any $any, string $class): Message
    {
        $expected = 'type.googleapis.com/'.DescriptorPool::getGeneratedPool()->getDescriptorByClassName($class)->getFullName();

        if ($any === null || $any->getTypeUrl() !== $expected) {
            $actual = $any?->getTypeUrl() ?: 'nothing';

            throw new PolyglotException(ErrorCode::InvalidArgument, 'polyglot.payload_type', "Expected [{$expected}], got [{$actual}].");
        }

        $message = new $class;

        $message->mergeFromString($any->getValue());

        return $message;
    }

    /**
     * Create a UTC timestamp.
     */
    protected static function timestamp(DateTimeInterface $time): Timestamp
    {
        $timestamp = new Timestamp;

        $timestamp->fromDateTime(DateTime::createFromInterface($time)->setTimezone(new DateTimeZone('UTC')));

        return $timestamp;
    }
}
