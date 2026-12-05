<?php

declare(strict_types=1);

use Polyglot\Contracts\Identity\User\V1\ExportRequest;
use Polyglot\Contracts\Identity\User\V1\ExportResponse;
use Polyglot\Contracts\Identity\User\V1\FindRequest;
use Illuminate\Contracts\Redis\Factory as Redis;
use Polyglot\Bridge\Core\Async\EnvelopeCodec;
use Polyglot\Bridge\Core\Async\NativeJobPayload;
use Polyglot\Bridge\Core\Bridge;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Registry\Registry;
use Polyglot\Bridge\Laravel\Async\Completions;
use Polyglot\Bridge\Laravel\Facades\Polyglot;
use Polyglot\Bridge\Tests\Fixtures\Identity\ExportListener;
use Polyglot\Envelope\V1\Completion;

final class FakeRedis implements Redis
{
    /** @var list<array<int, mixed>> */
    public array $evals = [];

    public bool $down = false;

    public function connection($name = null)
    {
        return new class($this, $name) {
            public function __construct(private FakeRedis $redis, public ?string $name) {}

            public function eval(string $script, int $keys, ...$args): int
            {
                if ($this->redis->down) {
                    throw new RuntimeException('Connection refused');
                }

                $this->redis->evals[] = ['connection' => $this->name, 'keys' => array_slice($args, 0, $keys), 'args' => array_slice($args, $keys)];

                return 1;
            }
        };
    }
}

function export(string $id): ExportRequest
{
    return new ExportRequest(['user_id' => $id]);
}

function useNativeQueue(?array $fallback = null): FakeRedis
{
    config()->set('polyglot.endpoints.go.queue', ['driver' => 'laravel-native', 'connection' => 'polyglot', 'queue' => 'identity', 'tries' => 5]);
    config()->set('polyglot.routing.operations', ['identity.user.export' => $fallback ?? 'go']);
    app()->instance(Redis::class, $redis = new FakeRedis());
    app()->forgetInstance(\Polyglot\Bridge\Core\Routing\Resolver::class);
    app()->forgetInstance(Bridge::class);

    return $redis;
}

function nativeCompletion(string $userId = 'u-1'): Completion
{
    $definition = app(Registry::class)->definition('identity.user.export');
    $envelope = EnvelopeCodec::envelope($definition, export($userId), ExecutionContext::create('corr-native'), 3);

    return EnvelopeCodec::succeeded($envelope, new ExportResponse(['user_id' => $userId, 'location' => "exports/{$userId}.csv", 'size' => 30]));
}

function postCompletion(string $body, string $type = 'application/proto', ?string $token = 'secret')
{
    return test()->call('POST', '/polyglot/completions', server: array_filter([
        'CONTENT_TYPE' => $type,
        'HTTP_AUTHORIZATION' => $token ? "Bearer {$token}" : null,
    ]), content: $body);
}

beforeEach(fn () => ExportListener::$received = []);

it('runs an asynchronous operation on its PHP handler and delivers the completion', function () {
    $context = ExecutionContext::create('corr-1');
    $id = Polyglot::dispatch('identity.user.export', export('u-1'), $context);

    expect($id)->toMatch('/^[0-9a-f-]{36}$/')
        ->and(ExportListener::$received)->toHaveCount(1);

    ['on' => $on, 'requestId' => $requestId, 'value' => $result, 'correlationId' => $correlation] = ExportListener::$received[0];

    expect($on)->toBe('success')
        ->and($requestId)->toBe($id)
        ->and($correlation)->toBe('corr-1')
        ->and($result)->toBeInstanceOf(ExportResponse::class)
        ->and($result->getLocation())->toBe('exports/u-1.csv')
        ->and($result->getSize())->toBe(strlen("u-1,ana@example.test,Ana Pop\n"));
});

it('delivers mapped failures to the failure listener', function () {
    $id = Polyglot::dispatch('identity.user.export', export('missing'));

    expect(ExportListener::$received)->toHaveCount(1)
        ->and(ExportListener::$received[0]['on'])->toBe('failure')
        ->and(ExportListener::$received[0]['requestId'])->toBe($id)
        ->and(ExportListener::$received[0]['value']->errorCode)->toBe(ErrorCode::NotFound)
        ->and(ExportListener::$received[0]['value']->reason)->toBe('user.not_found');
});

it('keeps call() and dispatch() to their execution mode', function (string $method, string $operation, $input) {
    Polyglot::{$method}($operation, $input());
})->with([
    'call on async' => ['call', 'identity.user.export', fn () => export('u-1')],
    'dispatch on sync' => ['dispatch', 'identity.user.find', fn () => new FindRequest(['user_id' => 'u-1'])],
])->throws(PolyglotException::class, 'use ');

