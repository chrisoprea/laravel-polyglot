<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Polyglot\Bridge\Core\Bridge;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Driver\Http\HttpTransport;
use Polyglot\Bridge\Core\Driver\Http\TransportFailure;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Routing\Resolver;
use Polyglot\Bridge\Laravel\Events\ShadowCompared;
use Polyglot\Bridge\Laravel\Facades\Polyglot;
use Polyglot\Bridge\Laravel\Shadow\CompareShadow;
use Polyglot\Bridge\Tests\Fixtures\FakeNativeService;
use Polyglot\Contracts\Identity\User\V1\FindRequest;

function routeFind(array $rule): void
{
    config()->set('polyglot.routing.operations', ['identity.user.find' => $rule]);

    app()->forgetInstance(Resolver::class);
    app()->forgetInstance(Bridge::class);

    Polyglot::clearResolvedInstances();
}

function nativeService(FakeNativeService $service = new FakeNativeService): FakeNativeService
{
    app()->instance(HttpTransport::class, $service);

    app()->forgetInstance(Bridge::class);

    Polyglot::clearResolvedInstances();

    return $service;
}

function tenant(string $id): ExecutionContext
{
    return ExecutionContext::create()->withTenant($id);
}

it('keeps a tenant on the same side of a canary', function () {
    routeFind(['use' => 'php', 'canary' => ['use' => 'go', 'percentage' => 50, 'by' => 'tenant']]);

    $first = array_map(fn ($i) => Polyglot::route('identity.user.find', tenant("t-{$i}"))->implementation, range(1, 200));
    $again = array_map(fn ($i) => Polyglot::route('identity.user.find', tenant("t-{$i}"))->implementation, range(1, 200));

    expect($again)->toBe($first)->and(array_unique($first))->toEqualCanonicalizing(['php', 'go']);
});

it('sends the configured share of tenants to the canary', function (float $percentage) {
    routeFind(['use' => 'php', 'canary' => ['use' => 'go', 'percentage' => $percentage, 'by' => 'tenant']]);

    $canary = count(array_filter(range(1, 10000), fn ($i) => Polyglot::route('identity.user.find', tenant("t-{$i}"))->canary));

    expect($canary / 100)->toBeGreaterThanOrEqual($percentage - 1)->toBeLessThanOrEqual($percentage + 1);
})->with([5.0, 25.0, 50.0]);

it('promotes and rolls back a canary through configuration', function () {
    $tenants = array_map(fn ($i) => tenant("t-{$i}"), range(1, 100));

    $implementations = function (float $percentage) use ($tenants) {
        routeFind(['use' => 'php', 'canary' => ['use' => 'go', 'percentage' => $percentage, 'by' => 'tenant']]);

        return array_unique(array_map(fn ($context) => Polyglot::route('identity.user.find', $context)->implementation, $tenants));
    };

    expect($implementations(100))->toBe(['go'])
        ->and($implementations(0))->toBe(['php']);
});

it('reshuffles canary tenants when the salt changes', function () {
    $selected = function (string $salt) {
        routeFind(['use' => 'php', 'canary' => ['use' => 'go', 'percentage' => 50, 'by' => 'tenant', 'salt' => $salt]]);

        return array_map(fn ($i) => Polyglot::route('identity.user.find', tenant("t-{$i}"))->canary, range(1, 200));
    };

    expect($selected('a'))->not->toBe($selected('b'));
});

it('keeps requests without a tenant on the primary implementation', function () {
    routeFind(['use' => 'php', 'canary' => ['use' => 'go', 'percentage' => 99, 'by' => 'tenant']]);

    expect(Polyglot::route('identity.user.find', ExecutionContext::create())->implementation)->toBe('php');
});

it('falls back from a canary that could not be reached', function () {
    routeFind(['use' => 'php', 'canary' => ['use' => 'go', 'percentage' => 100]]);
    $service = nativeService(new FakeNativeService(failure: new TransportFailure(TransportFailure::NOT_SENT, 'refused')));

    $user = Polyglot::call('identity.user.find', new FindRequest(['user_id' => 'u-1']))->getUser();

    expect($user->getName())->toBe('Ana Pop')->and($service->requests)->toHaveCount(1);
});

it('never runs the primary after a canary timed out', function () {
    routeFind(['use' => 'php', 'canary' => ['use' => 'go', 'percentage' => 100]]);
    nativeService(new FakeNativeService(failure: new TransportFailure(TransportFailure::TIMEOUT, 'timed out')));

    Polyglot::call('identity.user.find', new FindRequest(['user_id' => 'missing']));
})->throws(PolyglotException::class, 'timed out');

it('rejects a shadow for operations that are not shadow safe', function () {
    config()->set('polyglot.routing.operations', ['identity.user.export' => ['use' => 'php', 'shadow' => 'go']]);
    app()->forgetInstance(Resolver::class);

    Polyglot::route('identity.user.export');
})->throws(PolyglotException::class, 'not declared shadow safe');

it('queues a shadow comparison after answering from the primary', function () {
    Queue::fake();
    routeFind(['use' => 'php', 'shadow' => 'go']);
    $service = nativeService();

    $user = Polyglot::call('identity.user.find', new FindRequest(['user_id' => 'u-1']))->getUser();

    expect($user->getName())->toBe('Ana Pop')->and($service->requests)->toBe([]);

    Queue::assertPushed(CompareShadow::class, fn (CompareShadow $job) => $job->implementation === 'go');
});

it('does not shadow a failed primary call', function () {
    Queue::fake();
    routeFind(['use' => 'php', 'shadow' => 'go']);

    expect(fn () => Polyglot::call('identity.user.find', new FindRequest(['user_id' => 'missing'])))->toThrow(PolyglotException::class);

    Queue::assertNothingPushed();
});

it('reports the fields a shadow implementation disagrees on', function (string $name, array $fields) {
    Event::fake([ShadowCompared::class]);
    routeFind(['use' => 'php', 'shadow' => 'go']);
    nativeService(new FakeNativeService($name));

    Polyglot::call('identity.user.find', new FindRequest(['user_id' => 'u-1']));

    Event::assertDispatched(ShadowCompared::class, fn (ShadowCompared $event) => $event->comparison->implementation === 'go'
        && array_keys($event->comparison->differences) === $fields);
})->with([
    'same user' => ['Ana Pop', []],
    'renamed user' => ['Ana Popescu', ['user.name']],
]);

it('reports a shadow implementation that failed', function () {
    Event::fake([ShadowCompared::class]);
    routeFind(['use' => 'php', 'shadow' => 'go']);
    nativeService(new FakeNativeService(failure: new TransportFailure(TransportFailure::NOT_SENT, 'refused')));

    expect(Polyglot::call('identity.user.find', new FindRequest(['user_id' => 'u-1']))->getUser()->getName())->toBe('Ana Pop');

    Event::assertDispatched(ShadowCompared::class, fn (ShadowCompared $event) => ! $event->comparison->matches()
        && $event->comparison->error?->reason === 'polyglot.transport');
});
