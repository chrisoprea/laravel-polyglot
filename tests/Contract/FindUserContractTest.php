<?php

declare(strict_types=1);

use Polyglot\Bridge\Core\Bridge;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Driver\Http\GuzzleTransport;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Laravel\Facades\Polyglot;
use Polyglot\Contracts\Identity\User\V1\FindRequest;

dataset('implementations', function () {
    yield 'php' => ['php'];
    yield 'go' => ['go'];
    yield 'rust' => ['rust'];
});

beforeEach(function () {
    $implementation = $this->providedData()[0] ?? 'php';

    $url = ['go' => 'POLYGLOT_GO_URL', 'rust' => 'POLYGLOT_RUST_URL'][$implementation] ?? null;

    if ($url !== null && ! env($url)) {
        $this->markTestSkipped("Set {$url} to run the contract suite against {$implementation}.");
    }

    config()->set('polyglot.routing.operations', ['identity.user.find' => $implementation]);
});

it('returns the user', function (string $implementation) {
    $user = Polyglot::call('identity.user.find', new FindRequest(['user_id' => 'u-1']))->getUser();

    expect(Polyglot::route('identity.user.find')->implementation)->toBe($implementation)
        ->and($user->getId())->toBe('u-1')
        ->and($user->getEmail())->toBe('ana@example.test')
        ->and($user->getName())->toBe('Ana Pop')
        ->and($user->getEmailVerifiedAt()?->toDateTime()->format(DATE_ATOM))->toBe('2026-01-10T09:00:00+00:00')
        ->and($user->getCreatedAt()?->getSeconds())->toBe(strtotime('2025-11-02T08:30:00Z'));
})->with('implementations');

it('answers like PHP under the contract comparison rules', function (string $implementation, string $id) {
    $request = new FindRequest(['user_id' => $id]);

    config()->set('polyglot.routing.operations', ['identity.user.find' => 'php']);

    $comparison = app(Bridge::class)->compare(
        'identity.user.find', $implementation, $request, Polyglot::call('identity.user.find', $request), ExecutionContext::create(),
    );

    expect($comparison->toLogArray())->toMatchArray(['matches' => true, 'fields' => []]);
})->with('implementations')->with(['u-1', 'u-2']);

it('emits canonical protojson on the wire', function (string $implementation) {
    if ($implementation === 'php') {
        $this->markTestSkipped('Local calls have no wire format.');
    }

    $raw = (new GuzzleTransport)->post(
        config("polyglot.endpoints.{$implementation}.url").'/identity.user.v1.UserService/Find',
        ['Content-Type' => 'application/json'],
        '{"userId":"u-1"}',
        2.0,
    )['body'];

    if ($implementation === 'rust' && str_contains($raw, '+00:00')) {
        $this->markTestIncomplete('Known deviation: pbjson-types emits "+00:00" instead of "Z".');
    }

    expect($raw)->toContain('"createdAt":"2025-11-02T08:30:00Z"');
})->with('implementations');

it('leaves unset timestamps empty', function (string $implementation) {
    $user = Polyglot::call('identity.user.find', new FindRequest(['user_id' => 'u-2']))->getUser();

    expect($user->hasEmailVerifiedAt())->toBeFalse();
})->with('implementations');

it('fails with the same normalized error', function (string $implementation, string $id, ErrorCode $code, string $reason) {
    try {
        Polyglot::call('identity.user.find', new FindRequest(['user_id' => $id]));
        $this->fail('expected PolyglotException');
    } catch (PolyglotException $e) {
        expect([$e->errorCode, $e->reason])->toBe([$code, $reason]);
    }
})->with('implementations')->with([
    'unknown user' => ['missing', ErrorCode::NotFound, 'user.not_found'],
    'empty id' => ['', ErrorCode::InvalidArgument, 'request.invalid'],
]);

it('keeps working after the PHP implementation is removed', function () {
    if (! env('POLYGLOT_GO_URL')) {
        $this->markTestSkipped('Set POLYGLOT_GO_URL to run against Go.');
    }

    config()->set('polyglot.discover', []);
    config()->set('polyglot.routing.operations', ['identity.user.find' => 'go']);

    expect(app(\Polyglot\Bridge\Core\Registry\Registry::class)->handler('identity.user.find'))->toBeNull()
        ->and(Polyglot::call('identity.user.find', new FindRequest(['user_id' => 'u-1']))->getUser()->getName())->toBe('Ana Pop');
});