it('pushes a Laravel Go/Rust payload v1 job onto their Redis queue', function () {
    $redis = useNativeQueue();
    $id = Polyglot::dispatch('identity.user.export', export('u-2'), ExecutionContext::create('corr-2')->withTenant('t-9'));

    expect($redis->evals)->toHaveCount(1);
    ['connection' => $connection, 'keys' => $keys, 'args' => [$field, $payload]] = $redis->evals[0];

    expect($connection)->toBe('polyglot')
        ->and($keys)->toBe(['queues:{identity}', 'queues:{identity}:payloads', 'queues:{identity}:notify'])
        ->and($field)->toBe($id);

    $job = json_decode($payload, true);
    expect($job)->toMatchArray(['version' => 1, 'id' => $id, 'job' => 'identity.user.export'])
        ->and($job['dispatched_at'])->toBeInt()
        ->and(array_keys($job['data']))->toBe(['envelope']);

    $envelope = NativeJobPayload::decode($payload);
    $definition = app(Registry::class)->definition('identity.user.export');

    expect($envelope->getId())->toBe($id)
        ->and($envelope->getOperation())->toBe('identity.user.export')
        ->and($envelope->getContractVersion())->toBe('v1')
        ->and($envelope->getMaxAttempts())->toBe(5)
        ->and($envelope->getContext()->getCorrelationId())->toBe('corr-2')
        ->and($envelope->getContext()->getTenantId())->toBe('t-9')
        ->and(EnvelopeCodec::input($definition, $envelope)->getUserId())->toBe('u-2')
        ->and(ExportListener::$received)->toBe([]);
});

it('falls back to PHP only when the native queue refused the envelope', function () {
    $redis = useNativeQueue(['use' => 'go', 'fallback' => 'php']);
    $redis->down = true;

    Polyglot::dispatch('identity.user.export', export('u-1'));

    expect($redis->evals)->toBe([])
        ->and(ExportListener::$received[0]['on'])->toBe('success');
});

it('reports an unavailable queue without a fallback', function () {
    useNativeQueue()->down = true;

    Polyglot::dispatch('identity.user.export', export('u-1'));
})->throws(PolyglotException::class, 'Unable to enqueue');

describe('completion ingress', function () {
    beforeEach(fn () => config()->set('polyglot.completions.token', 'secret'));

    it('accepts a binary completion once, then reports duplicates', function () {
        $completion = nativeCompletion();

        postCompletion($completion->serializeToString())->assertStatus(202)->assertJson(['id' => $completion->getRequestId(), 'duplicate' => false]);
        postCompletion($completion->serializeToString())->assertOk()->assertJson(['duplicate' => true]);

        expect(ExportListener::$received)->toHaveCount(1)
            ->and(ExportListener::$received[0]['correlationId'])->toBe('corr-native')
            ->and(ExportListener::$received[0]['value']->getSize())->toBe(30);
    });

    it('accepts protojson', function () {
        postCompletion(nativeCompletion()->serializeToJsonString(), 'application/json')->assertStatus(202);

        expect(ExportListener::$received)->toHaveCount(1);
    });

    it('rejects missing tokens and malformed bodies', function () {
        postCompletion(nativeCompletion()->serializeToString(), token: null)->assertUnauthorized();
        postCompletion(nativeCompletion()->serializeToString(), token: 'wrong')->assertUnauthorized();
        postCompletion("\x0a\x05ab")->assertStatus(400)->assertJson(['reason' => 'polyglot.completion_malformed']);
        postCompletion((new Completion(['operation' => 'identity.user.export']))->serializeToString())->assertStatus(400)->assertJson(['reason' => 'polyglot.completion_invalid']);

        expect(ExportListener::$received)->toBe([]);
    });

    it('is disabled without a configured token', function () {
        config()->set('polyglot.completions.token', null);

        postCompletion(nativeCompletion()->serializeToString())->assertUnauthorized();
    });
});

it('redelivers a completion whose listener failed', function () {
    $completion = nativeCompletion();
    $completions = app(Completions::class);
    app()->bind(ExportListener::class, fn () => throw new RuntimeException('listener down'));

    expect(fn () => $completions->receive($completion))->toThrow(RuntimeException::class);

    app()->offsetUnset(ExportListener::class);

    expect($completions->receive($completion))->toBeTrue()
        ->and(ExportListener::$received)->toHaveCount(1);
});
