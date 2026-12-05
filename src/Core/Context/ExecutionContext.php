<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Context;

use DateTimeImmutable;
use DateTimeInterface;
use Polyglot\Bridge\Core\Support\Uuid7;

class ExecutionContext
{
    /**
     * Create a new execution context instance.
     *
     * Actor and authorization claims travel only inside the signed actor token.
     */
    protected function __construct(
        public readonly string $correlationId,
        public readonly ?string $traceparent = null,
        public readonly ?string $tenantId = null,
        public readonly ?string $callerService = null,
        #[\SensitiveParameter]
        protected readonly ?string $actorToken = null,
        public readonly ?DateTimeImmutable $deadline = null,
        public readonly ?string $idempotencyKey = null,
        public readonly ?string $locale = null,
        public readonly ?string $timezone = null,
        public readonly ?string $causationId = null,
    ) {
    }

    /**
     * Create a new context, starting a new correlation unless one is given.
     */
    public static function create(?string $correlationId = null): static
    {
        return new static($correlationId ?? Uuid7::generate());
    }

    /**
     * Set the W3C trace context.
     */
    public function withTraceparent(?string $traceparent): static
    {
        return $this->with(['traceparent' => $traceparent]);
    }

    /**
     * Set the tenant.
     */
    public function withTenant(?string $tenantId): static
    {
        return $this->with(['tenantId' => $tenantId]);
    }

    /**
     * Set the name of the calling service.
     */
    public function withCallerService(?string $callerService): static
    {
        return $this->with(['callerService' => $callerService]);
    }

    /**
     * Set the signed token that carries the actor and its claims.
     */
    public function withActorToken(#[\SensitiveParameter] ?string $actorToken): static
    {
        return $this->with(['actorToken' => $actorToken]);
    }

    /**
     * Set the deadline, unless the current one is earlier.
     */
    public function withDeadline(DateTimeInterface $deadline): static
    {
        $deadline = DateTimeImmutable::createFromInterface($deadline);

        if ($this->deadline !== null && $this->deadline <= $deadline) {
            return $this;
        }

        return $this->with(['deadline' => $deadline]);
    }

    /**
     * Set the deadline the given number of milliseconds from now.
     */
    public function withTimeout(int $milliseconds, ?DateTimeImmutable $now = null): static
    {
        $now ??= new DateTimeImmutable;

        return $this->withDeadline($now->modify('+'.max(0, $milliseconds).' milliseconds'));
    }

    /**
     * Set the idempotency key.
     */
    public function withIdempotencyKey(?string $key): static
    {
        return $this->with(['idempotencyKey' => $key]);
    }

    /**
     * Set the locale and, optionally, the timezone.
     */
    public function withLocale(?string $locale, ?string $timezone = null): static
    {
        return $this->with(['locale' => $locale, 'timezone' => $timezone ?? $this->timezone]);
    }

    /**
     * Get the context for work caused by the given message.
     */
    public function causedBy(string $messageId): static
    {
        return $this->with(['causationId' => $messageId, 'idempotencyKey' => null]);
    }

    /**
     * Get the signed actor token.
     */
    public function actorToken(): ?string
    {
        return $this->actorToken;
    }

    /**
     * Get the milliseconds left until the deadline, or null without one.
     */
    public function remainingMilliseconds(?DateTimeImmutable $now = null): ?int
    {
        if ($this->deadline === null) {
            return null;
        }

        $now ??= new DateTimeImmutable;

        $remaining = ((float) $this->deadline->format('U.u') - (float) $now->format('U.u')) * 1000;

        return max(0, (int) floor($remaining));
    }

    /**
     * Determine if the deadline has passed.
     */
    public function isExpired(?DateTimeImmutable $now = null): bool
    {
        return $this->remainingMilliseconds($now) === 0;
    }

    /**
     * Get the context for logs and traces, without the actor token.
     *
     * @return array<string, string|null>
     */
    public function toLogArray(): array
    {
        return [
            'correlation_id' => $this->correlationId,
            'traceparent' => $this->traceparent,
            'tenant_id' => $this->tenantId,
            'caller_service' => $this->callerService,
            'actor_token' => $this->actorToken === null ? null : '[redacted]',
            'deadline' => $this->deadline?->format(DateTimeInterface::RFC3339_EXTENDED),
            'idempotency_key' => $this->idempotencyKey,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'causation_id' => $this->causationId,
        ];
    }

    /**
     * Get the properties to dump, without the actor token.
     *
     * @return array<string, string|null>
     */
    public function __debugInfo(): array
    {
        return $this->toLogArray();
    }

    /**
     * Create a copy of the context with the given changes.
     *
     * @param  array<string, mixed>  $changes
     */
    protected function with(array $changes): static
    {
        return new static(...array_merge(get_object_vars($this), $changes));
    }
}
