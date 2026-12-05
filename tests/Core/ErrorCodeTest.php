<?php

declare(strict_types=1);

use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;

it('matches the proto enum names and gRPC numbers', function () {
    expect(ErrorCode::InvalidArgument->protoName())->toBe('CODE_INVALID_ARGUMENT')
        ->and(ErrorCode::NotFound->value)->toBe(5)
        ->and(ErrorCode::Unauthenticated->value)->toBe(16)
        ->and(ErrorCode::cases())->toHaveCount(16);
});

it('falls back only when the operation certainly did not run', function () {
    expect(ErrorCode::DeadlineExceeded->allowsFallback())->toBeFalse()
        ->and(ErrorCode::Unavailable->allowsFallback())->toBeTrue()
        ->and(ErrorCode::Unimplemented->allowsFallback())->toBeTrue()
        ->and(ErrorCode::Internal->allowsFallback())->toBeFalse();
});

it('exposes a comparable shape independent of message text', function () {
    $a = new PolyglotException(ErrorCode::FailedPrecondition, 'invoice.already_issued', 'PHP text', details: ['b' => '2', 'a' => '1']);
    $b = new PolyglotException(ErrorCode::FailedPrecondition, 'invoice.already_issued', 'Go text', details: ['a' => '1', 'b' => '2']);

    expect($a->comparable())->toBe($b->comparable());
});
