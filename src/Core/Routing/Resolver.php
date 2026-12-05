<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Routing;

use InvalidArgumentException;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Registry\Registry;

class Resolver
{
    /**
     * The number of buckets canary traffic is split into.
     */
    public const BUCKETS = 10000;

    /**
     * Create a new resolver instance.
     *
     * A routing rule is an implementation name, e.g. "go", or an array such
     * as ['use' => 'php', 'canary' => [...], 'shadow' => 'go']. The most
     * specific rule wins.
     *
     * @param  array{default?: string|array<string, mixed>, domains?: array<string, mixed>, services?: array<string, mixed>, operations?: array<string, mixed>}  $routing
     * @param  array<string, array<string, mixed>>  $endpoints
     */
    public function __construct(
        protected Registry $registry,
        protected array $routing,
        protected array $endpoints,
        protected bool $enabled = true,
    ) {
    }

    /**
     * Resolve the route of an operation for the given context.
     *
     * @throws \Polyglot\Bridge\Core\Error\PolyglotException
     */
    public function resolve(OperationDefinition $operation, ?ExecutionContext $context = null): Route
    {
        [$rule, $reason] = $this->policy($operation);

        $implementation = $rule['use'];
        $fallback = $rule['fallback'] ?? null;
        $canary = isset($rule['canary']) && $this->selectsCanary($operation, $rule['canary'], $context);

        if ($canary) {
            [$implementation, $fallback] = [$rule['canary']['use'], $implementation];

            $reason .= ':canary';
        }

        $route = new Route(
            $implementation,
            $fallback === $implementation ? null : $fallback,
            $reason,
            $canary,
            $this->shadow($operation, $rule['shadow'] ?? null, $implementation),
        );

        foreach (array_filter([$route->implementation, $route->fallback, $route->shadow]) as $name) {
            $this->ensureAvailable($operation, $name);
        }

        return $route;
    }

    /**
     * Get the names of the implementations that can serve an operation.
     *
     * @return list<string>
     */
    public function implementations(OperationDefinition $operation): array
    {
        $implementations = $this->registry->handler($operation->id) !== null ? [Route::LOCAL] : [];

        foreach ($this->endpoints as $name => $endpoint) {
            if ($this->serves($endpoint, $operation)) {
                $implementations[] = $name;
            }
        }

        return $implementations;
    }

    /**
     * Get the configuration of an endpoint.
     *
     * @return array<string, mixed>
     */
    public function endpoint(string $name): array
    {
        return $this->endpoints[$name] ?? throw new PolyglotException(
            ErrorCode::Unimplemented, 'polyglot.unknown_endpoint', "Endpoint [{$name}] is not configured.",
        );
    }

    /**
     * Get the canary bucket of a key, between 0 and 9999.
     */
    public static function bucket(string $key): int
    {
        return crc32($key) % static::BUCKETS;
    }

    /**
     * Get the most specific rule for an operation and where it came from.
     *
     * @return array{0: array<string, mixed>, 1: string}
     */
    public function policy(OperationDefinition $operation): array
    {
        $id = $operation->id;

        [$rule, $reason] = match (true) {
            ! $this->enabled => [Route::LOCAL, 'disabled'],
            isset($this->routing['operations'][$id->value]) => [$this->routing['operations'][$id->value], "operation:{$id}"],
            isset($this->routing['services'][$id->service()]) => [$this->routing['services'][$id->service()], 'service:'.$id->service()],
            isset($this->routing['domains'][$id->domain()]) => [$this->routing['domains'][$id->domain()], 'domain:'.$id->domain()],
            default => [$this->routing['default'] ?? Route::LOCAL, 'default'],
        };

        return [is_string($rule) ? ['use' => $rule] : $rule, $reason];
    }

    /**
     * Determine if the context falls into the canary share of the traffic.
     *
     * @param  array{use: string, percentage?: int|float, by?: string, salt?: string}  $canary
     */
    protected function selectsCanary(OperationDefinition $operation, array $canary, ?ExecutionContext $context): bool
    {
        $percentage = (float) ($canary['percentage'] ?? 0);

        if ($percentage <= 0) {
            return false;
        }

        if ($percentage >= 100) {
            return true;
        }

        $key = match ($by = $canary['by'] ?? 'correlation') {
            'tenant' => $context?->tenantId,
            'correlation' => $context?->correlationId,
            default => throw new InvalidArgumentException("Canary of [{$operation->id}] cannot be selected by [{$by}]."),
        };

        if ($key === null || $key === '') {
            return false;
        }

        $salt = $canary['salt'] ?? '';

        return static::bucket("{$salt}:{$operation->id}:{$key}") < (int) round($percentage * static::BUCKETS / 100);
    }

    /**
     * Get the implementation that should shadow the call, if any.
     *
     * @param  string|array{use: string, percentage?: int|float}|null  $shadow
     *
     * @throws \Polyglot\Bridge\Core\Error\PolyglotException
     */
    protected function shadow(OperationDefinition $operation, string|array|null $shadow, string $implementation): ?string
    {
        if ($shadow === null) {
            return null;
        }

        $shadow = is_string($shadow) ? ['use' => $shadow] : $shadow;

        if ($operation->async || ! $operation->shadowSafe) {
            throw new PolyglotException(
                ErrorCode::FailedPrecondition,
                'polyglot.shadow_unsafe',
                "Operation [{$operation->id}] is not declared shadow safe.",
                operation: $operation->id->value,
            );
        }

        if ($shadow['use'] === $implementation) {
            return null;
        }

        $percentage = (float) ($shadow['percentage'] ?? 100);

        return $percentage >= 100 || random_int(0, static::BUCKETS - 1) < $percentage * static::BUCKETS / 100
            ? $shadow['use']
            : null;
    }

    /**
     * Ensure the implementation can serve the operation.
     *
     * @throws \Polyglot\Bridge\Core\Error\PolyglotException
     */
    protected function ensureAvailable(OperationDefinition $operation, string $implementation): void
    {
        if (! in_array($implementation, $this->implementations($operation), true)) {
            throw new PolyglotException(
                ErrorCode::Unimplemented,
                'polyglot.no_implementation',
                "Operation [{$operation->id}] has no [{$implementation}] implementation.",
                operation: $operation->id->value,
            );
        }
    }

    /**
     * Determine if the endpoint serves the operation.
     *
     * @param  array<string, mixed>  $endpoint
     */
    protected function serves(array $endpoint, OperationDefinition $operation): bool
    {
        foreach ((array) ($endpoint['serves'] ?? ['*']) as $prefix) {
            if ($prefix === '*' || $prefix === $operation->id->value || str_starts_with($operation->id->value, rtrim($prefix, '.').'.')) {
                return true;
            }
        }

        return false;
    }
}
