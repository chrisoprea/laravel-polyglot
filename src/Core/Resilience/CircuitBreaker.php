<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Resilience;

use Closure;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Psr\SimpleCache\CacheInterface;

class CircuitBreaker
{
    /**
     * The default options of every circuit.
     *
     * @var array{failures: int, decay: int, cooldown: int}
     */
    protected array $defaults;

    /**
     * Create a new circuit breaker instance.
     *
     * @param  array{enabled?: bool, failures?: int, decay?: int, cooldown?: int}  $options
     * @param  (\Closure(): int)|null  $clock
     */
    public function __construct(
        protected CacheInterface $cache,
        array $options = [],
        protected LoggerInterface $logger = new NullLogger,
        protected ?Closure $clock = null,
    ) {
        $this->defaults = [
            'failures' => (int) ($options['failures'] ?? 5),
            'decay' => (int) ($options['decay'] ?? 60),
            'cooldown' => (int) ($options['cooldown'] ?? 30),
        ];
    }

    /**
     * Run the callback unless the circuit of the implementation is open.
     *
     * Once the cooldown has passed the circuit is half-open: calls go through
     * again, the first success closes it and the next failure reopens it.
     *
     * @template TResult
     *
     * @param  \Closure(): TResult  $callback
     * @param  array{failures?: int, decay?: int, cooldown?: int}|false  $options
     * @return TResult
     *
     * @throws \Polyglot\Bridge\Core\Error\PolyglotException
     */
    public function call(string $implementation, Closure $callback, array|false $options = [], ?string $operation = null): mixed
    {
        if ($options === false) {
            return $callback();
        }

        $options = [...$this->defaults, ...$options];

        $state = $this->state($implementation);

        if ($state['opened_at'] !== null && $this->now() < $state['opened_at'] + $options['cooldown']) {
            throw new PolyglotException(
                ErrorCode::Unavailable,
                'polyglot.circuit_open',
                "The circuit of [{$implementation}] is open after {$state['failures']} consecutive failures.",
                operation: $operation,
            );
        }

        try {
            $result = $callback();
        } catch (PolyglotException $e) {
            if ($e->errorCode->tripsCircuit()) {
                $this->fail($implementation, $state, $options);
            }

            throw $e;
        }

        if ($state['failures'] > 0) {
            $this->cache->delete($this->key($implementation));
        }

        return $result;
    }

    /**
     * Get the state of the circuit of an implementation.
     *
     * @return array{failures: int, opened_at: int|null}
     */
    public function state(string $implementation): array
    {
        $state = $this->cache->get($this->key($implementation));

        return is_array($state) ? $state : ['failures' => 0, 'opened_at' => null];
    }

    /**
     * Record a failure, opening the circuit once there are enough of them.
     *
     * @param  array{failures: int, opened_at: int|null}  $state
     * @param  array{failures: int, decay: int, cooldown: int}  $options
     */
    protected function fail(string $implementation, array $state, array $options): void
    {
        $failures = $state['failures'] + 1;

        if ($failures < $options['failures']) {
            $this->cache->set($this->key($implementation), ['failures' => $failures, 'opened_at' => null], $options['decay']);

            return;
        }

        $this->cache->set($this->key($implementation), ['failures' => $failures, 'opened_at' => $this->now()], $options['cooldown'] + $options['decay']);

        $this->logger->warning('polyglot.circuit_opened', [
            'implementation' => $implementation,
            'failures' => $failures,
            'cooldown_s' => $options['cooldown'],
        ]);
    }

    /**
     * Get the cache key of the circuit of an implementation.
     */
    protected function key(string $implementation): string
    {
        return "polyglot:circuit:{$implementation}";
    }

    /**
     * Get the current Unix timestamp.
     */
    protected function now(): int
    {
        return $this->clock ? ($this->clock)() : time();
    }
}
