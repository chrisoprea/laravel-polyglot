<?php

declare(strict_types=1);

use Polyglot\Contracts\Identity\User\V1\ExportRequest;
use Polyglot\Contracts\Identity\User\V1\ExportResponse;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Laravel\Facades\Polyglot;
use Polyglot\Bridge\Tests\Fixtures\Identity\ExportListener;

dataset('async implementations', function () {
    yield 'php' => ['php'];
    yield 'native worker' => ['native'];
});

beforeEach(function () {
    ExportListener::$received = [];
    $implementation = $this->providedData()[0] ?? 'php';

    if ($implementation === 'native') {
        if (! env('POLYGLOT_REDIS_HOST') || ! env('POLYGLOT_CAPTURE_DIR')) {
            $this->markTestSkipped('Run scripts/test-native-async.sh to test a native worker.');
        }

        config()->set('database.redis.client', 'phpredis');
        config()->set('database.redis.polyglot', [
            'host' => env('POLYGLOT_REDIS_HOST'),
            'port' => (int) env('POLYGLOT_REDIS_PORT', 6379),
            'database' => 0,
            'options' => ['prefix' => ''], // Laravel Go/Rust keys are unprefixed
        ]);
        config()->set('polyglot.endpoints.native', [
            'driver' => 'connect',
            'url' => 'http://127.0.0.1:1',
            'serves' => ['identity'],
            'queue' => ['driver' => 'laravel-native', 'connection' => 'polyglot', 'queue' => 'identity', 'tries' => 2],
        ]);
        config()->set('polyglot.completions.token', env('POLYGLOT_COMPLETIONS_TOKEN'));
    }

    config()->set('polyglot.routing.operations', ['identity.user.export' => $implementation]);
});

function deliverNativeCompletion(string $requestId): void
{
    $dir = env('POLYGLOT_CAPTURE_DIR');
    $deadline = microtime(true) + 30;

    while (microtime(true) < $deadline) {
        foreach (glob("{$dir}/*.json") ?: [] as $meta) {
            $request = json_decode((string) file_get_contents($meta), true);
            $body = (string) file_get_contents(substr($meta, 0, -5).'.body');
            $completion = new \Polyglot\Envelope\V1\Completion();
            $completion->mergeFromString($body);

            if ($completion->getRequestId() !== $requestId) {
                continue;
            }

            expect($request['uri'])->toBe('/polyglot/completions')
                ->and($request['type'])->toBe('application/proto')
                ->and($request['auth'])->toBe('Bearer '.env('POLYGLOT_COMPLETIONS_TOKEN'));

            test()->call('POST', '/polyglot/completions', server: [
                'CONTENT_TYPE' => $request['type'],
                'HTTP_AUTHORIZATION' => $request['auth'],
            ], content: $body)->assertStatus(202);

            return;
        }

        usleep(100_000);
    }

    test()->fail("No completion for {$requestId} within 30s.");
}

function runExport(string $implementation, string $userId, ?ExecutionContext $context = null): string
{
    $id = Polyglot::dispatch('identity.user.export', new ExportRequest(['user_id' => $userId]), $context);

    if ($implementation === 'native') {
        expect(ExportListener::$received)->toBe([]); // nothing ran in PHP
        deliverNativeCompletion($id);
    }

    return $id;
}

it('completes with the export result', function (string $implementation) {
    $id = runExport($implementation, 'u-1', ExecutionContext::create('corr-export')->withTenant('t-1'));

    expect(ExportListener::$received)->toHaveCount(1);
    ['on' => $on, 'requestId' => $requestId, 'value' => $result, 'correlationId' => $correlation] = ExportListener::$received[0];

    expect($on)->toBe('success')
        ->and($requestId)->toBe($id)
        ->and($correlation)->toBe('corr-export')
        ->and($result)->toBeInstanceOf(ExportResponse::class)
        ->and($result->getUserId())->toBe('u-1')
        ->and($result->getLocation())->toBe('exports/u-1.csv')
        ->and($result->getSize())->toBe(strlen("u-1,ana@example.test,Ana Pop\n"));
})->with('async implementations');

it('completes with the same normalized error', function (string $implementation) {
    $id = runExport($implementation, 'missing');

    expect(ExportListener::$received)->toHaveCount(1)
        ->and(ExportListener::$received[0]['on'])->toBe('failure')
        ->and(ExportListener::$received[0]['requestId'])->toBe($id)
        ->and(ExportListener::$received[0]['value']->errorCode)->toBe(ErrorCode::NotFound)
        ->and(ExportListener::$received[0]['value']->reason)->toBe('user.not_found')
        ->and(ExportListener::$received[0]['value']->operation)->toBe('identity.user.export');
})->with('async implementations');
