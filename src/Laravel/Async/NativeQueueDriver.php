<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Async;

use Illuminate\Contracts\Redis\Factory as Redis;
use Polyglot\Bridge\Core\Async\NativeJobPayload;
use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Driver\AsyncDriver;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Envelope\V1\Envelope;
use Throwable;

class NativeQueueDriver implements AsyncDriver
{
    /**
     * The script that pushes a job the way Laravel Go and Laravel Rust do.
     */
    protected const PUSH_SCRIPT = <<<'LUA'
        redis.call('hset', KEYS[2], ARGV[1], ARGV[2])
        redis.call('rpush', KEYS[1], ARGV[1])
        redis.call('rpush', KEYS[3], 1)
        return 1
        LUA;

    /**
     * Create a new native queue driver instance.
     *
     * The Redis connection must not prefix keys.
     */
    public function __construct(
        protected Redis $redis,
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function dispatch(OperationDefinition $operation, Envelope $envelope, array $endpoint): void
    {
        $queue = 'queues:{'.($endpoint['queue'] ?? 'default').'}';

        try {
            $this->redis->connection($endpoint['connection'] ?? 'default')->eval(
                static::PUSH_SCRIPT, 3, $queue, "{$queue}:payloads", "{$queue}:notify", $envelope->getId(), NativeJobPayload::encode($envelope),
            );
        } catch (Throwable $e) {
            throw new PolyglotException(ErrorCode::Unavailable, 'polyglot.queue_unavailable', "Unable to enqueue [{$operation->id}]: {$e->getMessage()}", operation: $operation->id->value, previous: $e);
        }
    }
}
