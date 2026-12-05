<?php

declare(strict_types=1);

use Polyglot\Bridge\Core\Bridge;
use Polyglot\Bridge\Core\Driver\Http\HttpTransport;
use Polyglot\Bridge\Core\Driver\Http\TransportFailure;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Routing\Resolver;
use Polyglot\Bridge\Laravel\Facades\Polyglot;
use Polyglot\Bridge\Tests\Fixtures\FakeNativeService;
use Polyglot\Contracts\Identity\User\V1\FindRequest;

function unreachableGo(array|string $rule = 'go'): FakeNativeService
{
    config()->set('polyglot.circuit.failures', 3);
    config()->set('polyglot.circuit.cooldown', 30);
    config()->set('polyglot.routing.operations', ['identity.user.find' => $rule]);

    $service = new FakeNativeService(failure: new TransportFailure(TransportFailure::NOT_SENT, 'refused'));

    app()->instance(HttpTransport::class, $service);
    app()->forgetInstance(Resolver::class);
    app()->forgetInstance(Bridge::class);

    Polyglot::clearResolvedInstances();

    return $service;
}

function findUser(): PolyglotException|string
{
    try {
        return Polyglot::call('identity.user.find', new FindRequest(['user_id' => 'u-1']))->getUser()->getName();
    } catch (PolyglotException $e) {
        return $e;
    }
}

it('opens the circuit after consecutive failures and then fails fast', function () {
    $service = unreachableGo();

    $failures = array_map(fn () => findUser()->reason, range(1, 3));

    $open = findUser();

    expect($failures)->toBe(['polyglot.transport', 'polyglot.transport', 'polyglot.transport'])
        ->and($open->errorCode)->toBe(ErrorCode::Unavailable)
        ->and($open->reason)->toBe('polyglot.circuit_open')
        ->and($service->requests)->toHaveCount(3);
});

it('falls back to PHP without calling the implementation while the circuit is open', function () {
    $service = unreachableGo(['use' => 'go', 'fallback' => 'php']);

    $names = array_map(fn () => findUser(), range(1, 5));

    expect($names)->toBe(array_fill(0, 5, 'Ana Pop'))->and($service->requests)->toHaveCount(3);
});

it('closes the circuit when a call succeeds after the cooldown', function () {
    $service = unreachableGo();

    array_map(fn () => findUser(), range(1, 3));

    $this->travel(31)->seconds();
    $service->failure = null;

    expect(findUser())->toBe('Ana Pop')
        ->and(findUser())->toBe('Ana Pop')
        ->and($service->requests)->toHaveCount(5);
});

it('reopens the circuit when the first call after the cooldown fails', function () {
    $service = unreachableGo();

    array_map(fn () => findUser(), range(1, 3));

    $this->travel(31)->seconds();

    expect(findUser()->reason)->toBe('polyglot.transport')
        ->and(findUser()->reason)->toBe('polyglot.circuit_open')
        ->and($service->requests)->toHaveCount(4);
});

it('never opens the circuit of an endpoint that disables it', function () {
    config()->set('polyglot.endpoints.go.circuit', false);

    $service = unreachableGo();

    $reasons = array_map(fn () => findUser()->reason, range(1, 5));

    expect(array_unique($reasons))->toBe(['polyglot.transport'])->and($service->requests)->toHaveCount(5);
});
