<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route as HttpRoute;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Laravel\Facades\Polyglot;
use Polyglot\Bridge\Tests\Fixtures\ContextFromHeaders;
use Polyglot\Contracts\Identity\User\V1\ExportRequest;

beforeEach(function () {
    config()->set('polyglot.context', ContextFromHeaders::class);
    config()->set('queue.default', 'sync');

    HttpRoute::get('/context', fn () => [
        'tenant' => app(ExecutionContext::class)->tenantId,
        'actor' => app(ExecutionContext::class)->actorToken(),
    ]);
});

function requestContext(array $headers): array
{
    app()->forgetScopedInstances();

    return test()->getJson('/context', $headers)->json();
}

it('never leaks the tenant or the actor between requests in one worker', function () {
    $responses = [
        requestContext(['X-Tenant' => 't-1', 'X-Actor-Token' => 'token-1']),
        requestContext(['X-Tenant' => 't-2']),
        requestContext([]),
        requestContext(['X-Tenant' => 't-1', 'X-Actor-Token' => 'token-1']),
    ];

    expect($responses)->toBe([
        ['tenant' => 't-1', 'actor' => 'token-1'],
        ['tenant' => 't-2', 'actor' => null],
        ['tenant' => null, 'actor' => null],
        ['tenant' => 't-1', 'actor' => 'token-1'],
    ]);
});

it('restores the caller context after running an operation job', function () {
    HttpRoute::get('/export', function () {
        $before = app(ExecutionContext::class);

        Polyglot::dispatch('identity.user.export', new ExportRequest(['user_id' => 'u-1']), ExecutionContext::create()->withTenant('t-job'));

        return ['same' => app(ExecutionContext::class) === $before, 'tenant' => app(ExecutionContext::class)->tenantId];
    });

    app()->forgetScopedInstances();

    $this->getJson('/export', ['X-Tenant' => 't-request'])->assertExactJson(['same' => true, 'tenant' => 't-request']);
});
