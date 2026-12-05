<?php

declare(strict_types=1);

use Polyglot\Bridge\Core\Context\ExecutionContext;

it('generates a UUIDv7 correlation id by default', function () {
    expect(ExecutionContext::create()->correlationId)
        ->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/');
});

it('is immutable', function () {
    $base = ExecutionContext::create('corr-1');
    $tenant = $base->withTenant('t-1');

    expect($base->tenantId)->toBeNull()
        ->and($tenant->tenantId)->toBe('t-1')
        ->and($tenant->correlationId)->toBe('corr-1');
});

it('only ever shortens the deadline', function () {
    $now = new DateTimeImmutable('2026-12-03 12:00:00.000');
    $ctx = ExecutionContext::create()->withTimeout(1000, $now);

    $longer = $ctx->withTimeout(5000, $now);
    $shorter = $ctx->withTimeout(200, $now);

    expect($longer->remainingMilliseconds($now))->toBe(1000)
        ->and($shorter->remainingMilliseconds($now))->toBe(200);
});

it('reports expiry', function () {
    $now = new DateTimeImmutable('2026-12-03 12:00:00');
    $ctx = ExecutionContext::create()->withTimeout(100, $now);

    expect($ctx->isExpired($now))->toBeFalse()
        ->and($ctx->isExpired($now->modify('+101 milliseconds')))->toBeTrue()
        ->and(ExecutionContext::create()->remainingMilliseconds())->toBeNull();
});

it('redacts the actor token in log and debug output', function () {
    $ctx = ExecutionContext::create()->withActorToken('secret.jwt.value');

    expect($ctx->actorToken())->toBe('secret.jwt.value')
        ->and($ctx->toLogArray()['actor_token'])->toBe('[redacted]')
        ->and(print_r($ctx, true))->not->toContain('secret.jwt.value')
        ->and(var_export($ctx->toLogArray(), true))->not->toContain('secret.jwt.value');
});

it('derives caused-by context for async follow-ups', function () {
    $ctx = ExecutionContext::create('corr-1')->withIdempotencyKey('idem-1')->causedBy('msg-9');

    expect($ctx->correlationId)->toBe('corr-1')
        ->and($ctx->causationId)->toBe('msg-9')
        ->and($ctx->idempotencyKey)->toBeNull();
});
