<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Resilience\CircuitBreaker;

it('counts only the errors that mean the implementation is unhealthy', function (ErrorCode $code, bool $trips) {
    $breaker = new CircuitBreaker(new Repository(new ArrayStore), ['failures' => 1]);

    try {
        $breaker->call('go', fn () => throw new PolyglotException($code, 'test', 'failed'));
    } catch (PolyglotException) {
    }

    expect($breaker->state('go')['opened_at'] !== null)->toBe($trips);
})->with([
    'unavailable' => [ErrorCode::Unavailable, true],
    'deadline exceeded' => [ErrorCode::DeadlineExceeded, true],
    'internal' => [ErrorCode::Internal, true],
    'unknown' => [ErrorCode::Unknown, true],
    'resource exhausted' => [ErrorCode::ResourceExhausted, true],
    'not found' => [ErrorCode::NotFound, false],
    'invalid argument' => [ErrorCode::InvalidArgument, false],
    'permission denied' => [ErrorCode::PermissionDenied, false],
    'failed precondition' => [ErrorCode::FailedPrecondition, false],
]);

it('forgets failures that are not consecutive', function () {
    $breaker = new CircuitBreaker(new Repository(new ArrayStore), ['failures' => 2]);

    foreach ([true, false, true] as $fails) {
        try {
            $breaker->call('go', fn () => $fails ? throw new PolyglotException(ErrorCode::Unavailable, 'test', 'down') : 'ok');
        } catch (PolyglotException) {
        }
    }

    expect($breaker->state('go'))->toBe(['failures' => 1, 'opened_at' => null]);
});

it('keeps a circuit per implementation', function () {
    $breaker = new CircuitBreaker(new Repository(new ArrayStore), ['failures' => 1]);

    try {
        $breaker->call('go', fn () => throw new PolyglotException(ErrorCode::Unavailable, 'test', 'down'));
    } catch (PolyglotException) {
    }

    expect($breaker->call('rust', fn () => 'ok'))->toBe('ok')
        ->and(fn () => $breaker->call('go', fn () => 'ok'))->toThrow(PolyglotException::class, 'circuit of [go] is open');
});
