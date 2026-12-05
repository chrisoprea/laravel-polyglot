<?php

declare(strict_types=1);

use Polyglot\Contracts\Identity\User\V1\FindRequest;
use Polyglot\Contracts\Identity\User\V1\FindResponse;
use Illuminate\Support\Facades\Route as HttpRoute;
use Polyglot\Bridge\Attributes\Operation;
use Polyglot\Bridge\Core\Bridge;
use Polyglot\Bridge\Core\Driver\Http\HttpTransport;
use Polyglot\Bridge\Core\Driver\Http\TransportFailure;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\OperationCall;
use Polyglot\Bridge\Laravel\Facades\Polyglot;
use Polyglot\Bridge\Tests\Fixtures\Identity\UserNotFound;

function find(string $id): FindRequest
{
    return new FindRequest(['user_id' => $id]);
}

it('runs the #[Handles] PHP implementation by default', function () {
    $response = Polyglot::call('identity.user.find', find('u-1'));

    expect($response)->toBeInstanceOf(FindResponse::class)
        ->and($response->getUser()->getEmail())->toBe('ana@example.test')
        ->and(Polyglot::route('identity.user.find')->implementation)->toBe('php');
});

it('injects an operation into consumers with #[Operation]', function () {
    HttpRoute::get('/users/{id}', fn (string $id, #[Operation('identity.user.find')] OperationCall $findUser) => [
        'name' => $findUser(find($id))->getUser()->getName(),
    ]);

    $this->getJson('/users/u-2')->assertOk()->assertJson(['name' => 'Ion Rusu']);
});

it('maps legacy exceptions with #[MapError]', function () {
    try {
        Polyglot::call('identity.user.find', find('missing'));
        $this->fail('expected exception');
    } catch (PolyglotException $e) {
        expect($e->errorCode)->toBe(ErrorCode::NotFound)
            ->and($e->reason)->toBe('user.not_found')
            ->and($e->getPrevious())->toBeInstanceOf(UserNotFound::class);
    }
});

it('rejects input of the wrong contract type', function () {
    Polyglot::call('identity.user.find', new FindResponse());
})->throws(PolyglotException::class, 'expects');

it('fails fast on unknown operations', function () {
    Polyglot::operation('identity.user.delete');
})->throws(PolyglotException::class, 'not declared');

it('routes to a native endpoint by operation, service or domain', function (string $level, string $key) {
    config()->set("polyglot.routing.{$level}", [$key => 'go']);
    app()->forgetInstance(\Polyglot\Bridge\Core\Routing\Resolver::class);
    app()->forgetInstance(Bridge::class);

    expect(Polyglot::route('identity.user.find')->implementation)->toBe('go');
})->with([
    ['operations', 'identity.user.find'],
    ['services', 'identity.user'],
    ['domains', 'identity'],
]);

it('falls back to PHP only when the native call certainly did not run', function () {
    config()->set('polyglot.routing.operations', ['identity.user.find' => ['use' => 'go', 'fallback' => 'php']]);
    fakeTransport(new TransportFailure(TransportFailure::NOT_SENT, 'connection refused'));

    expect(Polyglot::call('identity.user.find', find('u-1'))->getUser()->getId())->toBe('u-1');
});

it('never falls back after a timeout (outcome unknown)', function () {
    config()->set('polyglot.routing.operations', ['identity.user.find' => ['use' => 'go', 'fallback' => 'php']]);
    fakeTransport(new TransportFailure(TransportFailure::TIMEOUT, 'timed out'));

    Polyglot::call('identity.user.find', find('u-1'));
})->throws(PolyglotException::class, 'timed out');

it('ignores routing when the bridge is disabled', function () {
    config()->set('polyglot.enabled', false);
    config()->set('polyglot.routing.default', 'go');

    expect(Polyglot::route('identity.user.find')->reason)->toBe('disabled');
});

it('isolates execution context between requests', function () {
    HttpRoute::get('/ctx', fn () => ['id' => app(\Polyglot\Bridge\Core\Context\ExecutionContext::class)->correlationId]);

    $request = function (string $id) {
        app()->forgetScopedInstances();

        return $this->getJson('/ctx', ['X-Correlation-Id' => $id])->json('id');
    };

    [$a, $b, $c] = [$request('req-a'), $request('req-b'), $request('bad id with spaces')];

    expect([$a, $b])->toBe(['req-a', 'req-b'])->and($c)->not->toBe('bad id with spaces');
});

it('lists and caches the registry', function () {
    $this->artisan('polyglot:list')->expectsOutputToContain('identity.user.find')->assertSuccessful();
    $this->artisan('polyglot:cache')->assertSuccessful();

    $cached = require app()->bootstrapPath('cache/polyglot.php');

    expect(array_keys($cached['handlers']))->toBe(['identity.user.export', 'identity.user.find'])
        ->and(array_column($cached['listeners']['identity.user.export'], 'on'))->toBe(['success', 'failure']);

    $this->artisan('polyglot:clear')->assertSuccessful();
});

function fakeTransport(Throwable $failure): void
{
    app()->instance(HttpTransport::class, new class($failure) implements HttpTransport
    {
        public function __construct(private Throwable $failure)
        {
        }

        public function post(string $url, array $headers, string $body, float $timeoutSeconds): array
        {
            throw $this->failure;
        }
    });

    app()->forgetInstance(\Polyglot\Bridge\Core\Routing\Resolver::class);
    app()->forgetInstance(Bridge::class);
}
